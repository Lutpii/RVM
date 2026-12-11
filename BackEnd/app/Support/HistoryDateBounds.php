<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class HistoryDateBounds
{
    /** @return array{0: ?string, 1: ?string} Inclusive start, exclusive next-day start. */
    public static function forMytDates(?string $from, ?string $to, string $storage): array
    {
        if (!in_array($storage, ['legacy_myt', 'utc'], true)) throw new InvalidArgumentException('Unknown history storage');
        $from = $from === '' ? null : $from;
        $to = $to === '' ? null : $to;
        Validator::make(compact('from', 'to'), [
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'],
        ])->validate();
        if ($from !== null && $to !== null && $from > $to) {
            throw ValidationException::withMessages(['to' => __('validation.after_or_equal', ['attribute' => 'to', 'date' => 'from'])]);
        }
        $start = $from === null ? null : CarbonImmutable::createFromFormat('!Y-m-d', $from, 'Asia/Kuala_Lumpur');
        $end = $to === null ? null : CarbonImmutable::createFromFormat('!Y-m-d', $to, 'Asia/Kuala_Lumpur')->addDay();
        if ($storage === 'utc') { $start = $start?->utc(); $end = $end?->utc(); }
        return [$start?->format('Y-m-d H:i:s'), $end?->format('Y-m-d H:i:s')];
    }
}
