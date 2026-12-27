<?php

declare(strict_types=1);

namespace Infocyph\ArrayKit\Config\Support;

use UnexpectedValueException;

/**
 * @internal
 */
final class EnvLineParser
{
    private const int MAX_LINES = 16384;

    private const int MAX_VARIABLES = 8192;

    private function __construct() {}

    /**
     * @return array<string, string|null>
     * @throws \UnexpectedValueException
     */
    public static function parseContents(#[\SensitiveParameter] string $contents): array
    {
        return self::parseLines(self::physicalLines($contents));
    }

    /**
     * @param iterable<int, string> $lines
     * @return array<string, string|null>
     * @throws \UnexpectedValueException
     */
    public static function parseLines(#[\SensitiveParameter] iterable $lines): array
    {
        $items = [];

        foreach (self::collectLogicalLines($lines) as $number => $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }

            $line = str_starts_with($trimmed, 'export ')
                ? ltrim(substr($trimmed, 7))
                : $trimmed;

            if (!preg_match('/^([A-Za-z_][A-Za-z0-9_]*)(?:=(.*))?$/s', $line, $matches)) {
                throw new UnexpectedValueException('Invalid environment entry at line ' . ($number + 1) . '.');
            }

            $items[$matches[1]] = array_key_exists(2, $matches)
                ? self::parseValue($matches[2])
                : null;

            if (count($items) > self::MAX_VARIABLES) {
                throw new UnexpectedValueException('Environment input exceeds 8192 distinct variables.');
            }
        }

        return $items;
    }

    /**
     * @throws \UnexpectedValueException
     */
    private static function assertQuotedValueRemainder(#[\SensitiveParameter] string $remainder): void
    {
        $remainder = trim($remainder);
        if ($remainder !== '' && !str_starts_with($remainder, '#')) {
            throw new UnexpectedValueException('Unexpected characters after quoted environment value.');
        }
    }

    /**
     * @param iterable<int, string> $lines
     * @return \Generator<int, string>
     * @throws \UnexpectedValueException
     */
    private static function boundedLines(#[\SensitiveParameter] iterable $lines): \Generator
    {
        $count = 0;
        foreach ($lines as $number => $line) {
            if (++$count > self::MAX_LINES) {
                throw new UnexpectedValueException('Environment input exceeds 16384 physical lines.');
            }

            yield $number => $line;
        }
    }

    /**
     * @param iterable<int, string> $lines
     * @return array<int, string>
     * @throws \UnexpectedValueException
     */
    private static function collectLogicalLines(#[\SensitiveParameter] iterable $lines): array
    {
        $logical = [];
        $buffer = null;
        $startLine = 0;
        $quote = null;
        foreach (self::boundedLines($lines) as $lineNumber => $line) {
            $line = rtrim($line, "\r\n");
            if ($buffer === null) {
                $buffer = $line;
                $startLine = $lineNumber;
                $quote = self::openValueQuote($buffer);

                if ($quote === null || self::quotedValueIsClosed($line, $quote, (int) strpos($line, '=') + 2)) {
                    $logical[$startLine] = $buffer;
                    $buffer = null;
                    $quote = null;
                }

                continue;
            }

            $buffer .= "\n" . $line;
            if ($quote !== null && self::quotedValueIsClosed($line, $quote, 0)) {
                $logical[$startLine] = $buffer;
                $buffer = null;
                $quote = null;
            }
        }

        if ($buffer !== null) {
            $logical[$startLine] = $buffer;
        }

        return $logical;
    }

    private static function decodeQuotedEscape(string $escaped): string
    {
        return match ($escaped) {
            'n' => "\n",
            'r' => "\r",
            't' => "\t",
            '$' => EnvValueResolver::LITERAL_DOLLAR,
            '"', '\\' => $escaped,
            default => '\\' . $escaped,
        };
    }

    private static function openValueQuote(string $line): ?string
    {
        $trimmed = trim($line);
        if (str_starts_with($trimmed, 'export ')) {
            $trimmed = ltrim(substr($trimmed, 7));
        }

        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*=(.*)$/', $trimmed, $matches)) {
            return null;
        }

        $value = $matches[1];

        return $value !== '' && ($value[0] === '"' || $value[0] === '\'') ? $value[0] : null;
    }

    /**
     * @throws \UnexpectedValueException
     */
    private static function parseQuotedValue(#[\SensitiveParameter] string $value, string $quote): string
    {
        $length = strlen($value);
        $result = '';

        for ($index = 1; $index < $length; $index++) {
            $char = $value[$index];

            if ($char === $quote) {
                self::assertQuotedValueRemainder(substr($value, $index + 1));

                return $result;
            }

            if ($quote === '"' && $char === '\\' && $index + 1 < $length) {
                $escaped = $value[++$index];
                $result .= self::decodeQuotedEscape($escaped);

                continue;
            }

            $result .= $quote === '\'' && $char === '$' ? EnvValueResolver::LITERAL_DOLLAR : $char;
        }

        throw new UnexpectedValueException('Unclosed quoted environment value.');
    }

    /**
     * @throws \UnexpectedValueException
     */
    private static function parseValue(#[\SensitiveParameter] string $value): string
    {
        if ($value === '') {
            return '';
        }

        if ($value[0] === ' ' || $value[0] === "\t") {
            throw new UnexpectedValueException('Whitespace before environment values is not supported.');
        }

        $quote = $value[0];
        if ($quote === '\'' || $quote === '"') {
            return self::parseQuotedValue($value, $quote);
        }

        $value = rtrim(self::stripInlineComment($value));
        if (preg_match('/\s+/', $value) && !str_contains($value, '$')) {
            throw new UnexpectedValueException('Environment values containing spaces must be quoted.');
        }

        return EnvValueResolver::protectEscapedDollars($value);
    }

    /** @return \Generator<int, string> */
    private static function physicalLines(#[\SensitiveParameter] string $contents): \Generator
    {
        $offset = 0;
        $length = strlen($contents);
        while ($offset < $length) {
            $lineLength = strcspn($contents, "\r\n", $offset);
            yield substr($contents, $offset, $lineLength);

            $offset += $lineLength;
            $offset += substr_compare($contents, "\r\n", $offset, 2) === 0 ? 2 : 1;
        }
    }

    private static function quotedValueIsClosed(string $line, string $quote, int $offset): bool
    {
        $escaped = false;
        $length = strlen($line);
        for ($index = $offset; $index < $length; $index++) {
            $char = $line[$index];
            if ($quote === '"' && $char === '\\' && !$escaped) {
                $escaped = true;

                continue;
            }

            if ($char === $quote && !$escaped) {
                return true;
            }

            $escaped = false;
        }

        return false;
    }

    private static function stripInlineComment(#[\SensitiveParameter] string $value): string
    {
        $length = strlen($value);
        for ($index = 0; $index < $length; $index++) {
            if ($value[$index] === '#' && $index > 0 && in_array($value[$index - 1], [' ', "\t", "\n", "\r", "\0", "\x0B"], true)) {
                return substr($value, 0, $index);
            }
        }

        return $value;
    }
}
