<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\OrderCodVerification;
use App\Models\OrderRefund;
use App\Models\OrderRefundHistory;
use App\Models\OrderRefundItem;
use App\Models\OrderReturnRequest;
use App\Models\OrderReturnRequestItem;
use App\Models\Payment;
use App\Models\Transaction;
use App\Support\Admin\AdminPermission;
use App\Support\Admin\UploadImage;
use App\Support\Payment\RefundStatus;
use App\Support\Storefront\ReturnStatus;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Hoàn tiền COD thủ công. Không sửa payments.received_amount, không nhập kho.
 */
class OrderRefundService
{
    public function __construct(
        private readonly OrderRefundCalculator $calculator,
        private readonly UploadImage $uploads,
    ) {
    }

    public function tableReady(): bool
    {
        return Schema::hasTable('order_refunds')
            && Schema::hasTable('order_cod_verifications')
            && Schema::hasColumn('order_return_request_items', 'qty_inspection_passed');
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function verifyCod(int $orderId, string $amount, string $note, ?UploadedFile $evidence): array
    {
        $admin = $this->admin();
        if (! $admin || ! AdminPermission::can($admin, 'order.refund.verify')) {
            return ['ok' => false, 'message' => 'Chỉ Admin được xác minh tiền COD.'];
        }
        if (! $this->tableReady()) {
            return ['ok' => false, 'message' => 'Chức năng hoàn tiền chưa sẵn sàng.'];
        }

        $amount = trim($amount);
        if ($amount === '' || ! is_numeric($amount) || (float) $amount <= 0) {
            return ['ok' => false, 'message' => 'Số tiền COD đã thu phải lớn hơn 0.'];
        }

        $filename = $this->storeEvidence($evidence);
        $error = null;

        DB::transaction(function () use ($orderId, $amount, $note, $filename, $admin, &$error) {
            $order = Transaction::query()->where('id', $orderId)->lockForUpdate()->first();
            $payment = Payment::query()->where('order_id', $orderId)->lockForUpdate()->first();
            if (! $order || ! $payment) {
                $error = 'Không tìm thấy đơn hàng.';

                return;
            }
            if ((string) $payment->method !== Payment::METHOD_COD) {
                $error = 'Chỉ xác minh đơn COD.';

                return;
            }

            $existing = OrderCodVerification::query()->where('order_id', $orderId)->lockForUpdate()->first();
            if ($existing) {
                $error = 'Đơn này đã có xác minh tiền COD.';

                return;
            }

            $verification = OrderCodVerification::query()->create([
                'order_id' => $orderId,
                'verified_amount' => $this->calculator->fromMinor($this->calculator->toMinor($amount)),
                'verified_by' => (int) $admin->id,
                'verified_at' => now(),
                'note' => trim($note) !== '' ? mb_substr(trim($note), 0, 500) : null,
                'evidence_filename' => $filename,
            ]);

            $pending = OrderRefund::query()
                ->where('order_id', $orderId)
                ->where('status', RefundStatus::PENDING_VERIFICATION)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($pending as $refund) {
                $refund->status = RefundStatus::VERIFIED;
                $refund->verification_id = (int) $verification->id;
                $refund->verified_amount_snapshot = $verification->verified_amount;
                $refund->save();
                $this->history($refund, RefundStatus::PENDING_VERIFICATION, RefundStatus::VERIFIED, $admin, 'Đã xác minh tiền COD');
            }
        });

        return $error === null
            ? ['ok' => true, 'message' => 'Đã xác minh tiền COD.']
            : ['ok' => false, 'message' => $error];
    }

    /**
     * @return array{ok: bool, message: string, id?: int}
     */
    public function openFromReturn(int $returnRequestId): array
    {
        $admin = $this->admin();
        if (! $admin || ! AdminPermission::can($admin, 'order.manage')) {
            return ['ok' => false, 'message' => 'Bạn không có quyền lập hồ sơ hoàn tiền.'];
        }
        if (! $this->tableReady()) {
            return ['ok' => false, 'message' => 'Chức năng hoàn tiền chưa sẵn sàng.'];
        }

        $error = null;
        $refundId = 0;

        DB::transaction(function () use ($returnRequestId, $admin, &$error, &$refundId) {
            $request = OrderReturnRequest::query()->where('id', $returnRequestId)->lockForUpdate()->first();
            if (! $request || (string) $request->status !== ReturnStatus::PASSED) {
                $error = 'Chỉ yêu cầu kiểm tra đạt mới được lập hồ sơ hoàn tiền.';

                return;
            }

            $order = Transaction::query()->where('id', (int) $request->order_id)->lockForUpdate()->first();
            $payment = Payment::query()->where('order_id', (int) $request->order_id)->lockForUpdate()->first();
            if (! $order || ! $payment || (string) $payment->method !== Payment::METHOD_COD) {
                $error = 'Chỉ hỗ trợ hoàn tiền đơn COD.';

                return;
            }

            $open = OrderRefund::query()
                ->where('return_request_id', $returnRequestId)
                ->where('status', '!=', RefundStatus::REJECTED)
                ->lockForUpdate()
                ->first();
            if ($open) {
                $error = 'Yêu cầu này đã có hồ sơ hoàn tiền.';

                return;
            }

            $allocation = $this->calculator->allocateOrder($order);
            if (! $allocation['ok']) {
                $error = $allocation['message'];

                return;
            }

            $items = OrderReturnRequestItem::query()
                ->where('return_request_id', $returnRequestId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $lines = [];
            $totalMinor = 0;
            foreach ($items as $item) {
                if ($item->qty_inspection_passed === null) {
                    $error = 'Chưa ghi nhận số lượng kiểm tra đạt.';

                    return;
                }
                $passed = (int) $item->qty_inspection_passed;
                $held = $this->heldRefundQty((int) $item->id);
                $eligible = $passed - $held;
                if ($eligible <= 0) {
                    continue;
                }
                $line = $allocation['lines'][(int) $item->order_item_id] ?? null;
                if ($line === null) {
                    $error = 'Không tính được tiền hoàn cho dòng hàng.';

                    return;
                }
                $already = $this->refundedOrHeldQtyForOrderItem((int) $item->order_item_id);
                $refundMinor = $this->calculator->refundMinorForQty(
                    (int) $line['net_minor'],
                    (int) $line['qty'],
                    $already,
                    $eligible
                );
                $totalMinor += $refundMinor;
                $lines[] = [$item, $line, $eligible, $refundMinor];
            }

            if ($lines === [] || $totalMinor <= 0) {
                $error = 'Không còn số lượng đủ điều kiện hoàn tiền.';

                return;
            }

            $verification = OrderCodVerification::query()->where('order_id', (int) $order->id)->lockForUpdate()->first();
            $status = $verification ? RefundStatus::VERIFIED : RefundStatus::PENDING_VERIFICATION;

            $refund = OrderRefund::query()->create([
                'return_request_id' => $returnRequestId,
                'order_id' => (int) $order->id,
                'user_id' => (int) $request->user_id,
                'verification_id' => $verification?->id,
                'status' => $status,
                'calculated_amount' => $this->calculator->fromMinor($totalMinor),
                'verified_amount_snapshot' => $verification?->verified_amount,
            ]);

            foreach ($lines as [$item, $line, $eligible, $refundMinor]) {
                OrderRefundItem::query()->create([
                    'refund_id' => (int) $refund->id,
                    'return_request_item_id' => (int) $item->id,
                    'order_item_id' => (int) $item->order_item_id,
                    'qty' => $eligible,
                    'line_subtotal' => $this->calculator->fromMinor((int) $line['line_subtotal_minor']),
                    'allocated_discount' => $this->calculator->fromMinor((int) $line['discount_minor']),
                    'line_net' => $this->calculator->fromMinor((int) $line['net_minor']),
                    'refund_amount' => $this->calculator->fromMinor($refundMinor),
                    'created_at' => now(),
                ]);
            }

            $this->history($refund, null, $status, $admin, 'Lập hồ sơ hoàn tiền theo công thức');
            $refundId = (int) $refund->id;
        });

        return $error === null
            ? ['ok' => true, 'message' => 'Đã lập hồ sơ hoàn tiền.', 'id' => $refundId]
            : ['ok' => false, 'message' => $error];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function approve(int $refundId): array
    {
        $admin = $this->admin();
        if (! $admin || ! AdminPermission::can($admin, 'order.refund.confirm')) {
            return ['ok' => false, 'message' => 'Chỉ Admin được duyệt hoàn tiền.'];
        }

        return $this->move($refundId, RefundStatus::VERIFIED, RefundStatus::REFUND_PENDING, $admin, 'Duyệt số tiền hoàn theo công thức');
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function confirm(int $refundId, string $amount, string $method, string $reference, string $note, ?UploadedFile $evidence): array
    {
        $admin = $this->admin();
        if (! $admin || ! AdminPermission::can($admin, 'order.refund.confirm')) {
            return ['ok' => false, 'message' => 'Chỉ Admin được xác nhận hoàn tiền.'];
        }
        if (! $this->tableReady()) {
            return ['ok' => false, 'message' => 'Chức năng hoàn tiền chưa sẵn sàng.'];
        }

        $method = trim($method);
        $reference = trim($reference);
        if ($method === '' || $reference === '') {
            return ['ok' => false, 'message' => 'Cần phương thức hoàn và mã tham chiếu.'];
        }

        $filename = $this->storeEvidence($evidence);
        $error = null;

        DB::transaction(function () use ($refundId, $amount, $method, $reference, $note, $filename, $admin, &$error) {
            $refund = OrderRefund::query()->where('id', $refundId)->lockForUpdate()->first();
            if (! $refund || (string) $refund->status !== RefundStatus::REFUND_PENDING) {
                $error = 'Hồ sơ chưa sẵn sàng để xác nhận hoàn tiền.';

                return;
            }

            $verification = OrderCodVerification::query()->where('order_id', (int) $refund->order_id)->lockForUpdate()->first();
            if (! $verification) {
                $error = 'Chưa xác minh tiền COD đã thu.';

                return;
            }

            $calculated = $this->calculator->toMinor((string) $refund->calculated_amount);
            $confirmed = $this->calculator->toMinor($amount);
            if ($confirmed !== $calculated) {
                $error = 'Số tiền xác nhận phải bằng số tiền hoàn theo công thức.';

                return;
            }

            OrderRefund::query()->where('order_id', (int) $refund->order_id)->orderBy('id')->lockForUpdate()->get();
            $already = 0;
            $rows = OrderRefund::query()
                ->where('order_id', (int) $refund->order_id)
                ->where('status', RefundStatus::REFUNDED)
                ->get();
            foreach ($rows as $row) {
                $already += $this->calculator->toMinor((string) $row->refunded_amount);
            }
            $cap = $this->calculator->toMinor((string) $verification->verified_amount);
            if ($already + $confirmed > $cap) {
                $error = 'Tổng hoàn tiền vượt số COD đã xác minh.';

                return;
            }

            $refund->status = RefundStatus::REFUNDED;
            $refund->verification_id = (int) $verification->id;
            $refund->verified_amount_snapshot = $verification->verified_amount;
            $refund->refunded_amount = $refund->calculated_amount;
            $refund->refunded_at = now();
            $refund->refund_method = mb_substr($method, 0, 64);
            $refund->reference = mb_substr($reference, 0, 120);
            $refund->note = trim($note) !== '' ? mb_substr(trim($note), 0, 500) : null;
            $refund->evidence_filename = $filename;
            $refund->save();
            $this->history($refund, RefundStatus::REFUND_PENDING, RefundStatus::REFUNDED, $admin, $reference);
        });

        return $error === null
            ? ['ok' => true, 'message' => 'Đã ghi nhận hoàn tiền.']
            : ['ok' => false, 'message' => $error];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function reject(int $refundId, string $reason): array
    {
        $admin = $this->admin();
        if (! $admin || ! AdminPermission::can($admin, 'order.refund.confirm')) {
            return ['ok' => false, 'message' => 'Chỉ Admin được từ chối hoàn tiền.'];
        }
        $reason = trim($reason);
        if ($reason === '') {
            return ['ok' => false, 'message' => 'Vui lòng nhập lý do từ chối.'];
        }

        $error = null;
        DB::transaction(function () use ($refundId, $reason, $admin, &$error) {
            $refund = OrderRefund::query()->where('id', $refundId)->lockForUpdate()->first();
            if (! $refund || in_array((string) $refund->status, [RefundStatus::REFUNDED, RefundStatus::REJECTED], true)) {
                $error = 'Không thể từ chối hồ sơ này.';

                return;
            }
            $from = (string) $refund->status;
            $refund->status = RefundStatus::REJECTED;
            $refund->reject_reason = mb_substr($reason, 0, 500);
            $refund->save();
            $this->history($refund, $from, RefundStatus::REJECTED, $admin, $reason);
        });

        return $error === null
            ? ['ok' => true, 'message' => 'Đã từ chối hồ sơ hoàn tiền.']
            : ['ok' => false, 'message' => $error];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function staffList(): array
    {
        if (! $this->tableReady()) {
            return [];
        }

        return OrderRefund::query()->orderByDesc('id')->limit(100)->get()->map(fn (OrderRefund $row) => [
            'id' => (int) $row->id,
            'order_id' => (int) $row->order_id,
            'return_request_id' => (int) $row->return_request_id,
            'status' => (string) $row->status,
            'status_label' => RefundStatus::label((string) $row->status),
            'calculated_amount' => (string) $row->calculated_amount,
        ])->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function staffDetail(int $refundId): ?array
    {
        if (! $this->tableReady()) {
            return null;
        }
        $refund = OrderRefund::query()->with(['items', 'histories'])->find($refundId);
        if (! $refund) {
            return null;
        }

        return $this->present($refund, true);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function customerForReturn(int $userId, int $returnRequestId): ?array
    {
        if (! $this->tableReady()) {
            return null;
        }
        $refund = OrderRefund::query()
            ->where('return_request_id', $returnRequestId)
            ->where('user_id', $userId)
            ->where('status', '!=', RefundStatus::REJECTED)
            ->orderByDesc('id')
            ->first();

        return $refund ? $this->present($refund, false) : null;
    }

    public function verificationForOrder(int $orderId): ?OrderCodVerification
    {
        if (! $this->tableReady()) {
            return null;
        }

        return OrderCodVerification::query()->where('order_id', $orderId)->first();
    }

    private function move(int $refundId, string $from, string $to, Admin $admin, string $note): array
    {
        if (! $this->tableReady()) {
            return ['ok' => false, 'message' => 'Chức năng hoàn tiền chưa sẵn sàng.'];
        }

        $error = null;
        DB::transaction(function () use ($refundId, $from, $to, $admin, $note, &$error) {
            $refund = OrderRefund::query()->where('id', $refundId)->lockForUpdate()->first();
            if (! $refund || (string) $refund->status !== $from) {
                $error = 'Không thể chuyển trạng thái hồ sơ hoàn tiền.';

                return;
            }
            if (! OrderCodVerification::query()->where('order_id', (int) $refund->order_id)->exists()) {
                $error = 'Chưa xác minh tiền COD đã thu.';

                return;
            }
            $refund->status = $to;
            $refund->save();
            $this->history($refund, $from, $to, $admin, $note);
        });

        return $error === null
            ? ['ok' => true, 'message' => 'Đã cập nhật hồ sơ hoàn tiền.']
            : ['ok' => false, 'message' => $error];
    }

    private function heldRefundQty(int $returnItemId): int
    {
        return (int) DB::table('order_refund_items')
            ->join('order_refunds', 'order_refunds.id', '=', 'order_refund_items.refund_id')
            ->where('order_refund_items.return_request_item_id', $returnItemId)
            ->whereIn('order_refunds.status', RefundStatus::HOLDS_AMOUNT)
            ->sum('order_refund_items.qty');
    }

    private function refundedOrHeldQtyForOrderItem(int $orderItemId): int
    {
        return (int) DB::table('order_refund_items')
            ->join('order_refunds', 'order_refunds.id', '=', 'order_refund_items.refund_id')
            ->where('order_refund_items.order_item_id', $orderItemId)
            ->whereIn('order_refunds.status', RefundStatus::HOLDS_AMOUNT)
            ->sum('order_refund_items.qty');
    }

    private function history(OrderRefund $refund, ?string $from, string $to, Admin $admin, string $note): void
    {
        OrderRefundHistory::query()->create([
            'refund_id' => (int) $refund->id,
            'from_status' => $from,
            'to_status' => $to,
            'actor_id' => (int) $admin->id,
            'actor_name' => mb_substr((string) ($admin->name ?? $admin->email ?? 'Admin'), 0, 120),
            'note' => $note !== '' ? mb_substr($note, 0, 500) : null,
            'created_at' => now(),
        ]);
    }

    private function storeEvidence(?UploadedFile $file): ?string
    {
        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            return null;
        }
        try {
            return $this->uploads->store($file, UploadImage::uploadRoot() . DIRECTORY_SEPARATOR . 'refunds', 'rf');
        } catch (RuntimeException) {
            return null;
        }
    }

    private function admin(): ?Admin
    {
        $admin = Auth::guard('admin')->user();

        return $admin instanceof Admin ? $admin : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(OrderRefund $refund, bool $staff): array
    {
        $items = [];
        foreach ($refund->items as $item) {
            $items[] = [
                'qty' => (int) $item->qty,
                'refund_amount' => (string) $item->refund_amount,
                'allocated_discount' => (string) $item->allocated_discount,
                'line_net' => (string) $item->line_net,
            ];
        }
        $history = [];
        foreach ($refund->histories as $row) {
            $history[] = [
                'to_label' => RefundStatus::label((string) $row->to_status),
                'actor_name' => $staff ? (string) $row->actor_name : 'Cửa hàng',
                'note' => $row->note,
                'changed_at' => $row->created_at ? $row->created_at->timezone('Asia/Ho_Chi_Minh')->format('H:i d/m/Y') : '',
            ];
        }

        return [
            'id' => (int) $refund->id,
            'order_id' => (int) $refund->order_id,
            'return_request_id' => (int) $refund->return_request_id,
            'status' => (string) $refund->status,
            'status_label' => RefundStatus::label((string) $refund->status),
            'calculated_amount' => (string) $refund->calculated_amount,
            'refunded_amount' => $refund->refunded_amount,
            'refund_method' => $refund->refund_method,
            'reference' => $refund->reference,
            'note' => $refund->note,
            'items' => $items,
            'history' => $history,
        ];
    }
}
