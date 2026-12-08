<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Generator;

final class Names
{
    private const RESERVED = [
        'abstract', 'and', 'array', 'as', 'break', 'callable', 'case', 'catch', 'class', 'clone', 'const', 'continue',
        'declare', 'default', 'do', 'echo', 'else', 'elseif', 'empty', 'enddeclare', 'endfor', 'endforeach', 'endif',
        'endswitch', 'endwhile', 'enum', 'eval', 'exit', 'extends', 'final', 'finally', 'fn', 'for', 'foreach', 'function',
        'global', 'goto', 'if', 'implements', 'include', 'instanceof', 'insteadof', 'interface', 'isset', 'list', 'match',
        'namespace', 'new', 'or', 'print', 'private', 'protected', 'public', 'readonly', 'require', 'return', 'static',
        'switch', 'throw', 'trait', 'try', 'unset', 'use', 'var', 'while', 'xor', 'yield', 'self', 'parent', 'bool',
        'int', 'float', 'string', 'iterable', 'object', 'mixed', 'void', 'null', 'true', 'false', 'never', 'resource',
    ];

    /** @return list<string> lowercase words */
    public static function words(string $text): array
    {
        $text = preg_replace('/([a-z0-9])([A-Z])/', '$1 $2', $text) ?? $text;
        $parts = preg_split('/[^A-Za-z0-9]+/', strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values($parts);
    }

    public static function pascal(string $text): string
    {
        return implode('', array_map('ucfirst', self::words($text)));
    }

    public static function camel(string $text): string
    {
        $p = self::pascal($text);
        $c = lcfirst($p);
        if ($c === '' || ctype_digit($c[0])) {
            $c = 'v' . $p;
        }

        return $c;
    }

    /** A class name usable in PHP (not a reserved word, not starting with a digit). */
    public static function className(string $text): string
    {
        $name = self::pascal($text);
        if ($name === '' || ctype_digit($name[0])) {
            $name = 'N' . $name;
        }

        return in_array(strtolower($name), self::RESERVED, true) ? $name . 'Model' : $name;
    }

    public static function singular(string $word): string
    {
        return match (true) {
            str_ends_with($word, 'ies') => substr($word, 0, -3) . 'y',
            str_ends_with($word, 'sses'), str_ends_with($word, 'xes'), str_ends_with($word, 'ches') => substr($word, 0, -2),
            str_ends_with($word, 'ss'), str_ends_with($word, 'us'), str_ends_with($word, 'is') => $word,
            str_ends_with($word, 's') => substr($word, 0, -1),
            default => $word,
        };
    }

    public static function versionNamespace(string $version): string
    {
        return 'V' . str_replace('-', '_', $version);
    }

    public static function export(mixed $value): string
    {
        return var_export($value, true);
    }
}
