<?php

declare(strict_types=1);

namespace App\Support;

trait PlainTextSanitizer
{
    /**
     * Sanitize plain text inputs.
     *
     * - Strips HTML tags.
     * - Replaces control characters with spaces.
     * - Optionally preserves newlines.
     * - Truncates to the provided max length (multi-byte aware).
     */
    protected function sanitizePlainText(string $value, int $maxLength, bool $allowNewlines = false): string
    {
        $clean = strip_tags($value);
        $clean = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $clean) ?? $clean;
        if (!$allowNewlines) {
            $clean = str_replace(["\r", "\n"], ' ', $clean);
        }
        $clean = trim($clean);
        if ($maxLength > 0 && mb_strlen($clean) > $maxLength) {
            $clean = mb_substr($clean, 0, $maxLength);
        }
        return $clean;
    }
}
