<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\OrderItem;
use App\Models\OrderReturnAttachment;
use App\Models\OrderReturnRequest;
use App\Models\OrderReturnRequestItem;
use App\Models\OrderReturnStatusHistory;
use App\Models\OrderReturnSupplement;
use App\Models\Transaction;
use App\Models\User;
use App\Support\Admin\AdminPermission;
use App\Support\Admin\UploadImage;
use App\Support\Storefront\ReturnStatus;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Yêu cầu trả hàng và kiểm tra. Không hoàn tiền, không nhập kho, không gọi FIFO restore.
 */
class OrderReturnService
{
    public function __construct(private readonly UploadImage $uploads)
    {
    }

    public function tableReady(): bool
    {
        return Schema::hasTable('order_return_requests')
            && Schema::hasTable('order_return_request_items')
            && Schema::hasTable('order_return_status_histories');
    }

    public function uploadDirectory(): string
    {
        return UploadImage::uploadRoot() . DIRECTORY_SEPARATOR . 'returns';
    }

    /**
     * @param  array<int, int>  $quantities  order_item_id => qty
     * @param  list<UploadedFile>  $files
     * @return array{ok: bool, message: string, id?: int}
     */
    public function create(User $user, int $orderId, array $quantities, string $reason, string $note, array $files): array
    {
        if (! $this->tableReady()) {
            return ['ok' => false, 'message' => 'Chức năng trả hàng chưa sẵn sàng.'];
        }

        $reason = trim($reason);
        $note = trim($note);
        if ($reason === '') {
            return ['ok' => false, 'message' => 'Vui lòng nhập lý do trả hàng.'];
        }

        $lines = [];
        foreach ($quantities as $itemId => $qty) {
            $itemId = (int) $itemId;
            $qty = (int) $qty;
            if ($itemId <= 0 || $qty === 0) {
                continue;
            }
            if ($qty < 0) {
                return ['ok' => false, 'message' => 'Số lượng trả không hợp lệ.'];
            }
            $lines[$itemId] = $qty;
        }
        if ($lines === []) {
            return ['ok' => false, 'message' => 'Chọn ít nhất một sản phẩm và số lượng trả.'];
        }

        $error = null;
        $requestId = 0;

        DB::transaction(function () use ($user, $orderId, $lines, $reason, $note, &$error, &$requestId) {
            $order = Transaction::query()->where('id', $orderId)->lockForUpdate()->first();
            if (! $order || (int) $order->user_id !== (int) $user->id) {
                $error = 'Không tìm thấy đơn hàng.';

                return;
            }
            if ((string) $order->status !== Transaction::STATUS_COMPLETED) {
                $error = 'Chỉ đơn đã hoàn thành mới được yêu cầu trả hàng.';

                return;
            }

            $itemIds = array_keys($lines);
            sort($itemIds);
            $orderItems = OrderItem::query()
                ->where('order_id', $orderId)
                ->whereIn('id', $itemIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($orderItems->count() !== count($itemIds)) {
                $error = 'Sản phẩm không thuộc đơn hàng này.';

                return;
            }

            OrderReturnRequest::query()->where('order_id', $orderId)->orderBy('id')->lockForUpdate()->get();
            OrderReturnRequestItem::query()->whereIn('order_item_id', $itemIds)->orderBy('id')->lockForUpdate()->get();

            foreach ($lines as $itemId => $qty) {
                $bought = (int) $orderItems[$itemId]->qty;
                $used = $this->sumReservedQty($itemId);
                $remain = $bought - $used;
                if ($qty > $remain) {
                    $error = 'Số lượng trả vượt quá số lượng còn được yêu cầu.';

                    return;
                }
            }

            $request = OrderReturnRequest::query()->create([
                'order_id' => $orderId,
                'user_id' => (int) $user->id,
                'status' => ReturnStatus::PENDING,
                'reason' => mb_substr($reason, 0, 500),
                'note' => $note !== '' ? mb_substr($note, 0, 1000) : null,
            ]);

            foreach ($lines as $itemId => $qty) {
                OrderReturnRequestItem::query()->create([
                    'return_request_id' => (int) $request->id,
                    'order_item_id' => $itemId,
                    'qty' => $qty,
                ]);
            }

            $this->writeHistory($request, null, ReturnStatus::PENDING, 'customer', (int) $user->id, (string) $user->name, $reason);
            $requestId = (int) $request->id;
        });

        if ($error !== null) {
            return ['ok' => false, 'message' => $error];
        }

        $this->storeFiles($requestId, null, $files);

        return ['ok' => true, 'message' => 'Đã gửi yêu cầu trả hàng.', 'id' => $requestId];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function cancel(User $user, int $requestId): array
    {
        if (! $this->tableReady()) {
            return ['ok' => false, 'message' => 'Chức năng trả hàng chưa sẵn sàng.'];
        }

        $error = null;
        DB::transaction(function () use ($user, $requestId, &$error) {
            $request = OrderReturnRequest::query()->where('id', $requestId)->lockForUpdate()->first();
            if (! $request || (int) $request->user_id !== (int) $user->id) {
                $error = 'Không tìm thấy yêu cầu trả hàng.';

                return;
            }
            if (! in_array((string) $request->status, ReturnStatus::CUSTOMER_CANCEL, true)) {
                $error = 'Chỉ hủy được yêu cầu đang chờ tiếp nhận hoặc chờ bổ sung thông tin.';

                return;
            }

            $from = (string) $request->status;
            $request->status = ReturnStatus::CANCELLED;
            $request->save();
            $this->writeHistory($request, $from, ReturnStatus::CANCELLED, 'customer', (int) $user->id, (string) $user->name, 'Khách hủy yêu cầu');
        });

        return $error === null
            ? ['ok' => true, 'message' => 'Đã hủy yêu cầu trả hàng.']
            : ['ok' => false, 'message' => $error];
    }

    /**
     * @param  list<UploadedFile>  $files
     * @return array{ok: bool, message: string}
     */
    public function supplement(User $user, int $requestId, string $body, array $files): array
    {
        if (! $this->tableReady() || ! Schema::hasTable('order_return_supplements')) {
            return ['ok' => false, 'message' => 'Chức năng trả hàng chưa sẵn sàng.'];
        }

        $body = trim($body);
        if ($body === '') {
            return ['ok' => false, 'message' => 'Vui lòng nhập nội dung bổ sung.'];
        }

        $error = null;
        $supplementId = 0;
        DB::transaction(function () use ($user, $requestId, $body, &$error, &$supplementId) {
            $request = OrderReturnRequest::query()->where('id', $requestId)->lockForUpdate()->first();
            if (! $request || (int) $request->user_id !== (int) $user->id) {
                $error = 'Không tìm thấy yêu cầu trả hàng.';

                return;
            }
            if ((string) $request->status !== ReturnStatus::WAITING) {
                $error = 'Chỉ bổ sung thông tin khi yêu cầu đang chờ khách bổ sung.';

                return;
            }

            $supplement = OrderReturnSupplement::query()->create([
                'return_request_id' => $requestId,
                'user_id' => (int) $user->id,
                'body' => mb_substr($body, 0, 1000),
                'created_at' => now(),
            ]);
            $supplementId = (int) $supplement->id;
        });

        if ($error !== null) {
            return ['ok' => false, 'message' => $error];
        }

        $this->storeFiles($requestId, $supplementId, $files);

        return ['ok' => true, 'message' => 'Đã gửi thông tin bổ sung.'];
    }

    /**
     * @param  array<int, int>  $received
     * @return array{ok: bool, message: string}
     */
    public function transition(int $requestId, string $toStatus, string $note, string $rejectReason, array $received, array $inspected = []): array
    {
        $admin = Auth::guard('admin')->user();
        if (! $admin instanceof Admin || ! AdminPermission::can($admin, 'order.manage')) {
            return ['ok' => false, 'message' => 'Bạn không có quyền xử lý yêu cầu trả hàng.'];
        }
        if (! $this->tableReady()) {
            return ['ok' => false, 'message' => 'Chức năng trả hàng chưa sẵn sàng.'];
        }

        $toStatus = trim($toStatus);
        $note = trim($note);
        $rejectReason = trim($rejectReason);
        if ($toStatus === ReturnStatus::REJECTED && $rejectReason === '') {
            return ['ok' => false, 'message' => 'Vui lòng nhập lý do từ chối.'];
        }

        $error = null;
        DB::transaction(function () use ($requestId, $toStatus, $note, $rejectReason, $received, $inspected, $admin, &$error) {
            $request = OrderReturnRequest::query()->where('id', $requestId)->lockForUpdate()->first();
            if (! $request) {
                $error = 'Không tìm thấy yêu cầu trả hàng.';

                return;
            }

            $from = (string) $request->status;
            if (! in_array($toStatus, ReturnStatus::staffNext($from), true)) {
                $error = 'Không thể chuyển trạng thái yêu cầu trả hàng theo bước này.';

                return;
            }

            $items = OrderReturnRequestItem::query()
                ->where('return_request_id', $requestId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($toStatus === ReturnStatus::RECEIVED) {
                foreach ($items as $item) {
                    $qty = (int) ($received[(int) $item->id] ?? 0);
                    if ($qty <= 0 || $qty > (int) $item->qty) {
                        $error = 'Số lượng thực nhận phải lớn hơn 0 và không vượt số lượng yêu cầu.';

                        return;
                    }
                    $item->qty_received = $qty;
                    $item->save();
                }
            }

            if (in_array($toStatus, [ReturnStatus::PASSED, ReturnStatus::FAILED], true)) {
                $passedTotal = 0;
                foreach ($items as $item) {
                    if (! array_key_exists((int) $item->id, $inspected)) {
                        $error = 'Phải ghi số lượng kiểm tra đạt cho từng dòng hàng.';

                        return;
                    }
                    $passedQty = (int) $inspected[(int) $item->id];
                    $receivedQty = (int) ($item->qty_received ?? 0);
                    if ($passedQty < 0 || $passedQty > $receivedQty) {
                        $error = 'Số lượng kiểm tra đạt không được vượt số lượng thực nhận.';

                        return;
                    }
                    $passedTotal += $passedQty;
                    $item->qty_inspection_passed = $passedQty;
                    $item->inspection_note = $note !== '' ? mb_substr($note, 0, 500) : $item->inspection_note;
                    $item->save();
                }
                if ($toStatus === ReturnStatus::PASSED && $passedTotal <= 0) {
                    $error = 'Kiểm tra đạt phải có ít nhất một sản phẩm đạt.';

                    return;
                }
                if ($toStatus === ReturnStatus::FAILED && $passedTotal !== 0) {
                    $error = 'Kiểm tra không đạt thì số lượng đạt phải bằng 0.';

                    return;
                }
            }

            $request->status = $toStatus;
            if ($toStatus === ReturnStatus::REJECTED) {
                $request->reject_reason = mb_substr($rejectReason, 0, 500);
            }
            $request->save();

            $historyNote = $toStatus === ReturnStatus::REJECTED ? $rejectReason : $note;
            $this->writeHistory(
                $request,
                $from,
                $toStatus,
                'admin',
                (int) $admin->id,
                (string) ($admin->name ?? $admin->email ?? 'Admin'),
                $historyNote
            );
        });

        return $error === null
            ? ['ok' => true, 'message' => 'Đã cập nhật yêu cầu trả hàng.']
            : ['ok' => false, 'message' => $error];
    }

    public function reservedQty(int $orderItemId): int
    {
        if (! $this->tableReady() || $orderItemId <= 0) {
            return 0;
        }

        return $this->sumReservedQty($orderItemId);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function customerList(int $userId): array
    {
        if (! $this->tableReady() || $userId <= 0) {
            return [];
        }

        return OrderReturnRequest::query()
            ->where('user_id', $userId)
            ->orderByDesc('id')
            ->get()
            ->map(fn (OrderReturnRequest $row) => $this->summary($row))
            ->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function customerDetail(User $user, int $requestId): ?array
    {
        if (! $this->tableReady()) {
            return null;
        }
        $request = OrderReturnRequest::query()->with(['items.orderItem', 'histories', 'supplements', 'attachments'])->find($requestId);
        if (! $request || (int) $request->user_id !== (int) $user->id) {
            return null;
        }

        return $this->detail($request, false);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function staffList(): array
    {
        if (! $this->tableReady()) {
            return [];
        }

        return OrderReturnRequest::query()
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (OrderReturnRequest $row) => $this->summary($row))
            ->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function staffDetail(int $requestId): ?array
    {
        if (! $this->tableReady()) {
            return null;
        }
        $request = OrderReturnRequest::query()->with(['items.orderItem', 'histories', 'supplements', 'attachments'])->find($requestId);

        return $request ? $this->detail($request, true) : null;
    }

    /**
     * @return array<int, array{item_id: int, name: string, bought: int, remain: int}>
     */
    public function returnableLines(User $user, int $orderId): array
    {
        $order = Transaction::query()->find($orderId);
        if (! $order || (int) $order->user_id !== (int) $user->id || (string) $order->status !== Transaction::STATUS_COMPLETED) {
            return [];
        }

        $lines = [];
        foreach (OrderItem::query()->where('order_id', $orderId)->orderBy('id')->get() as $item) {
            $remain = (int) $item->qty - $this->reservedQty((int) $item->id);
            $lines[] = [
                'item_id' => (int) $item->id,
                'name' => (string) $item->product_name,
                'bought' => (int) $item->qty,
                'remain' => max(0, $remain),
            ];
        }

        return $lines;
    }

    public function attachmentPath(int $requestId, string $filename): ?string
    {
        $filename = basename($filename);
        if (! $this->tableReady() || ! Schema::hasTable('order_return_attachments')) {
            return null;
        }
        $exists = OrderReturnAttachment::query()
            ->where('return_request_id', $requestId)
            ->where('filename', $filename)
            ->exists();
        if (! $exists) {
            return null;
        }
        $path = $this->uploadDirectory() . DIRECTORY_SEPARATOR . $filename;

        return is_file($path) ? $path : null;
    }

    private function sumReservedQty(int $orderItemId): int
    {
        return (int) DB::table('order_return_request_items')
            ->join('order_return_requests', 'order_return_requests.id', '=', 'order_return_request_items.return_request_id')
            ->where('order_return_request_items.order_item_id', $orderItemId)
            ->whereIn('order_return_requests.status', ReturnStatus::RESERVED)
            ->sum('order_return_request_items.qty');
    }

    /**
     * @param  list<UploadedFile>  $files
     */
    private function storeFiles(int $requestId, ?int $supplementId, array $files): void
    {
        if ($requestId <= 0 || ! Schema::hasTable('order_return_attachments')) {
            return;
        }

        $count = 0;
        foreach ($files as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }
            if ($count >= 3) {
                break;
            }
            try {
                $name = $this->uploads->store($file, $this->uploadDirectory(), 'rt');
            } catch (RuntimeException) {
                continue;
            }
            OrderReturnAttachment::query()->create([
                'return_request_id' => $requestId,
                'supplement_id' => $supplementId,
                'filename' => $name,
                'created_at' => now(),
            ]);
            $count++;
        }
    }

    private function writeHistory(
        OrderReturnRequest $request,
        ?string $from,
        string $to,
        string $actorType,
        int $actorId,
        string $actorName,
        string $note
    ): void {
        OrderReturnStatusHistory::query()->create([
            'return_request_id' => (int) $request->id,
            'from_status' => $from,
            'to_status' => $to,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'actor_name' => mb_substr($actorName, 0, 120),
            'note' => $note !== '' ? mb_substr($note, 0, 500) : null,
            'created_at' => now(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(OrderReturnRequest $row): array
    {
        return [
            'id' => (int) $row->id,
            'order_id' => (int) $row->order_id,
            'status' => (string) $row->status,
            'status_label' => ReturnStatus::label((string) $row->status),
            'reason' => (string) $row->reason,
            'created_at' => $row->created_at ? $row->created_at->timezone('Asia/Ho_Chi_Minh')->format('H:i d/m/Y') : '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(OrderReturnRequest $request, bool $staff): array
    {
        $items = [];
        foreach ($request->items as $item) {
            $items[] = [
                'id' => (int) $item->id,
                'order_item_id' => (int) $item->order_item_id,
                'name' => (string) ($item->orderItem->product_name ?? ''),
                'qty' => (int) $item->qty,
                'qty_received' => $item->qty_received,
                'qty_inspection_passed' => $item->qty_inspection_passed,
                'inspection_note' => $item->inspection_note,
            ];
        }

        $history = [];
        foreach ($request->histories as $row) {
            $history[] = [
                'from_label' => $row->from_status ? ReturnStatus::label((string) $row->from_status) : null,
                'to_label' => ReturnStatus::label((string) $row->to_status),
                'actor_name' => $staff ? (string) ($row->actor_name ?: $row->actor_type) : ((string) $row->actor_type === 'customer' ? 'Bạn' : 'Cửa hàng'),
                'actor_id' => $staff ? $row->actor_id : null,
                'note' => $row->note,
                'changed_at' => $row->created_at ? $row->created_at->timezone('Asia/Ho_Chi_Minh')->format('H:i d/m/Y') : '',
            ];
        }

        $supplements = [];
        foreach ($request->supplements as $row) {
            $supplements[] = [
                'body' => (string) $row->body,
                'created_at' => $row->created_at ? $row->created_at->timezone('Asia/Ho_Chi_Minh')->format('H:i d/m/Y') : '',
            ];
        }

        return [
            'id' => (int) $request->id,
            'order_id' => (int) $request->order_id,
            'status' => (string) $request->status,
            'status_label' => ReturnStatus::label((string) $request->status),
            'reason' => (string) $request->reason,
            'note' => $request->note,
            'reject_reason' => $request->reject_reason,
            'can_cancel' => in_array((string) $request->status, ReturnStatus::CUSTOMER_CANCEL, true),
            'can_supplement' => (string) $request->status === ReturnStatus::WAITING,
            'next' => $staff ? ReturnStatus::staffNext((string) $request->status) : [],
            'items' => $items,
            'history' => $history,
            'supplements' => $supplements,
            'attachments' => $request->attachments->pluck('filename')->all(),
        ];
    }
}
