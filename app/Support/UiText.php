<?php

namespace App\Support;

final class UiText
{
    public static function title(string $value): string
    {
        return preg_replace_callback(
            '/(^|[^\p{L}\p{N}])(\p{Ll})/u',
            fn (array $matches): string => $matches[1].mb_strtoupper($matches[2]),
            $value,
        ) ?? $value;
    }

    public static function recordNumber(string $value): string
    {
        $value = trim($value);

        return $value === '' || str_starts_with($value, '#') ? $value : '#'.$value;
    }
}
