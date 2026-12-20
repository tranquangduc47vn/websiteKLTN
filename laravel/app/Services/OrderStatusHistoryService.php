<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\OrderStatusHistory;
use App\Models\Transaction;
use App\Models\User;
use App\Support\Storefront\OrderStatus;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

/**
 * Ghi và đọc lịch sử trạng thái đơn. Không suy diễn lịch sử cho đơn cũ.
 */
class OrderStatusHistoryService
{
    public function tableReady(): bool
    {
        return Schema::hasTable('order_status_histories');
    }

    public function record(Transaction $order, ?string $fromStatus, string $toStatus, ?string $note = null): void
    {
        if (! $this->tableReady()) {
            return;
        }

        $from = $fromStatus !== null && $fromStatus !== '' ? (string) $fromStatus : null;
        $to = (string) $toStatus;
        if ($from !== null && $from === $to) {
            return;
        }

        $actor = $this->currentActor();
        $note = $note !== null ? trim($note) : '';

        OrderStatusHistory::query()->create([
            'order_id' => (int) $order->id,
            'from_status' => $from,
            'to_status' => $to,
            'actor_type' => $actor['type'],
            'actor_id' => $actor['id'],
            'actor_name' => $actor['name'],
            'note' => $note !== '' ? mb_substr($note, 0, 500) : null,
            'created_at' => now(),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function timelineForCustomer(int $orderId): array
    {
        return $this->rows($orderId, false);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function timelineForStaff(int $orderId): array
    {
        return $this->rows($orderId, true);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(int $orderId, bool $staff): array
    {
        if (! $this->tableReady() || $orderId <= 0) {
            return [];
        }

        $items = [];
        $rows = OrderStatusHistory::query()
            ->where('order_id', $orderId)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        foreach ($rows as $row) {
            $from = $row->from_status !== null && $row->from_status !== ''
                ? OrderStatus::display($row->from_status)['label']
                : null;
            $to = OrderStatus::display($row->to_status)['label'];
            $item = [
                'from_label' => $from,
                'to_label' => $to,
                'changed_at' => $row->created_at
                    ? $row->created_at->timezone('Asia/Ho_Chi_Minh')->format('H:i d/m/Y')
                    : '',
                'note' => $row->note,
                'actor_label' => $this->customerActorLabel((string) $row->actor_type),
            ];
            if ($staff) {
                $item['actor_type'] = (string) $row->actor_type;
                $item['actor_id'] = $row->actor_id;
                $item['actor_name'] = $row->actor_name;
                $item['from_status'] = $row->from_status;
                $item['to_status'] = $row->to_status;
            }
            $items[] = $item;
        }

        return $items;
    }

    /**
     * @return array{type: string, id: int|null, name: string|null}
     */
    private function currentActor(): array
    {
        $admin = Auth::guard('admin')->user();
        if ($admin instanceof Admin) {
            return [
                'type' => OrderStatusHistory::ACTOR_ADMIN,
                'id' => (int) $admin->id,
                'name' => (string) ($admin->name ?? $admin->email ?? 'Admin'),
            ];
        }

        $user = Auth::guard('web')->user();
        if ($user instanceof User) {
            return [
                'type' => OrderStatusHistory::ACTOR_CUSTOMER,
                'id' => (int) $user->id,
                'name' => (string) ($user->name ?? 'Khách hàng'),
            ];
        }

        return [
            'type' => OrderStatusHistory::ACTOR_SYSTEM,
            'id' => null,
            'name' => null,
        ];
    }

    private function customerActorLabel(string $actorType): string
    {
        return match ($actorType) {
            OrderStatusHistory::ACTOR_CUSTOMER => 'Bạn',
            OrderStatusHistory::ACTOR_ADMIN => 'Cửa hàng',
            default => 'Hệ thống',
        };
    }
}
