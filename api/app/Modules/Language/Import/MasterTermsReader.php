<?php

namespace App\Modules\Language\Import;

use App\Modules\Language\Support\TermText;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use Throwable;
use ZipArchive;

/**
 * Reads a Master Terms CSV (UTF-8, optional BOM) or the "Master Terms" sheet
 * of the register workbook into normalised rows (Translation PRD §11, IMP-01).
 * Other workbook sheets (style guide, change log, TM) are separate typed
 * imports and are never read as term rows. Formula cells are read as their
 * literal text, never calculated.
 */
class MasterTermsReader
{
    public const COLUMNS = [
        'term_id', 'domain', 'en', 'fr', 'pt', 'fr_status', 'pt_status', 'usage_note',
        'en_source_reference', 'fr_evidence', 'pt_evidence', 'fr_approved_by', 'pt_approved_by', 'revision',
    ];

    private const MAX_ZIP_ENTRIES = 100;

    private const MAX_COMPRESSION_RATIO = 100;

    /**
     * @return array{file_type: string, hash: string, rows: list<array<string, mixed>>}
     */
    public function read(UploadedFile $file): array
    {
        $bytes = (string) file_get_contents($file->getRealPath());
        $extension = strtolower((string) $file->getClientOriginalExtension());

        $grid = match ($extension) {
            'csv' => $this->csvGrid($bytes),
            'xlsx' => $this->xlsxGrid($file->getRealPath(), $bytes),
            default => $this->fail('Upload a .csv or .xlsx Master Terms file.'),
        };

        return [
            'file_type' => $extension,
            'hash' => hash('sha256', $bytes),
            'rows' => $this->rows($grid),
        ];
    }

    /** @return list<list<mixed>> */
    private function csvGrid(string $bytes): array
    {
        if (str_contains($bytes, "\0")) {
            $this->fail('The CSV file contains binary data.');
        }
        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            $bytes = substr($bytes, 3);
        }
        if (! mb_check_encoding($bytes, 'UTF-8')) {
            $this->fail('The CSV file must be UTF-8 encoded.');
        }

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $bytes);
        rewind($handle);
        $grid = [];
        while (($line = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $grid[] = $line;
        }
        fclose($handle);

        return $grid;
    }

    /** @return list<list<mixed>> */
    private function xlsxGrid(string $path, string $bytes): array
    {
        if (! str_starts_with($bytes, "PK\x03\x04")) {
            $this->fail('The file is not a valid .xlsx workbook.');
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true || $zip->locateName('xl/workbook.xml') === false) {
            $this->fail('The file is not a valid .xlsx workbook.');
        }
        // Zip-bomb guards on declared sizes, before any XML is parsed.
        $tooMany = $zip->numFiles > self::MAX_ZIP_ENTRIES;
        $uncompressed = 0;
        $suspicious = false;
        for ($i = 0; ! $tooMany && $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $size = (int) ($stat['size'] ?? 0);
            $uncompressed += $size;
            $suspicious = $suspicious || ($size > 1024 * 1024 && $size > self::MAX_COMPRESSION_RATIO * max(1, (int) ($stat['comp_size'] ?? 0)));
        }
        $zip->close();
        if ($tooMany || $suspicious || $uncompressed > (int) config('language_services.import.max_uncompressed_bytes')) {
            $this->fail('The workbook expands beyond the permitted size.');
        }

        $sheetName = (string) config('language_services.import.master_terms_sheet');
        try {
            $reader = new Xlsx;
            $reader->setReadDataOnly(true);
            $reader->setLoadSheetsOnly([$sheetName]);
            // Only materialise the cells an import can use: a far-away stray cell
            // must not make PhpSpreadsheet build a billion-cell grid.
            $reader->setReadFilter(new class((int) config('language_services.import.max_rows') + 2) implements IReadFilter
            {
                public function __construct(private readonly int $maxRow) {}

                public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
                {
                    return $row <= $this->maxRow && strlen($columnAddress) === 1;
                }
            });
            $sheet = $reader->load($path)->getSheetByName($sheetName);
        } catch (Throwable) {
            $this->fail('The workbook could not be read.');
        }
        if ($sheet === null) {
            $this->fail("The workbook has no \"{$sheetName}\" sheet.");
        }

        $lastRow = min($sheet->getHighestDataRow(), (int) config('language_services.import.max_rows') + 2);

        return $sheet->rangeToArray("A1:Z{$lastRow}", null, false, false, false);
    }

    /**
     * @param  list<list<mixed>>  $grid
     * @return list<array<string, mixed>>
     */
    private function rows(array $grid): array
    {
        $header = array_map(fn ($h) => strtolower(TermText::clean((string) $h)), $grid[0] ?? []);
        $missing = array_values(array_diff(self::COLUMNS, $header));
        if ($missing !== []) {
            $this->fail('Missing required columns: '.implode(', ', $missing).'.');
        }
        $index = array_flip(array_intersect($header, self::COLUMNS));

        $rows = [];
        foreach (array_slice($grid, 1) as $offset => $line) {
            $values = [];
            foreach (self::COLUMNS as $column) {
                $values[$column] = TermText::clean((string) ($line[$index[$column]] ?? ''));
            }
            if (implode('', $values) === '') {
                continue;
            }
            $values['row'] = $offset + 2;
            $rows[] = $values;
        }

        if ($rows === []) {
            $this->fail('The file has no term rows.');
        }
        if (count($rows) > (int) config('language_services.import.max_rows')) {
            $this->fail('The file has more rows than an import may contain.');
        }

        return $rows;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => [$message]]);
    }
}
