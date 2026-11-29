<?php

namespace App\Services\CashOut;

use Illuminate\Support\Facades\Http;

class TelegramClient
{
    private string $error = 'Telegram delivery failed.';

    public function lastError(): string
    {
        return $this->error;
    }

    public function send(string $html, ?array $urlButton = null, ?int $replyTo = null): ?int
    {
        $result = $this->request('sendMessage', $html, $urlButton,
            $replyTo === null ? [] : ['reply_parameters' => ['message_id' => $replyTo]]);
        $id = $result['result']['message_id'] ?? null;

        return ($result['ok'] ?? false) && is_int($id) && $id > 0 ? $id : null;
    }

    public function edit(int $messageId, string $html, ?array $urlButton = null): bool
    {
        $result = $this->request('editMessageText', $html, $urlButton, ['message_id' => $messageId]);

        return ($result['ok'] ?? false) === true;
    }

    private function request(string $method, string $html, ?array $button, array $extra): array
    {
        $token = config('services.telegram.bot_token');
        $chat = config('services.telegram.admin_chat_id');
        if (!$token || !$chat) {
            $this->error = 'Telegram configuration is missing.';
            return [];
        }
        try {
            $payload = array_merge(['chat_id' => $chat, 'text' => $html, 'parse_mode' => 'HTML'], $extra);
            if ($button !== null) {
                $payload['reply_markup'] = ['inline_keyboard' => [[$button]]];
            }
            $response = Http::asJson()->connectTimeout(5)->timeout(5)
                ->post('https://api.telegram.org/bot' . $token . '/' . $method, $payload);
            // Telegram rejects an identical edit even though the intended state is already visible.
            if ($method === 'editMessageText' && $response->status() === 400
                && str_contains((string) $response->json('description'), 'message is not modified')) {
                return ['ok' => true];
            }
            if ($response->successful() && $response->json('ok') === true) {
                return $response->json();
            }
            $this->error = 'Telegram request failed (HTTP ' . $response->status() . ').';
        } catch (\Throwable $e) {
            // Transport exception messages may contain the bot URL or chat ID. Never persist them.
            $this->error = 'Telegram transport failed.';
        }

        return [];
    }
}
