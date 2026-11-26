<?php

namespace App\Services\Ai;

use App\Models\AiConversation;
use App\Models\AiMessage;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Idle timeout storefront chat — server clock, tích hợp poll (không đếm polling).
 */
class ChatIdleTimeout
{
    public const REASON_IDLE = 'idle_timeout';
    public const REASON_CUSTOMER = 'customer_end';
    public const REASON_STAFF = 'staff_end';

    public const PROMPT_TEXT = 'Bạn còn cần hỗ trợ gì thêm không? Nếu đã được giải đáp, bạn có thể kết thúc cuộc trò chuyện nhé.';

    public function enabled(): bool
    {
        return Schema::hasColumn('ai_conversations', 'last_activity_at')
            && Schema::hasColumn('ai_conversations', 'idle_prompt_at');
    }

    public function warnSeconds(): int
    {
        return max(60, (int) config('ai.idle_warn_seconds', 240));
    }

    public function graceSeconds(): int
    {
        return max(15, (int) config('ai.idle_grace_seconds', 60));
    }

    public function trackableStatuses(): array
    {
        return ['ai_active', 'staff_joined', 'waiting_staff'];
    }

    public function bumpActivity(AiConversation $conversation): void
    {
        if (! $this->enabled() || $conversation->status === 'closed') {
            return;
        }
        $conversation->last_activity_at = now();
        if ($conversation->idle_prompt_at !== null) {
            $conversation->idle_prompt_at = null;
        }
        $conversation->save();
    }

    /**
     * Poll / history: có thể đóng idle, trả metadata cho UI.
     *
     * @return array<string, mixed>
     */
    public function evaluateForCustomer(AiConversation $conversation): array
    {
        $base = [
            'idle' => [
                'supported' => $this->enabled(),
                'state' => 'none',
            ],
        ];
        if (! $this->enabled()) {
            return $base;
        }

        $now = now();
        if ($conversation->status === 'closed') {
            $base['idle']['state'] = 'closed';

            return $base;
        }

        if (! in_array((string) $conversation->status, $this->trackableStatuses(), true)) {
            return $base;
        }

        return DB::transaction(function () use ($conversation, $now, $base) {
            /** @var AiConversation|null $locked */
            $locked = AiConversation::query()->whereKey($conversation->id)->lockForUpdate()->first();
            if (! $locked) {
                return $base;
            }

            if ($locked->status === 'closed') {
                $base['idle']['state'] = 'closed';

                return $base;
            }

            $activityAt = $this->activityAt($locked);
            $promptAt = $locked->idle_prompt_at;

            if ($promptAt !== null) {
                if ($activityAt !== null && $activityAt->gt($promptAt)) {
                    $locked->idle_prompt_at = null;
                    $locked->save();

                    return $base;
                }

                $deadline = $promptAt->copy()->addSeconds($this->graceSeconds());
                if ($now->gte($deadline)) {
                    $this->closeConversation($locked, self::REASON_IDLE, 'Cuộc trò chuyện đã kết thúc do không hoạt động. Bạn có thể bắt đầu cuộc trò chuyện mới bất cứ lúc nào.');

                    $base['idle']['state'] = 'closed';
                    $base['status'] = 'closed';

                    return $base;
                }

                $base['idle'] = $this->promptPayload($promptAt, $now);

                return $base;
            }

            $warnCutoff = $activityAt?->copy()->addSeconds($this->warnSeconds());
            if ($warnCutoff !== null && $now->gte($warnCutoff)) {
                $locked->idle_prompt_at = $now;
                $locked->save();
                $this->ensurePromptMessage((int) $locked->id);
                $base['idle'] = $this->promptPayload($now, $now);

                return $base;
            }

            return $base;
        });
    }

