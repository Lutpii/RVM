<?php

namespace App\Services;

use RuntimeException;

class DemoWalletException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        public readonly int $httpStatus = 422,
        public readonly array $payload = [],
    ) {
        // The calling API owns localized presentation; the wallet exposes stable codes.
        parent::__construct($errorCode);
    }
}
