<?php

namespace App\Services;

use Illuminate\Http\JsonResponse;
use RuntimeException;

final class AccountRoleException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, public readonly int $httpStatus = 422)
    {
        parent::__construct($errorCode);
    }

    public function render(): JsonResponse
    {
        return response()->json(['success' => false, 'code' => $this->errorCode,
            'message' => __('messages.'.$this->errorCode)], $this->httpStatus);
    }
}
