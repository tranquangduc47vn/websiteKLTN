<?php

namespace Tests\Unit\Ai;

use App\Services\Ai\Providers\GeminiProvider;
use App\Support\Ai\AiModelCredentials;
use App\Support\Ai\GeminiModelResolver;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeminiModelResolverTest extends TestCase
{
    public function test_parses_suggested_model_from_google_error(): void
    {
        $msg = 'Please update your code to use models/gemini-3.5-flash-lite for the latest features.';
        $this->assertSame('gemini-3.5-flash-lite', GeminiModelResolver::parseSuggestedModelId($msg));
    }

    public function test_attempt_chain_includes_alias_for_legacy_id(): void
    {
        $chain = GeminiModelResolver::attemptChain('gemini-2.5-flash-lite');
        $this->assertSame('gemini-2.5-flash-lite', $chain[0]);
        $this->assertContains('gemini-3.5-flash-lite', $chain);
    }

    public function test_provider_retries_when_legacy_model_returns_404(): void
    {
        Http::fake(function (\Illuminate\Http\Client\Request $request) {
            if (str_contains($request->url(), 'gemini-2.5-flash-lite:generateContent')) {
                return Http::response([
                    'error' => [
                        'message' => 'use models/gemini-3.5-flash-lite',
                        'status' => 'NOT_FOUND',
                    ],
                ], 404);
            }
            if (str_contains($request->url(), 'gemini-3.5-flash-lite:generateContent')) {
                return Http::response([
                    'candidates' => [['content' => ['parts' => [['text' => 'pong']]]]],
                ], 200);
            }

            return Http::response(['error' => ['message' => 'missing']], 404);
        });

        $provider = app(GeminiProvider::class);
        $result = $provider->testConnection(new AiModelCredentials('gemini', 'gemini-2.5-flash-lite', 'fake-key'));

        $this->assertTrue($result['ok']);
        $this->assertStringContainsString('thành công', $result['message']);
    }
}