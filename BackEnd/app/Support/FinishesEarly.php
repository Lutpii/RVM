<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;

final class FinishesEarly
{
    public static function apply(JsonResponse $response): JsonResponse
    {
        ignore_user_abort(true);
        $response->headers->set('Content-Length', (string) strlen($response->getContent()));
        $response->headers->set('Connection', 'close');

        return $response;
    }
}
