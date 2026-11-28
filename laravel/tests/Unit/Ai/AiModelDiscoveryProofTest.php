<?php

namespace Tests\Unit\Ai;

use App\Services\Ai\AiModelDiscoveryProofService;
use App\Services\Ai\AiProviderDiscoveryService;
use Tests\TestCase;

class AiModelDiscoveryProofTest extends TestCase
{
    public function test_proof_verifies_model_in_list_without_storing_api_key(): void
    {
        $svc = app(AiModelDiscoveryProofService::class);
        $fp = AiProviderDiscoveryService::keyFingerprint('openai', 'sk-test-1234567890123456789012345');
        $token = $svc->issue('openai', $fp, ['gpt-a', 'gpt-b']);

        $this->assertTrue($svc->verify($token, 'openai', $fp, 'gpt-a'));
        $this->assertFalse($svc->verify($token, 'openai', $fp, 'gpt-fake'));
        $this->assertStringNotContainsString('sk-test', $token);
    }
}