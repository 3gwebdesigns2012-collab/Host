<?php
namespace App\Support;

final class CsvSanitizer
{
    public static function value(mixed $value): string
    {
        $text=(string)($value ?? '');
        $first=ltrim($text,"\x00\x09\x0A\x0B\x0C\x0D\x20");
        return $first!=='' && str_contains('=+-@',$first[0]) ? "'".$text : $text;
    }

    public static function row(array $values): array
    {
        return array_map([self::class,'value'],$values);
    }
}
