<?php

namespace App\Support;

use App\Services\DemoWalletException;

final class PointNumbers
{
    public const SAFE_MAX = 9007199254740991;

    /** Validate the original decimal before any integer/float coercion. */
    public static function interactive(mixed $value, int $limit = self::SAFE_MAX, bool $positive = false): int
    {
        if (is_float($value)) {
            if (!is_finite($value) || $value < 0 || $value > $limit || floor($value) !== $value) throw new DemoWalletException('invalid_points');
            $value = sprintf('%.0f', $value);
        }
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^(0|[1-9][0-9]*)$/D', (string) $value)) {
            throw new DemoWalletException('invalid_points');
        }
        $decimal = (string) $value;
        $max = (string) min($limit, PHP_INT_MAX);
        if (strlen($decimal) > strlen($max) || (strlen($decimal) === strlen($max) && strcmp($decimal, $max) > 0)
            || ($positive && $decimal === '0')) throw new DemoWalletException('invalid_points');
        return (int) $decimal;
    }

    /** Historical signed/unsigned BIGINTs remain exact even beyond PHP_INT_MAX. */
    public static function json(mixed $value): int|string
    {
        $decimal = (string) ($value ?? '0');
        $magnitude = ltrim($decimal, '-');
        $max = (string) self::SAFE_MAX;
        return strlen($magnitude) < strlen($max) || (strlen($magnitude) === strlen($max) && strcmp($magnitude, $max) <= 0)
            ? (int) $decimal : $decimal;
    }
}
