<?php

namespace Tests\Unit\Ai;

use App\Support\Ai\GeminiUsageMetadata;
use PHPUnit\Framework\TestCase;

class GeminiUsageMetadataTest extends TestCase
{
    public function test_reads_official_usage_metadata_fields(): void
    {
        $parsed = GeminiUsageMetadata::fromResponse([
            'usageMetadata' => [
                'promptTokenCount' => 10,
                'candidatesTokenCount' => 20,
                'thoughtsTokenCount' => 3,
                'cachedContentTokenCount' => 2,
                'totalTokenCount' => 35,
            ],
        ]);

        $this->assertSame(10, $parsed['input_tokens']);
        $this->assertSame(20, $parsed['output_tokens']);
        $this->assertSame(3, $parsed['thinking_tokens']);
        $this->assertSame(2, $parsed['cached_tokens']);
        $this->assertSame(35, $parsed['total_tokens']);
    }

    public function test_missing_metadata_returns_nulls(): void
    {
        $parsed = GeminiUsageMetadata::fromResponse(['candidates' => []]);
        $this->assertNull($parsed['input_tokens']);
        $this->assertNull($parsed['total_tokens']);
    }
}