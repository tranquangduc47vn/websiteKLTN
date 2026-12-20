<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\OrderShipment;
use App\Models\OrderShipmentHistory;
use App\Models\Transaction;
use App\Support\Admin\AdminPermission;
use App\Support\Admin\ShipmentStatus;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Theo dõi vận chuyển nội bộ. Không đổi orders.status và không đụng payments.
 */
class OrderShipmentService
{
    public function __construct(private readonly AuditLogService $audit)
    {
    }

    public function tableReady(): bool
    {
        return Schema::hasTable('order_shipments') && Schema::hasTable('order_shipment_histories');
    }

    /**
     * @return array<string, mixed>
     */
    public function viewForOrder(int $orderId, bool $staff): array
    {
        $empty = [
            'ready' => $this->tableReady(),
            'present' => false,
            'status' => null,
            'status_label' => ShipmentStatus::label(null),
            'carrier_name' => null,
            'tracking_code' => null,
            'tracking_label' => 'Chưa có mã vận đơn',
            'shipped_at' => null,
            'delivered_at' => null,
            'note' => null,
            'next' => [],
            'history' => [],
        ];

        if (! $empty['ready'] || $orderId <= 0) {
            return $empty;
        }

        $shipment = OrderShipment::query()->where('order_id', $orderId)->first();
        if (! $shipment) {
            $order = Transaction::query()->find($orderId);
            if ($staff && $order && ShipmentStatus::orderAllowsTracking((string) $order->status)) {
                $empty['next'] = ShipmentStatus::next(null);
            }

            return $empty;
        }

        $history = [];
        foreach ($shipment->histories as $row) {
            $item = [
                'from_label' => $row->from_status ? ShipmentStatus::label($row->from_status) : null,
                'to_label' => ShipmentStatus::label($row->to_status),
                'changed_at' => $row->created_at
                    ? $row->created_at->timezone('Asia/Ho_Chi_Minh')->format('H:i d/m/Y')
                    : '',
                'note' => $row->note,
                'actor_label' => $staff ? ((string) ($row->actor_name ?: 'Cửa hàng')) : 'Cửa hàng',
            ];
            if ($staff) {
                $item['actor_id'] = $row->actor_id;
                $item['actor_name'] = $row->actor_name;
                $item['from_status'] = $row->from_status;
                $item['to_status'] = $row->to_status;
            }
            $history[] = $item;
        }

        $order = Transaction::query()->find($orderId);
        $next = [];
        if ($staff && $order && ShipmentStatus::orderAllowsTracking((string) $order->status)) {
            $next = ShipmentStatus::next((string) $shipment->status);
        }

        $tracking = trim((string) $shipment->tracking_code);

        return [
            'ready' => true,
            'present' => true,
            'status' => (string) $shipment->status,
            'status_label' => ShipmentStatus::label((string) $shipment->status),
            'carrier_name' => $shipment->carrier_name,
            'tracking_code' => $tracking !== '' ? $tracking : null,
            'tracking_label' => $tracking !== '' ? $tracking : 'Chưa có mã vận đơn',
            'shipped_at' => $shipment->shipped_at
                ? $shipment->shipped_at->timezone('Asia/Ho_Chi_Minh')->format('H:i d/m/Y')
                : null,
            'delivered_at' => $shipment->delivered_at
                ? $shipment->delivered_at->timezone('Asia/Ho_Chi_Minh')->format('H:i d/m/Y')
                : null,
            'note' => $shipment->note,
            'next' => $next,
            'history' => $history,
        ];
    }

