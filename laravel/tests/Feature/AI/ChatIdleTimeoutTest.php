<?php

namespace Tests\Feature\AI;

use App\Models\Admin;
use App\Models\AiConversation;
use App\Models\User;
use App\Services\Ai\ChatIdleTimeout;
use App\Support\LegacyPassword;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\LegacyMysqlTestCase;

class ChatIdleTimeoutTest extends LegacyMysqlTestCase
{
    private const KEY = 'b16-idle-chat-key';

    /** @var list<int> */
    private array $userIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->ensureIdleColumns();
        config([
            'ai.gemini_api_key' => self::KEY,
            'ai.idle_warn_seconds' => 240,
            'ai.idle_grace_seconds' => 60,
        ]);
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'idle-test-ok']]]]],
            ], 200),
        ]);
    }

    public function test_active_conversation_no_idle_prompt_before_threshold(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-26 10:00:00'));
        $user = $this->makeUser();
        $conversation = $this->openConversation($user, Carbon::now()->subMinutes(2));
        $this->actingAs($user, 'web');

        $poll = $this->getJson('/ai-assistant/poll?conversation_id=' . $conversation->id . '&after_id=0')
            ->assertOk()
            ->json();

        $this->assertSame('none', $poll['idle']['state'] ?? 'none');
    }

    public function test_idle_prompt_after_four_minutes(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-26 10:00:00'));
        $user = $this->makeUser();
        $conversation = $this->openConversation($user, Carbon::now()->subMinutes(4)->subSeconds(30));
        $this->actingAs($user, 'web');

        $poll = $this->getJson('/ai-assistant/poll?conversation_id=' . $conversation->id . '&after_id=0')
            ->assertOk()
            ->json();

        $this->assertSame('prompt', $poll['idle']['state'] ?? '');
        $this->assertStringContainsString('hỗ trợ', (string) ($poll['idle']['message'] ?? ''));
        $this->assertGreaterThan(0, (int) ($poll['idle']['seconds_remaining'] ?? 0));
    }

    public function test_customer_continue_clears_idle_prompt(): void
    {
        $user = $this->makeUser();
        $conversation = $this->openConversation($user, now()->subMinutes(5));
        $conversation->idle_prompt_at = now()->subSeconds(20);
        $conversation->save();

        $this->actingAs($user, 'web');
        $res = $this->postJson('/ai-assistant/idle-continue', [
            'conversation_id' => $conversation->id,
        ])->assertOk()->json();

        $this->assertTrue($res['ok']);
        $conversation->refresh();
        $this->assertNull($conversation->idle_prompt_at);
        $this->assertTrue($conversation->last_activity_at->greaterThanOrEqualTo(now()->subMinute()));
    }

    public function test_customer_end_closes_conversation(): void
    {
        $user = $this->makeUser();
        $conversation = $this->openConversation($user, now()->subMinutes(1));
        $this->actingAs($user, 'web');

        $this->postJson('/ai-assistant/idle-end', [
            'conversation_id' => $conversation->id,
        ])->assertOk()->assertJson(['ok' => true, 'status' => 'closed']);

        $conversation->refresh();
        $this->assertSame('closed', $conversation->status);
        $this->assertSame(ChatIdleTimeout::REASON_CUSTOMER, $conversation->close_reason);
    }

    public function test_auto_close_after_grace_without_response(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-26 12:00:00'));
        $user = $this->makeUser();
        $conversation = $this->openConversation($user, Carbon::parse('2026-11-26 11:54:00'));
        $conversation->idle_prompt_at = Carbon::parse('2026-11-26 11:56:00');
        $conversation->save();
        $this->actingAs($user, 'web');

        $poll = $this->getJson('/ai-assistant/poll?conversation_id=' . $conversation->id . '&after_id=0')
            ->assertOk()
            ->json();

        $this->assertSame('closed', $poll['status']);
        $this->assertSame('closed', $poll['idle']['state'] ?? '');

        $conversation->refresh();
        $this->assertSame('closed', $conversation->status);
        $this->assertSame(ChatIdleTimeout::REASON_IDLE, $conversation->close_reason);
    }

    public function test_staff_message_during_prompt_resets_idle(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-26 14:00:00'));
        $user = $this->makeUser();
        $conversation = $this->openConversation($user, Carbon::parse('2026-11-26 13:54:00'));
        $conversation->status = 'staff_joined';
        $conversation->idle_prompt_at = Carbon::parse('2026-11-26 13:58:00');
        $conversation->save();

        DB::table('ai_messages')->insert([
            'conversation_id' => $conversation->id,
            'sender' => 'staff',
            'content' => 'Nhân viên trả lời trong lúc cảnh báo',
            'meta' => '',
            'created_at' => now(),
        ]);

        $conversation->refresh();
        app(ChatIdleTimeout::class)->bumpActivity($conversation);
        $conversation->refresh();

        $this->assertNull($conversation->idle_prompt_at);
    }

    public function test_new_conversation_after_closed_id_on_send(): void
    {
        $user = $this->makeUser();
        $closed = $this->openConversation($user, now()->subHour());
        $closed->status = 'closed';
        $closed->close_reason = ChatIdleTimeout::REASON_IDLE;
        $closed->save();

        $this->actingAs($user, 'web');
        $res = $this->postJson('/ai-assistant/send', [
            'message' => 'zzidleconvonly xin chào lại',
            'conversation_id' => $closed->id,
        ])->assertOk()->json();

        $this->assertTrue($res['ok']);
        $this->assertNotSame($closed->id, (int) $res['conversation_id']);
        $new = AiConversation::query()->find((int) $res['conversation_id']);
        $this->assertNotNull($new);
        $this->assertSame('ai_active', $new->status);
    }

    public function test_customer_can_message_after_staff_ends_conversation(): void
    {
        $user = $this->makeUser();
        $staff = $this->makeStaff();
        $conversation = $this->openConversation($user, now()->subMinutes(5));
        $conversation->status = 'staff_joined';
        $conversation->staff_id = (int) $staff->id;
        $conversation->staff_name = 'NV Test';
        $conversation->save();

        app(\App\Services\Ai\ChatService::class)->end((int) $conversation->id, (int) $staff->id);
        $conversation->refresh();
        $this->assertSame('closed', $conversation->status);

        $this->actingAs($user, 'web');
        $res = $this->postJson('/ai-assistant/send', [
            'message' => 'zzidleconvonly sau khi staff ket thuc',
            'conversation_id' => $conversation->id,
        ])->assertOk()->json();

        $this->assertTrue($res['ok']);
        $this->assertNotSame($conversation->id, (int) $res['conversation_id']);
        $this->assertSame('ai_active', $res['status'] ?? '');
    }

    public function test_messages_preserved_after_close(): void
    {
        $user = $this->makeUser();
        $conversation = $this->openConversation($user, now()->subMinutes(10));
        DB::table('ai_messages')->insert([
            'conversation_id' => $conversation->id,
            'sender' => 'customer',
            'content' => 'Tin cũ giữ lại',
            'meta' => '',
            'created_at' => now()->subMinutes(9),
        ]);

        $this->actingAs($user, 'web');
        $this->postJson('/ai-assistant/idle-end', ['conversation_id' => $conversation->id])->assertOk();

        $count = (int) DB::table('ai_messages')->where('conversation_id', $conversation->id)->count();
        $this->assertGreaterThanOrEqual(2, $count);
    }

    private function ensureIdleColumns(): void
    {
        if (Schema::hasColumn('ai_conversations', 'last_activity_at')) {
            return;
        }
        $this->artisan('migrate', [
            '--path' => 'database/migrations/2026_11_26_200000_add_idle_fields_to_ai_conversations.php',
            '--force' => true,
        ]);
    }

    private function makeStaff(): Admin
    {
        return Admin::query()->create([
            'name' => 'Idle Staff',
            'email' => 'idle.staff.' . Str::lower(Str::random(6)) . '@example.test',
            'password_hash' => LegacyPassword::hash('Idle-Staff#1'),
            'level' => Admin::ROLE_MOD,
        ]);
    }

    private function makeUser(): User
    {
        $user = User::query()->create([
            'name' => 'Idle Chat',
            'email' => 'idle.' . Str::lower(Str::random(6)) . '@example.test',
            'password_hash' => LegacyPassword::hash('Idle-Secret#1'),
            'created_at' => now(),
        ]);
        $this->userIds[] = (int) $user->id;

        return $user;
    }

    private function openConversation(User $user, $activityAt): AiConversation
    {
        $conv = AiConversation::query()->create([
            'user_id' => $user->id,
            'guest_token' => '',
            'staff_id' => 0,
            'staff_name' => '',
            'status' => 'ai_active',
            'started_at' => $activityAt,
            'last_message_at' => $activityAt,
            'last_activity_at' => $activityAt,
            'unread_staff' => 0,
            'unread_customer' => 0,
        ]);

        DB::table('ai_messages')->insert([
            'conversation_id' => $conv->id,
            'sender' => 'customer',
            'content' => 'seed',
            'meta' => '',
            'created_at' => $activityAt,
        ]);

        return $conv->fresh() ?? $conv;
    }

    protected function tearDown(): void
    {
        if ($this->userIds !== []) {
            $ids = DB::table('ai_conversations')->whereIn('user_id', $this->userIds)->pluck('id');
            DB::table('ai_messages')->whereIn('conversation_id', $ids)->delete();
            DB::table('ai_conversations')->whereIn('user_id', $this->userIds)->delete();
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }
        Carbon::setTestNow();
        parent::tearDown();
    }
}