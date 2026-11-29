<?php

namespace App\Services\CashOut;

use RuntimeException;

class CashOutException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        public readonly int $httpStatus = 422,
        public readonly array $payload = [],
        ?string $messageKey = null,
        array $messageParams = [],
    ) {
        $key = match ($errorCode) {
            'insufficient_points' => 'insufficient_points',
            'min_points' => 'min_redeem',
            'not_multiple' => 'points_multiple',
            default => 'cash_out_' . $errorCode,
        };
        parent::__construct(__($messageKey ?? 'messages.' . $key, $messageParams));
    }
}