    /**
     * @return array{ok: bool, message?: string, status?: string, idle?: array<string, mixed>}
     */
    public function customerContinue(int $conversationId, int $userId): array
    {
        if (! $this->enabled()) {
            return ['ok' => false, 'message' => 'Tính năng chưa sẵn sàng trên máy chủ.'];
        }

        return DB::transaction(function () use ($conversationId, $userId) {
            $conversation = AiConversation::query()
                ->whereKey($conversationId)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();
            if (! $conversation) {
                return ['ok' => false, 'message' => 'Hội thoại không tồn tại.'];
            }
            if ($conversation->status === 'closed') {
                return ['ok' => false, 'message' => 'Hội thoại đã kết thúc.', 'status' => 'closed'];
            }

            $conversation->idle_prompt_at = null;
            $conversation->last_activity_at = now();
            $conversation->save();

            return [
                'ok' => true,
                'status' => (string) $conversation->status,
                'idle' => ['state' => 'none', 'supported' => true],
            ];
        });
    }

    /**
     * @return array{ok: bool, message?: string, status?: string}
     */
    public function customerEnd(int $conversationId, int $userId): array
    {
        if (! $this->enabled()) {
            return ['ok' => false, 'message' => 'Tính năng chưa sẵn sàng trên máy chủ.'];
        }

        return DB::transaction(function () use ($conversationId, $userId) {
            $conversation = AiConversation::query()
                ->whereKey($conversationId)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();
            if (! $conversation) {
                return ['ok' => false, 'message' => 'Hội thoại không tồn tại.'];
            }
            if ($conversation->status === 'closed') {
                return ['ok' => true, 'status' => 'closed', 'message' => 'Hội thoại đã kết thúc.'];
            }

            $this->closeConversation(
                $conversation,
                self::REASON_CUSTOMER,
                'Bạn đã kết thúc cuộc trò chuyện. Cảm ơn bạn đã liên hệ!'
            );

            return ['ok' => true, 'status' => 'closed'];
        });
    }

    public function closeConversation(AiConversation $conversation, string $reason, string $farewell): void
    {
        if ($conversation->status === 'closed') {
            return;
        }

        $this->logSystem((int) $conversation->id, $farewell, ['close_reason' => $reason]);
        $conversation->staff_id = 0;
        $conversation->staff_name = '';
        $conversation->status = 'closed';
        $conversation->last_message_at = now();
        if ($this->enabled()) {
            $conversation->idle_prompt_at = null;
            if (Schema::hasColumn('ai_conversations', 'closed_at')) {
                $conversation->closed_at = now();
            }
            if (Schema::hasColumn('ai_conversations', 'close_reason')) {
                $conversation->close_reason = $reason;
            }
        }
        $conversation->save();
    }

    private function activityAt(AiConversation $conversation): ?CarbonInterface
    {
        if ($conversation->last_activity_at instanceof CarbonInterface) {
            return $conversation->last_activity_at;
        }
        if ($conversation->last_message_at instanceof CarbonInterface) {
            return $conversation->last_message_at;
        }
        if ($conversation->started_at instanceof CarbonInterface) {
            return $conversation->started_at;
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function promptPayload(CarbonInterface $promptAt, CarbonInterface $now): array
    {
        $deadline = $promptAt->copy()->addSeconds($this->graceSeconds());
        $remaining = max(0, $deadline->getTimestamp() - $now->getTimestamp());

        return [
            'supported' => true,
            'state' => 'prompt',
            'message' => self::PROMPT_TEXT,
            'prompt_at' => $promptAt->getTimestamp(),
            'deadline_at' => $deadline->getTimestamp(),
            'seconds_remaining' => $remaining,
        ];
    }

    private function ensurePromptMessage(int $conversationId): void
    {
        $exists = AiMessage::query()
            ->where('conversation_id', $conversationId)
            ->where('sender', 'system')
            ->where('content', self::PROMPT_TEXT)
            ->where('created_at', '>=', now()->subMinutes(2))
            ->exists();
        if ($exists) {
            return;
        }
        $this->logSystem($conversationId, self::PROMPT_TEXT, ['idle_prompt' => true]);
    }

    /** @param  array<string, mixed>  $meta */
    private function logSystem(int $conversationId, string $content, array $meta = []): void
    {
        AiMessage::query()->create([
            'conversation_id' => $conversationId,
            'sender' => 'system',
            'content' => $content,
            'meta' => $meta === [] ? '' : json_encode($meta, JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
        ]);
    }
}