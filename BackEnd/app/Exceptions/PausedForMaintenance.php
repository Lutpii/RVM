<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

final class PausedForMaintenance extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('paused_for_maintenance');
    }

    public function render(): JsonResponse
    {
        return response()->json(['success' => false, 'code' => 'paused_for_maintenance'], 503);
    }
}
