<?php

namespace App\Services\Ai\Providers;

use App\Contracts\Ai\AiProviderInterface;
use App\Support\Ai\AiModelCredentials;
use App\Support\Ai\AiProviderType;
use App\Support\Ai\GeminiModelResolver;
use App\Support\Ai\GeminiUsageMetadata;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiProvider implements AiProviderInterface
{
    public function providerKey(): string
    {
        return AiProviderType::GEMINI;
    }

    public function testConnection(AiModelCredentials $credentials): array
    {
        $payload = [
            'contents' => [['role' => 'user', 'parts' => [['text' => 'ping']]]],
            'generationConfig' => ['maxOutputTokens' => 8, 'temperature' => 0],
        ];

        $result = $this->post($credentials, $payload, 15);
        if ($result['ok']) {
            $message = 'Kết nối Gemini thành công.';
            $effective = (string) ($result['effective_model_id'] ?? '');
            if ($effective !== '' && $effective !== $credentials->modelId) {
                $message .= ' Model «' . $credentials->modelId . '» được thay bằng «' . $effective . '» (Google không còn hỗ trợ model đã chọn với API Key này).';
            }

            return ['ok' => true, 'message' => $message, 'error' => ''];
        }

        return [
            'ok' => false,
            'message' => $this->humanError((string) ($result['error'] ?? ''), (string) ($result['api_message'] ?? '')),
            'error' => (string) ($result['error'] ?? 'failed'),
        ];
    }

    public function generateFromUserParts(
        array $userParts,
        string $system,
        array $generationConfig,
        AiModelCredentials $credentials
    ): array {
        if ($userParts === []) {
            return ['ok' => false, 'content' => '', 'error' => 'empty_messages'];
        }

        $payload = [
            'contents' => [['role' => 'user', 'parts' => $userParts]],
            'generationConfig' => $this->generationConfig($generationConfig),
        ];
        if (trim($system) !== '') {
            $payload['systemInstruction'] = ['parts' => [['text' => trim($system)]]];
        }

        $timeout = max(1, (int) ($generationConfig['timeout'] ?? config('ai.timeout', 10)));

        return $this->post($credentials, $payload, $timeout);
    }

    public function complete(array $messages, AiModelCredentials $credentials): array
    {
        $system = '';
        $contents = [];
        foreach ($messages as $message) {
            $text = trim((string) ($message['content'] ?? ''));
            if ($text === '') {
                continue;
            }
            if (($message['role'] ?? '') === 'system') {
                $system .= ($system === '' ? '' : "\n\n") . $text;
                continue;
            }
            $role = ($message['role'] ?? '') === 'assistant' ? 'model' : 'user';
            $last = count($contents) - 1;
            if ($last >= 0 && $contents[$last]['role'] === $role) {
                $contents[$last]['parts'][0]['text'] .= "\n" . $text;
            } else {
                $contents[] = ['role' => $role, 'parts' => [['text' => $text]]];
            }
        }
        if ($contents === []) {
            return ['ok' => false, 'content' => '', 'error' => 'empty_messages'];
        }

        $payload = [
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => (float) config('ai.temperature'),
                'maxOutputTokens' => (int) config('ai.max_tokens'),
            ],
        ];
        if ($system !== '') {
            $payload['systemInstruction'] = ['parts' => [['text' => $system]]];
        }

        return $this->post($credentials, $payload, max(1, (int) config('ai.timeout', 10)));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function post(AiModelCredentials $credentials, array $payload, int $timeout): array
    {
        if ($credentials->apiKey === '') {
            return ['ok' => false, 'content' => '', 'error' => 'missing_api_key'];
        }

        $requested = trim($credentials->modelId);
        $chain = GeminiModelResolver::attemptChain($requested);
        $last = null;
        $apiMessage = '';

        foreach ($chain as $index => $modelId) {
            $last = $this->postOnce($credentials->apiKey, $modelId, $payload, $timeout);
            $apiMessage = (string) ($last['api_message'] ?? $apiMessage);
            if ($last['ok'] ?? false) {
                $last['effective_model_id'] = $modelId;
                $last['requested_model_id'] = $requested;

                return $last;
            }
            if (! GeminiModelResolver::shouldRetryWithAnotherModel($last, $index, count($chain))) {
                break;
            }
            $extra = GeminiModelResolver::parseSuggestedModelId($apiMessage);
            if ($extra !== '' && ! in_array($extra, $chain, true)) {
                $chain[] = $extra;
            }
        }

        return $last ?? ['ok' => false, 'content' => '', 'error' => 'bad_response'];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function postOnce(string $apiKey, string $modelId, array $payload, int $timeout): array
    {
        $url = rtrim((string) config('ai.gemini_endpoint'), '/') . '/'
            . $modelId . ':generateContent';

        try {
            $response = Http::timeout($timeout)
                ->connectTimeout(min(25, $timeout))
                ->withHeaders(['x-goog-api-key' => $apiKey])
                ->acceptJson()
                ->post($url, $payload);
        } catch (\Throwable) {
            Log::warning('ai.gemini.transport', ['provider' => 'gemini', 'model' => $modelId]);

            return [
                'ok' => false,
                'content' => '',
                'error' => 'timeout',
                'http_status' => 0,
                'usage' => GeminiUsageMetadata::fromResponse(null),
            ];
        }

        $json = $response->json();
        $mapped = $this->mapHttpResponse($response->status(), $response->successful(), $json);
        $mapped['http_status'] = $response->status();
        $mapped['usage'] = GeminiUsageMetadata::fromResponse($json);

        return $mapped;
    }

    /**
     * @param  array<string, mixed>|null  $json
     * @return array{ok: bool, content: string, error: string}
     */
    private function mapHttpResponse(int $status, bool $successful, ?array $json): array
    {
        if ($status === 429) {
            Log::warning('ai.gemini.http', ['status' => 429]);

            return ['ok' => false, 'content' => '', 'error' => 'rate_limited'];
        }
        if ($status === 401 || $status === 403) {
            Log::warning('ai.gemini.http', ['status' => $status]);

            return ['ok' => false, 'content' => '', 'error' => 'unauthorized'];
        }
        if ($status >= 500) {
            Log::warning('ai.gemini.http', ['status' => $status]);

            return ['ok' => false, 'content' => '', 'error' => 'server_error'];
        }
        if (! $successful) {
            Log::warning('ai.gemini.http', ['status' => $status]);
            $apiMessage = trim((string) data_get($json, 'error.message', ''));

            return ['ok' => false, 'content' => '', 'error' => 'bad_response', 'api_message' => $apiMessage];
        }

        $text = (string) data_get($json, 'candidates.0.content.parts.0.text', '');
        if (trim($text) === '') {
            return ['ok' => false, 'content' => '', 'error' => 'empty_response'];
        }

        return ['ok' => true, 'content' => trim($text), 'error' => ''];
    }

    /**
     * @param  array<string, mixed>  $generationConfig
     * @return array<string, mixed>
     */
    private function generationConfig(array $generationConfig): array
    {
        $cfg = [
            'temperature' => (float) ($generationConfig['temperature'] ?? config('ai.temperature')),
            'maxOutputTokens' => (int) ($generationConfig['maxOutputTokens'] ?? config('ai.max_tokens')),
        ];
        unset($generationConfig['timeout']);

        return array_merge($cfg, array_diff_key($generationConfig, ['timeout' => true]));
    }

    private function humanError(string $code, string $apiMessage = ''): string
    {
        $apiMessage = trim($apiMessage);
        if ($apiMessage !== '') {
            if (preg_match('/no longer available/i', $apiMessage)) {
                return 'Model ID không còn dùng được với API Key mới. Trong form Sửa: bấm kiểm tra API, chọn model gemini-3.x (ví dụ gemini-3.5-flash-lite), lưu rồi Test lại.';
            }
            if (preg_match('/not found|NOT_FOUND/i', $apiMessage)) {
                return 'Sai hoặc không tồn tại Model ID. Chọn lại từ danh sách Gemini sau khi kiểm tra API Key.';
            }

            $safe = preg_replace('/AIza[0-9A-Za-z_\-]{8,}/', '[đã ẩn]', $apiMessage) ?? $apiMessage;

            return mb_strlen($safe) > 220
                ? mb_substr($safe, 0, 217) . '…'
                : $safe;
        }

        return match ($code) {
            'missing_api_key' => 'Chưa có API Key.',
            'unauthorized' => 'API Key không hợp lệ.',
            'timeout' => 'Hết thời gian chờ (mạng hoặc firewall).',
            'rate_limited' => 'Bị giới hạn tần suất.',
            'server_error' => 'Máy chủ AI tạm bận.',
            'empty_response' => 'API trả về rỗng — thử model gemini-3.x khác.',
            default => 'Không kết nối được (xem log hoặc Test lại sau khi đổi Model ID).',
        };
    }
}