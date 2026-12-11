<?php

namespace App\Modules\Language\Support;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A refused terminology action with a stable machine code (Translation PRD
 * §14: structured errors with code, no confidential detail).
 */
class LanguageRuleViolation extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 422,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(array_filter([
            'message' => $this->getMessage(),
            'code' => $this->errorCode,
            'details' => $this->details ?: null,
        ], fn ($v) => $v !== null), $this->status);
    }
}
