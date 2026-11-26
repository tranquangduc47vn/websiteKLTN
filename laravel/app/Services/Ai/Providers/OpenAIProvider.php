<?php

namespace App\Services\Ai\Providers;

use App\Contracts\Ai\AiProviderInterface;
use App\Support\Ai\AiModelCredentials;
use App\Support\Ai\AiProviderType;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * OpenAI Chat Completions — endpoint cố định, không nhận URL tùy ý từ client.
 */
class OpenAIProvider implements AiProviderInterface
{
    private const API_URL = 'https://api.openai.com/v1/chat/completions';

    public function providerKey(): string
    {
        return AiProviderType::OPENAI;
    }

    public function testConnection(AiModelCredentials $credentials): array
    {
        $payload = [
            'model' => $credentials->modelId,
            'messages' => [['role' => 'user', 'content' => 'ping']],
            'max_tokens' => 5,
            'temperature' => 0,
        ];

        $result = $this->post($credentials, $payload, 20);
        if ($result['ok']) {
            return ['ok' => true, 'message' => 'Kết nối OpenAI thành công.', 'error' => ''];
        }

        return ['ok' => false, 'message' => $this->humanError($result['error']), 'error' => $result['error']];
    }

    public function generateFromUserParts(
        array $userParts,
        string $system,
        array $generationConfig,
        AiModelCredentials $credentials
    ): array {
        $content = $this->mapUserPartsToOpenAiContent($userParts);
        if ($content === []) {
            return ['ok' => false, 'content' => '', 'error' => 'empty_messages'];
        }

        $messages = [];
        if (trim($system) !== '') {
            $messages[] = ['role' => 'system', 'content' => trim($system)];
        }
        $messages[] = ['role' => 'user', 'content' => $content];

        $payload = [
            'model' => $credentials->modelId,
            'messages' => $messages,
            'temperature' => (float) ($generationConfig['temperature'] ?? 0.4),
            'max_tokens' => (int) ($generationConfig['maxOutputTokens'] ?? 2048),
        ];

        $timeout = max(1, (int) ($generationConfig['timeout'] ?? 60));

        return $this->post($credentials, $payload, $timeout);
    }

    public function complete(array $messages, AiModelCredentials $credentials): array
    {
        $mapped = [];
        foreach ($messages as $message) {
            $text = trim((string) ($message['content'] ?? ''));
            if ($text === '') {
                continue;
            }
            $role = match ($message['role'] ?? 'user') {
                'assistant' => 'assistant',
                'system' => 'system',
                default => 'user',
            };
            $mapped[] = ['role' => $role, 'content' => $text];
        }
        if ($mapped === []) {
            return ['ok' => false, 'content' => '', 'error' => 'empty_messages'];
        }

        $payload = [
            'model' => $credentials->modelId,
            'messages' => $mapped,
            'temperature' => (float) config('ai.temperature'),
            'max_tokens' => (int) config('ai.max_tokens'),
        ];

        return $this->post($credentials, $payload, max(1, (int) config('ai.timeout', 10)));
    }

    /**
     * @param  list<array<string, mixed>>  $userParts
     * @return string|list<array<string, mixed>>
     */
    private function mapUserPartsToOpenAiContent(array $userParts): string|array
    {
        $textParts = [];
        $imageParts = [];
        foreach ($userParts as $part) {
            if (isset($part['text'])) {
                $textParts[] = (string) $part['text'];
            }
            if (isset($part['inlineData']['data'], $part['inlineData']['mimeType'])) {
                $imageParts[] = [
                    'type' => 'image_url',
                    'image_url' => [
                        'url' => 'data:' . $part['inlineData']['mimeType'] . ';base64,' . $part['inlineData']['data'],
                    ],
                ];
            }
        }

        if ($imageParts === []) {
            return implode("\n", $textParts);
        }

        $blocks = [];
        if ($textParts !== []) {
            $blocks[] = ['type' => 'text', 'text' => implode("\n", $textParts)];
        }
        foreach ($imageParts as $img) {
            $blocks[] = $img;
        }

        return $blocks;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, content: string, error: string}
     */
    private function post(AiModelCredentials $credentials, array $payload, int $timeout): array
    {
        if ($credentials->apiKey === '') {
            return ['ok' => false, 'content' => '', 'error' => 'missing_api_key'];
        }

        try {
            $response = Http::timeout($timeout)
                ->withToken($credentials->apiKey)
                ->acceptJson()
                ->post(self::API_URL, $payload);
        } catch (\Throwable) {
            Log::warning('ai.openai.transport');

            return ['ok' => false, 'content' => '', 'error' => 'timeout'];
        }

        $status = $response->status();
        if ($status === 429) {
            return ['ok' => false, 'content' => '', 'error' => 'rate_limited'];
        }
        if ($status === 401 || $status === 403) {
            return ['ok' => false, 'content' => '', 'error' => 'unauthorized'];
        }
        if ($status >= 500) {
            return ['ok' => false, 'content' => '', 'error' => 'server_error'];
        }
        if (! $response->successful()) {
            return ['ok' => false, 'content' => '', 'error' => 'bad_response'];
        }

        $text = (string) data_get($response->json(), 'choices.0.message.content', '');
        if (trim($text) === '') {
            return ['ok' => false, 'content' => '', 'error' => 'empty_response'];
        }

        return ['ok' => true, 'content' => trim($text), 'error' => ''];
    }

    private function humanError(string $code): string
    {
        return match ($code) {
            'missing_api_key' => 'Chưa có API Key.',
            'unauthorized' => 'API Key không hợp lệ.',
            'timeout' => 'Hết thời gian chờ.',
            'rate_limited' => 'Bị giới hạn tần suất.',
            'server_error' => 'Máy chủ OpenAI tạm bận.',
            default => 'Không kết nối được.',
        };
    }
}