    /**
     * @return array{ok: bool, message: string, to: string}
     */
    public function advance(int $orderId, string $toStatus, string $carrier, string $tracking, string $note): array
    {
        $detail = url('admin/orders/detail/' . $orderId);
        $admin = Auth::guard('admin')->user();
        if (! $admin instanceof Admin || ! AdminPermission::can($admin, 'order.manage')) {
            return ['ok' => false, 'message' => 'Bạn không có quyền cập nhật vận chuyển.', 'to' => url('admin')];
        }
        if (! $this->tableReady()) {
            return ['ok' => false, 'message' => 'Chưa có dữ liệu vận chuyển.', 'to' => $detail];
        }

        $toStatus = trim($toStatus);
        $carrier = mb_substr(trim($carrier), 0, 80);
        $tracking = mb_substr(trim($tracking), 0, 64);
        $note = mb_substr(trim($note), 0, 500);

        if (! in_array($toStatus, ShipmentStatus::ALL, true)) {
            return ['ok' => false, 'message' => 'Trạng thái vận chuyển không hợp lệ.', 'to' => $detail];
        }

        $error = null;
        $historyId = 0;
        $fromStatus = null;

        DB::transaction(function () use ($orderId, $toStatus, $carrier, $tracking, $note, $admin, &$error, &$historyId, &$fromStatus) {
            $order = Transaction::query()->where('id', $orderId)->lockForUpdate()->first();
            if (! $order) {
                $error = 'Đơn đặt hàng không tồn tại!';

                return;
            }
            if (! ShipmentStatus::orderAllowsTracking((string) $order->status)) {
                $error = 'Chỉ cập nhật vận chuyển khi đơn đã được xác nhận và còn đủ điều kiện xử lý.';

                return;
            }

            $shipment = OrderShipment::query()->where('order_id', $orderId)->lockForUpdate()->first();
            $current = $shipment ? (string) $shipment->status : null;
            if (! in_array($toStatus, ShipmentStatus::next($current), true)) {
                $error = 'Không thể chuyển trạng thái vận chuyển theo bước này.';

                return;
            }

            $now = now();
            $carrierValue = $carrier !== '' ? $carrier : ($shipment?->carrier_name);
            $trackingValue = $tracking !== '' ? $tracking : ($shipment?->tracking_code);

            if (! $shipment) {
                $shipment = OrderShipment::query()->create([
                    'order_id' => $orderId,
                    'status' => $toStatus,
                    'carrier_name' => $carrierValue,
                    'tracking_code' => $trackingValue,
                    'shipped_at' => null,
                    'delivered_at' => null,
                    'note' => $note !== '' ? $note : null,
                    'updated_by_admin_id' => (int) $admin->id,
                ]);
            } else {
                $shipment->status = $toStatus;
                $shipment->carrier_name = $carrierValue;
                $shipment->tracking_code = $trackingValue;
                $shipment->note = $note !== '' ? $note : $shipment->note;
                $shipment->updated_by_admin_id = (int) $admin->id;
                if ($toStatus === ShipmentStatus::SHIPPED && $shipment->shipped_at === null) {
                    $shipment->shipped_at = $now;
                }
                if ($toStatus === ShipmentStatus::DELIVERED) {
                    $shipment->delivered_at = $now;
                }
                $shipment->save();
            }

            $history = OrderShipmentHistory::query()->create([
                'order_shipment_id' => (int) $shipment->id,
                'order_id' => $orderId,
                'from_status' => $current,
                'to_status' => $toStatus,
                'carrier_name' => $carrierValue,
                'tracking_code' => $trackingValue,
                'actor_type' => OrderShipmentHistory::ACTOR_ADMIN,
                'actor_id' => (int) $admin->id,
                'actor_name' => (string) ($admin->name ?? $admin->email ?? 'Admin'),
                'note' => $note !== '' ? $note : null,
                'created_at' => $now,
            ]);

            $fromStatus = $current;
            $historyId = (int) $history->id;
        });

        if ($error !== null) {
            return ['ok' => false, 'message' => $error, 'to' => Transaction::query()->where('id', $orderId)->exists() ? $detail : url('admin/orders')];
        }

        $this->audit->record(
            'order.shipment',
            'Đơn #' . $orderId . ' vận chuyển: ' . ($fromStatus ?: '—') . ' → ' . $toStatus,
            'order',
            $orderId,
            ['shipment_status' => $fromStatus],
            ['shipment_status' => $toStatus],
            'order.shipment:' . $orderId . ':' . $historyId
        );

        return ['ok' => true, 'message' => 'Đã cập nhật trạng thái vận chuyển.', 'to' => $detail];
    }
}
