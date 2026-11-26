<?php

namespace Tests\Feature\AI;

use App\Models\AiConversation;
use App\Models\User;
use App\Services\Ai\ChatIdleTimeout;
use App\Support\LegacyPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Mockery;
use Tests\LegacyMysqlTestCase;

class ChatIdleSchemaCompatibilityTest extends LegacyMysqlTestCase
{
    /** @var list<int> */
    private array $userIds = [];

    protected function tearDown(): void
    {
        Mockery::close();
        if ($this->userIds !== []) {
            $ids = DB::table('ai_conversations')->whereIn('user_id', $this->userIds)->pluck('id');
            DB::table('ai_messages')->whereIn('conversation_id', $ids)->delete();
            DB::table('ai_conversations')->whereIn('user_id', $this->userIds)->delete();
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }
        parent::tearDown();
    }

    public function test_close_conversation_without_idle_schema_uses_no_idle_columns_in_sql(): void
    {
        $user = $this->makeUser();
        $conversation = $this->makeOpenConversation($user);

        $idle = Mockery::mock(ChatIdleTimeout::class)->makePartial();
        $idle->shouldReceive('enabled')->andReturn(false);

        $sql = [];
        DB::listen(function ($query) use (&$sql): void {
            $sql[] = strtolower((string) $query->sql);
        });

        $idle->closeConversation($conversation, ChatIdleTimeout::REASON_STAFF, 'Đã kết thúc.');

        $conversation->refresh();
        $this->assertSame('closed', $conversation->status);

        $joined = implode(' ', $sql);
        $this->assertStringNotContainsString('idle_prompt_at', $joined);
        $this->assertStringNotContainsString('last_activity_at', $joined);
        $this->assertStringNotContainsString('close_reason', $joined);
    }

    public function test_customer_send_when_idle_disabled_does_not_touch_idle_columns(): void
    {
        $idle = Mockery::mock(ChatIdleTimeout::class)->makePartial();
        $idle->shouldReceive('enabled')->andReturn(false);
        $idle->shouldReceive('evaluateForCustomer')->andReturn([
            'idle' => ['supported' => false, 'state' => 'none'],
        ]);
        $this->app->instance(ChatIdleTimeout::class, $idle);

        $user = $this->makeUser();
        $conversation = $this->makeOpenConversation($user);
        $this->actingAs($user, 'web');

        $sql = [];
        DB::listen(function ($query) use (&$sql): void {
            if (str_contains(strtolower((string) $query->sql), 'ai_conversations')) {
                $sql[] = strtolower((string) $query->sql);
            }
        });

        config(['ai.gemini_api_key' => 'schema-compat-key']);
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'ok']]]]],
            ], 200),
        ]);

        $this->postJson('/ai-assistant/send', [
            'message' => 'zzschema_compat hello',
            'conversation_id' => $conversation->id,
        ])->assertOk();

        $joined = implode(' ', $sql);
        $this->assertStringNotContainsString('idle_prompt_at', $joined);
        $this->assertStringNotContainsString('last_activity_at', $joined);
    }

    private function makeUser(): User
    {
        $user = User::query()->create([
            'name' => 'Schema Compat',
            'email' => 'sc.' . Str::lower(Str::random(6)) . '@example.test',
            'password_hash' => LegacyPassword::hash('secret'),
            'created_at' => now(),
        ]);
        $this->userIds[] = (int) $user->id;

        return $user;
    }

    private function makeOpenConversation(User $user): AiConversation
    {
        return AiConversation::query()->create([
            'user_id' => $user->id,
            'guest_token' => '',
            'staff_id' => 0,
            'staff_name' => '',
            'status' => 'ai_active',
            'started_at' => now(),
            'last_message_at' => now(),
            'unread_staff' => 0,
            'unread_customer' => 0,
        ]);
    }
}