<?php

namespace App\Support;

use App\Services\DemoWalletException;

final class PointReasons
{
    public static function normalize(string $direction, ?string $code, ?string $text, ?string $note): array
    {
        $code = self::trim($code); $text = self::trim($text); $note = self::trim($note);
        if (($code !== null && !in_array($code, ['deposit_correction', 'event_bonus', 'misuse', 'demo_reset', 'other'], true))
            || ($direction === 'remove' && $code === null) || ($code === 'other' && $text === null)
            || ($text !== null && $code !== 'other') || mb_strlen($text ?? '') > 160 || mb_strlen($note ?? '') > 1000) {
            throw new DemoWalletException('invalid_point_reason');
        }
        return [$code, $text, $note];
    }

    private static function trim(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);
        return $value === '' ? null : $value;
    }
}
