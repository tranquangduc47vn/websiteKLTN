<?php

namespace Tests\Unit\Admin;

use App\Support\Admin\AuditLogSanitizer;
use Tests\TestCase;

class AuditLogSanitizerTest extends TestCase
{
    public function test_strips_secrets_and_keeps_safe_fields(): void
    {
        $clean = AuditLogSanitizer::clean([
            'name' => 'Model A',
            'password' => 'Secret#1',
            'password_hash' => 'abc',
            'api_key' => 'sk-live-should-not-store',
            'api_key_encrypted' => 'cipher',
            'token' => 'tok_123',
            'api_key_changed' => true,
            'nested' => [
                'model_id' => 'gemini-pro',
                'proof_token' => 'proof',
            ],
        ]);

        $this->assertSame('Model A', $clean['name']);
        $this->assertTrue($clean['api_key_changed']);
        $this->assertArrayNotHasKey('password', $clean);
        $this->assertArrayNotHasKey('password_hash', $clean);
        $this->assertArrayNotHasKey('api_key', $clean);
        $this->assertArrayNotHasKey('api_key_encrypted', $clean);
        $this->assertArrayNotHasKey('token', $clean);
        $this->assertSame('gemini-pro', $clean['nested']['model_id']);
        $this->assertArrayNotHasKey('proof_token', $clean['nested']);
        $encoded = json_encode($clean);
        $this->assertStringNotContainsString('sk-live-should-not-store', (string) $encoded);
        $this->assertStringNotContainsString('Secret#1', (string) $encoded);
    }
}
