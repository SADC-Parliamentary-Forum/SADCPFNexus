<?php

/**
 * Translation & Institutional Language Services (Translation PRD v1.0).
 *
 * The PRD release gate requires the component to ship behind a feature flag:
 * while disabled, every /api/v1/language route answers 404.
 */
return [
    'enabled' => (bool) env('LANGUAGE_SERVICES_ENABLED', false),

    // Constitution Art. 31: English, French and Portuguese. Additional
    // languages determined by the Plenary Assembly are added here, each with
    // its own language.term.review.{code} permission.
    'languages' => ['en', 'fr', 'pt'],

    'import' => [
        'max_file_kb' => (int) env('LANGUAGE_IMPORT_MAX_KB', 5120),
        'max_rows' => (int) env('LANGUAGE_IMPORT_MAX_ROWS', 5000),
        // Guard against zip bombs before PhpSpreadsheet expands the workbook.
        'max_uncompressed_bytes' => 20 * 1024 * 1024,
        'master_terms_sheet' => 'Master Terms',
    ],
];
