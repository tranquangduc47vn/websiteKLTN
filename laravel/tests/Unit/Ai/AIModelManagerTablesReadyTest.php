<?php

namespace Tests\Unit\Ai;

use App\Services\Ai\AIModelManager;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AIModelManagerTablesReadyTest extends TestCase
{
    public function test_tables_ready_requires_both_tables(): void
    {
        Schema::partialMock();
        Schema::shouldReceive('hasTable')
            ->with('ai_models')
            ->andReturn(true);
        Schema::shouldReceive('hasTable')
            ->with('ai_feature_bindings')
            ->andReturn(false);

        $this->assertFalse(app(AIModelManager::class)->tablesReady());
    }

    public function test_tables_ready_false_when_only_bindings_table_exists(): void
    {
        Schema::partialMock();
        Schema::shouldReceive('hasTable')
            ->with('ai_models')
            ->andReturn(false);
        Schema::shouldReceive('hasTable')
            ->with('ai_feature_bindings')
            ->andReturn(true);

        $this->assertFalse(app(AIModelManager::class)->tablesReady());
    }
}