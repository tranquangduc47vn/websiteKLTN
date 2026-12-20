<?php

namespace App\Services\Inventory;

use App\Models\InventoryReconciliation;
use App\Models\InventoryReconciliationLine;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Services\InventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Đối soát tồn: ghi phiếu kiểm đếm, chỉ Admin phê duyệt mới điều chỉnh kho.
 * Không xóa lịch sử. Không tự áp dụng số kiểm đếm.
 */
final class InventoryReconciliationService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly FifoInventoryService $fifo,
        private readonly \App\Services\AuditLogService $audit,
    ) {
    }

    public function tablesReady(): bool
    {
        return Schema::hasTable('inventory_reconciliations')
            && Schema::hasTable('inventory_reconciliation_lines');
    }

    /**
     * @param  list<array{variant_id: int, counted_qty: int, reason: string}>  $lines
     * @return array{ok: bool, message: string, id?: int}
     */
    public function recordCount(array $lines, int $countedBy, string $note = ''): array
    {
        if (! $this->tablesReady()) {
            return ['ok' => false, 'message' => 'Chưa có bảng đối soát tồn kho trên database này.'];
        }
        if ($countedBy <= 0) {
            return ['ok' => false, 'message' => 'Không xác định được người kiểm đếm.'];
        }
        if ($lines === []) {
            return ['ok' => false, 'message' => 'Phiếu đối soát cần ít nhất một biến thể.'];
        }

        try {
            $id = DB::transaction(function () use ($lines, $countedBy, $note) {
                $sheet = InventoryReconciliation::query()->create([
                    'code' => 'DS' . now()->format('YmdHis') . random_int(10, 99),
                    'status' => InventoryReconciliation::STATUS_PENDING,
                    'counted_by' => $countedBy,
                    'counted_at' => now(),
                    'note' => trim($note) !== '' ? trim($note) : null,
                ]);

                $seen = [];
                foreach ($lines as $line) {
                    $variantId = (int) ($line['variant_id'] ?? 0);
                    $counted = (int) ($line['counted_qty'] ?? -1);
                    $reason = trim((string) ($line['reason'] ?? ''));
                    if ($variantId <= 0 || isset($seen[$variantId])) {
                        throw new RuntimeException('Biến thể trên phiếu đối soát không hợp lệ hoặc bị trùng.');
                    }
                    if ($counted < 0) {
                        throw new RuntimeException('Số kiểm đếm không được âm.');
                    }
                    $seen[$variantId] = true;

                    $variant = ProductVariant::query()->where('id', $variantId)->lockForUpdate()->first();
                    if (! $variant) {
                        throw new RuntimeException('Biến thể #' . $variantId . ' không tồn tại.');
                    }

                    $system = (int) $variant->stock;
                    $variance = $counted - $system;
                    if ($variance !== 0 && $reason === '') {
                        throw new RuntimeException('Cần lý do khi số kiểm đếm khác tồn hệ thống (' . $variant->sku . ').');
                    }
                    if ($reason === '') {
                        $reason = 'Khớp tồn hệ thống';
                    }

                    InventoryReconciliationLine::query()->create([
                        'reconciliation_id' => (int) $sheet->id,
                        'variant_id' => $variantId,
                        'system_qty' => $system,
                        'counted_qty' => $counted,
                        'variance' => $variance,
                        'fifo_remaining' => $this->fifo->isEnabled() ? $this->fifo->sumRemainingQty($variantId) : $system,
                        'reason' => $reason,
                    ]);
                }

                $this->audit->record(
                    'inventory.reconciliation.create',
                    'Lập phiếu đối soát ' . $sheet->code,
                    'inventory_reconciliation',
                    (int) $sheet->id,
                    null,
                    ['status' => InventoryReconciliation::STATUS_PENDING, 'code' => (string) $sheet->code],
                    'inventory.reconciliation.create:' . $sheet->id
                );

                return (int) $sheet->id;
            });
        } catch (RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }

        return ['ok' => true, 'message' => 'Đã ghi phiếu kiểm đếm. Tồn kho chưa thay đổi cho đến khi Admin phê duyệt.', 'id' => $id];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function approve(int $reconciliationId, int $approvedBy): array
    {
        if (! $this->tablesReady()) {
            return ['ok' => false, 'message' => 'Chưa có bảng đối soát tồn kho trên database này.'];
        }
        if ($approvedBy <= 0) {
            return ['ok' => false, 'message' => 'Không xác định được người phê duyệt.'];
        }

        try {
            DB::transaction(function () use ($reconciliationId, $approvedBy) {
                $sheet = InventoryReconciliation::query()->where('id', $reconciliationId)->lockForUpdate()->first();
                if (! $sheet) {
                    throw new RuntimeException('Phiếu đối soát không tồn tại.');
                }
                if ((string) $sheet->status !== InventoryReconciliation::STATUS_PENDING) {
                    throw new RuntimeException('Phiếu đối soát đã được xử lý, không phê duyệt lại.');
                }

                $lines = InventoryReconciliationLine::query()
                    ->where('reconciliation_id', $reconciliationId)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                foreach ($lines as $line) {
                    if ((int) $line->variance === 0) {
                        continue;
                    }

                    $variant = ProductVariant::query()->where('id', (int) $line->variant_id)->lockForUpdate()->first();
                    if (! $variant) {
                        throw new RuntimeException('Biến thể #' . (int) $line->variant_id . ' không còn tồn tại.');
                    }
                    if ((int) $variant->stock !== (int) $line->system_qty) {
                        throw new RuntimeException(
                            'Tồn hệ thống của ' . $variant->sku . ' đã đổi sau khi kiểm đếm. Lập phiếu mới, không áp dụng số cũ.'
                        );
                    }

                    $note = 'Đối soát ' . $sheet->code . ': ' . $line->reason;
                    $result = $this->inventory->adjustStock(
                        (int) $line->variant_id,
                        (int) $line->counted_qty,
                        $note,
                        $approvedBy,
                        false
                    );
                    if (empty($result['ok'])) {
                        throw new RuntimeException((string) ($result['message'] ?? 'Điều chỉnh kho thất bại.'));
                    }

                    $movementId = (int) StockMovement::query()
                        ->where('variant_id', (int) $line->variant_id)
                        ->where('movement_type', StockMovement::TYPE_ADJUST)
                        ->where('note', $note)
                        ->orderByDesc('id')
                        ->value('id');
                    $line->stock_movement_id = $movementId > 0 ? $movementId : null;
                    $line->save();
                }

                $sheet->status = InventoryReconciliation::STATUS_APPROVED;
                $sheet->approved_by = $approvedBy;
                $sheet->approved_at = now();
                $sheet->save();

                $this->audit->record(
                    'inventory.reconciliation.approve',
                    'Duyệt phiếu đối soát ' . $sheet->code,
                    'inventory_reconciliation',
                    (int) $sheet->id,
                    ['status' => InventoryReconciliation::STATUS_PENDING],
                    ['status' => InventoryReconciliation::STATUS_APPROVED, 'code' => (string) $sheet->code],
                    'inventory.reconciliation.approve:' . $sheet->id
                );
            });
        } catch (RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }

        return ['ok' => true, 'message' => 'Đã phê duyệt đối soát và ghi điều chỉnh kho.'];
    }
}
