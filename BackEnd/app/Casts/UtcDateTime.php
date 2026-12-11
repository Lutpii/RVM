<?php

namespace App\Casts;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\SerializesCastableAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * A DATETIME(0) column that holds UTC, independent of the app zone (MYT).
 * Legacy created_at/used_at stay in MYT; only new UTC fields use this cast.
 */
class UtcDateTime implements CastsAttributes, SerializesCastableAttributes
{
    private const FORMAT = 'Y-m-d H:i:s';

    public function get(Model $model, string $key, mixed $value, array $attributes): ?CarbonImmutable
    {
        if ($value === null) return null;
        if ($value instanceof DateTimeInterface) return CarbonImmutable::instance($value)->utc();
        return CarbonImmutable::createFromFormat(self::FORMAT, (string) $value, 'UTC');
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) return null;
        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value)->utc()->format(self::FORMAT);
        }
        // Strings must say which zone they are in; a bare local time is ambiguous.
        if (!is_string($value) || !preg_match('/(Z|[+-]\d{2}:?\d{2})$/i', trim($value))) {
            throw new InvalidArgumentException("$key needs a time with a UTC offset.");
        }
        return CarbonImmutable::parse($value)->utc()->format(self::FORMAT);
    }

    public function serialize(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) return null;
        // toArray() hands over the cast value already turned into an ISO string by serializeDate().
        $time = $value instanceof DateTimeInterface ? CarbonImmutable::instance($value)
            : (preg_match('/(Z|[+-]\d{2}:?\d{2})$/i', (string) $value) ? CarbonImmutable::parse($value)
                : $this->get($model, $key, $value, $attributes));
        return $time->utc()->format('Y-m-d\TH:i:s\Z');
    }
}
