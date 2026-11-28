<?php

namespace Tests\Unit\Ai;

use App\Support\Ai\AiProviderSetupGuide;
use App\Support\Ai\AiProviderType;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AiProviderSetupGuideTest extends TestCase
{
    public function test_cards_match_allowed_providers_only(): void
    {
        $cards = AiProviderSetupGuide::cards();
        $providers = array_column($cards, 'provider');
        sort($providers);

        $allowed = AiProviderType::allowedForManager();
        sort($allowed);

        $this->assertSame($allowed, $providers);
    }

    #[DataProvider('officialLinksProvider')]
    public function test_official_links_are_https(string $provider, string $apiKeyField, string $docsField): void
    {
        $card = AiProviderSetupGuide::card($provider);
        $this->assertNotNull($card);
        $this->assertStringStartsWith('https://', $card[$apiKeyField]);
        $this->assertStringStartsWith('https://', $card[$docsField]);
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function officialLinksProvider(): array
    {
        return [
            'gemini' => ['gemini', 'api_key_url', 'docs_url'],
            'openai' => ['openai', 'api_key_url', 'docs_url'],
        ];
    }

    public function test_security_notice_is_non_empty(): void
    {
        $notice = AiProviderSetupGuide::securityNotice();
        $this->assertNotSame('', trim($notice));
        $this->assertStringContainsString('API Key', $notice);
    }
}