<?php

namespace Tests\Feature\Admin;

use App\Models\AiConversation;
use App\Models\User;
use App\Services\Ai\ChatIdleTimeout;
use App\Support\LegacyPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery;

class ChatIdleSchemaCompatibilityAdminTest extends AdminTestCase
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

    public function test_admin_end_take_return_ai_when_idle_disabled(): void
    {
        $idle = Mockery::mock(ChatIdleTimeout::class)->makePartial();
        $idle->shouldReceive('enabled')->andReturn(false);
        $idle->shouldReceive('bumpActivity');
        $this->app->instance(ChatIdleTimeout::class, $idle);

        $user = User::query()->create([
            'name' => 'Schema Compat Admin',
            'email' => 'scadmin.' . Str::lower(Str::random(6)) . '@example.test',
            'password_hash' => LegacyPassword::hash('secret'),
            'created_at' => now(),
        ]);
        $this->userIds[] = (int) $user->id;

        $conversation = AiConversation::query()->create([
            'user_id' => $user->id,
            'guest_token' => '',
            'staff_id' => 0,
            'staff_name' => '',
            'status' => 'waiting_staff',
            'started_at' => now(),
            'last_message_at' => now(),
            'unread_staff' => 0,
            'unread_customer' => 0,
        ]);

        $this->actingAs($this->makeAdmin(), 'admin');

        $this->post('/admin/support-chat/take/' . $conversation->id)
            ->assertOk()
            ->assertJson(['ok' => true, 'status' => 'staff_joined']);

        $conversation->refresh();
        $this->assertSame('staff_joined', $conversation->status);

        $this->post('/admin/support-chat/return_ai/' . $conversation->id)
            ->assertOk()
            ->assertJson(['ok' => true, 'status' => 'ai_active']);

        $conversation->refresh();
        $this->assertSame('ai_active', $conversation->status);

        $this->post('/admin/support-chat/end/' . $conversation->id)
            ->assertOk()
            ->assertJson(['ok' => true, 'status' => 'closed']);

        $conversation->refresh();
        $this->assertSame('closed', $conversation->status);
    }
}