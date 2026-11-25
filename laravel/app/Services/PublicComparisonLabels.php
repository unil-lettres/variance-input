<?php

namespace App\Services;

/** Shared public labels; legacy prefixes and decimal numbers retain their spelling. */
class PublicComparisonLabels
{
    public static function source(bool $legacy, mixed $number, ?string $prefix, string $name, int $position): string
    {
        $prefix ??= '';
        if ($legacy) {
            $prefix .= $prefix !== '' && ! preg_match('/\s$/u', $prefix) ? ' ' : '';
            return ($number !== null ? $number.'. ' : '').$prefix.$name;
        }
        $prefix = trim($prefix);
        if (stripos($prefix, 'auto') === 0) $prefix = '';
        return ($number ?? $position).'. '.trim(($prefix === '' ? '' : $prefix.' ').$name);
    }
}
