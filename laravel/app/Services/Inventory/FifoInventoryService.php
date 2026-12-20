<?php

namespace App\Services\Inventory;

use App\Models\InventoryCostLayer;
use App\Models\OrderItem;
use App\Models\OrderItemCostAllocation;
use App\Models\ProductVariant;
use App\Services\InventoryService;
use App\Support\Inventory\FifoLayerSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * FIFO — phân bổ giá vốn theo lô nhập (cũ nhất trước).
 */
final class FifoInventoryService
{
    public function isEnabled(): bool
    {
        return Schema::hasTable('inventory_cost_layers')
            && Schema::hasTable('order_item_cost_allocations');
    }

    public function createLayerFromReceipt(
        int $productId,
        int $variantId,
        int $stockReceiptItemId,
        int $qty,
        float $unitCost,
        ?\DateTimeInterface $receivedAt = null
    ): InventoryCostLayer {
        if (! $this->isEnabled() || $qty <= 0) {
            throw new RuntimeException('FIFO chưa bật hoặc số lượng lớp không hợp lệ.');
        }

        return InventoryCostLayer::query()->create([
            'product_id' => $productId,
            'variant_id' => $variantId,
            'stock_receipt_item_id' => $stockReceiptItemId,
            'source_type' => FifoLayerSource::RECEIPT,
            'qty_initial' => $qty,
            'qty_remaining' => $qty,
            'unit_cost' => round(max(0, $unitCost), 2),
            'received_at' => $receivedAt ?? now(),
            'status' => InventoryCostLayer::STATUS_OPEN,
        ]);
    }

    /**
     * Lớp tăng từ điều chỉnh tồn — không dùng stock_receipt_item_id.
     */
    public function createAdjustmentIncreaseLayer(
        int $productId,
        int $variantId,
        int $qty,
        float $unitCost,
        ?int $stockMovementId = null
    ): InventoryCostLayer {
        if (! $this->isEnabled() || $qty <= 0) {
            throw new RuntimeException('FIFO chưa bật hoặc số lượng điều chỉnh không hợp lệ.');
        }

        $payload = [
            'product_id' => $productId,
            'variant_id' => $variantId,
            'stock_receipt_item_id' => null,
            'source_type' => FifoLayerSource::ADJUSTMENT_INCREASE,
            'qty_initial' => $qty,
            'qty_remaining' => $qty,
            'unit_cost' => round(max(0, $unitCost), 2),
            'received_at' => now(),
            'status' => InventoryCostLayer::STATUS_OPEN,
        ];

        if ($stockMovementId !== null && $stockMovementId > 0
            && Schema::hasColumn('inventory_cost_layers', 'source_reference_type')) {
            $payload['source_reference_type'] = FifoLayerSource::REFERENCE_STOCK_MOVEMENT;
            $payload['source_reference_id'] = $stockMovementId;
        }

        return InventoryCostLayer::query()->create($payload);
    }

    /**
     * Tiêu thụ lớp theo FIFO khi giảm tồn (điều chỉnh / kiểm kê) — không ghi order allocation.
     */
    public function consumeLayersForQty(int $variantId, int $qty): void
    {
        if (! $this->isEnabled() || $variantId <= 0) {
            return;
        }
        if ($qty <= 0) {
            return;
        }

        $needed = $qty;
        $layers = InventoryCostLayer::query()
            ->where('variant_id', $variantId)
            ->where('qty_remaining', '>', 0)
            ->whereIn('status', [InventoryCostLayer::STATUS_OPEN, InventoryCostLayer::STATUS_DEPLETED])
            ->orderBy('received_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($layers as $layer) {
            if ($needed <= 0) {
                break;
            }
            $take = min($needed, (int) $layer->qty_remaining);
            if ($take <= 0) {
                continue;
            }
            $remaining = (int) $layer->qty_remaining - $take;
            $layer->qty_remaining = $remaining;
            $layer->status = $remaining > 0 ? InventoryCostLayer::STATUS_OPEN : InventoryCostLayer::STATUS_DEPLETED;
            $layer->save();
            $needed -= $take;
        }

        if ($needed > 0) {
            throw new RuntimeException(
                'Không đủ lô FIFO để giảm tồn biến thể #' . $variantId . ' (thiếu ' . $needed . ').'
            );
        }
    }

    public function resolveDefaultUnitCostForVariant(ProductVariant $variant): float
    {
        $cost = round(max(0, (float) $variant->cost_price), 2);
        if ($cost > 0) {
            return $cost;
        }
        if (! $this->isEnabled()) {
            return 0.0;
        }

        $rows = InventoryCostLayer::query()
            ->where('variant_id', (int) $variant->id)
            ->where('qty_remaining', '>', 0)
            ->get(['qty_remaining', 'unit_cost']);

        $qtySum = 0;
        $value = 0.0;
        foreach ($rows as $row) {
            $q = (int) $row->qty_remaining;
            $qtySum += $q;
            $value += $q * (float) $row->unit_cost;
        }

        return $qtySum > 0 ? round($value / $qtySum, 2) : 0.0;
    }

    public function assertLayersMatchStock(int $variantId, int $expectedStock): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $sum = $this->sumRemainingQty($variantId);
        if ($sum !== $expectedStock) {
            throw new RuntimeException(
                'Tổng lớp FIFO (' . $sum . ') không khớp tồn biến thể #' . $variantId . ' (' . $expectedStock . ').'
            );
        }
    }

    /**
     * @return array{total_cost: float, unit_cost: float, allocations: list<array<string, mixed>>}
     */
    public function allocateForOrderItem(int $orderItemId, int $variantId, int $qty): array
    {
        if (! $this->isEnabled()) {
            throw new RuntimeException('FIFO chưa bật.');
        }
        if ($orderItemId <= 0 || $variantId <= 0 || $qty <= 0) {
            throw new RuntimeException('Phân bổ FIFO không hợp lệ.');
        }

        $existing = OrderItemCostAllocation::query()
            ->where('order_item_id', $orderItemId)
            ->lockForUpdate()
            ->get();
        if ($existing->isNotEmpty()) {
            $allocated = 0;
            $totalCost = 0.0;
            $allocRows = [];
            foreach ($existing as $alloc) {
                $active = max(0, (int) $alloc->qty - (int) ($alloc->qty_restored ?? 0));
                $allocated += $active;
                $lineCost = round((float) $alloc->unit_cost * $active, 2);
                $totalCost += $lineCost;
                $allocRows[] = [
                    'cost_layer_id' => (int) $alloc->cost_layer_id,
                    'qty' => $active,
                    'unit_cost' => (float) $alloc->unit_cost,
                    'line_cost' => $lineCost,
                ];
            }
            if ($allocated !== $qty) {
                throw new RuntimeException('Dòng đơn #' . $orderItemId . ' đã có phân bổ FIFO, không phân bổ lại.');
            }

            $totalCost = round($totalCost, 2);

            return [
                'total_cost' => $totalCost,
                'unit_cost' => $qty > 0 ? round($totalCost / $qty, 2) : 0.0,
                'allocations' => $allocRows,
            ];
        }

        $needed = $qty;
        $totalCost = 0.0;
        $allocRows = [];

        $layers = InventoryCostLayer::query()
            ->where('variant_id', $variantId)
            ->where('qty_remaining', '>', 0)
            ->whereIn('status', [InventoryCostLayer::STATUS_OPEN, InventoryCostLayer::STATUS_DEPLETED])
            ->orderBy('received_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($layers as $layer) {
            if ($needed <= 0) {
                break;
            }
            $take = min($needed, (int) $layer->qty_remaining);
            if ($take <= 0) {
                continue;
            }

            $unit = (float) $layer->unit_cost;
            $lineCost = round($unit * $take, 2);
            $remaining = (int) $layer->qty_remaining - $take;

            $layer->qty_remaining = $remaining;
            $layer->status = $remaining > 0 ? InventoryCostLayer::STATUS_OPEN : InventoryCostLayer::STATUS_DEPLETED;
            $layer->save();

            $allocPayload = [
                'order_item_id' => $orderItemId,
                'cost_layer_id' => (int) $layer->id,
                'qty' => $take,
                'unit_cost' => $unit,
                'line_cost' => $lineCost,
            ];
            if (Schema::hasColumn('order_item_cost_allocations', 'qty_restored')) {
                $allocPayload['qty_restored'] = 0;
            }
            OrderItemCostAllocation::query()->create($allocPayload);

            $allocRows[] = [
                'cost_layer_id' => (int) $layer->id,
                'qty' => $take,
                'unit_cost' => $unit,
                'line_cost' => $lineCost,
            ];
            $totalCost += $lineCost;
            $needed -= $take;
        }

        if ($needed > 0) {
            throw new RuntimeException(
                'Không đủ lô tồn FIFO cho biến thể #' . $variantId . ' (thiếu ' . $needed . ').'
            );
        }

        $totalCost = round($totalCost, 2);
        $unitAvg = $qty > 0 ? round($totalCost / $qty, 2) : 0.0;

        if (Schema::hasColumn('order_items', 'fifo_cost_total')) {
            OrderItem::query()->where('id', $orderItemId)->update([
                'fifo_cost_total' => $totalCost,
                'cost_method' => FifoLayerSource::COST_METHOD_FIFO,
                'cost_price' => $unitAvg,
            ]);
        }

        return [
            'total_cost' => $totalCost,
            'unit_cost' => $unitAvg,
            'allocations' => $allocRows,
        ];
    }

    public function returnedQtyForOrderItem(int $orderItemId): int
    {
        if (! $this->isEnabled() || $orderItemId <= 0) {
            return 0;
        }
        if (! Schema::hasColumn('order_item_cost_allocations', 'qty_restored')) {
            return 0;
        }

        return (int) OrderItemCostAllocation::query()
            ->where('order_item_id', $orderItemId)
            ->sum('qty_restored');
    }

    public function restorableQtyForOrderItem(int $orderItemId): int
    {
        if (! $this->isEnabled() || $orderItemId <= 0) {
            return 0;
        }

        $total = 0;
        $allocations = OrderItemCostAllocation::query()
            ->where('order_item_id', $orderItemId)
            ->get(['qty', 'qty_restored']);

        foreach ($allocations as $alloc) {
            $total += max(0, (int) $alloc->qty - (int) ($alloc->qty_restored ?? 0));
        }

        return $total;
    }

    /**
     * Hoàn một phần: FIFO layers + tồn vật lý + movement (cùng transaction).
     * Không đổi fifo_cost_total trên order_items.
     *
     * @return int Số lượng đã hoàn thực tế
     */
    public function restorePartialForOrderItem(
        int $orderItemId,
        int $qty,
        int $actorId = 0,
        ?string $note = null
    ): int {
        if (! $this->isEnabled() || $orderItemId <= 0 || $qty <= 0) {
            return 0;
        }
        if (! Schema::hasColumn('order_item_cost_allocations', 'qty_restored')) {
            throw new RuntimeException('Hoàn một phần FIFO cần migration Phase 5.1 (qty_restored).');
        }

        $restored = 0;
        DB::transaction(function () use ($orderItemId, $qty, $actorId, $note, &$restored) {
            /** @var OrderItem|null $orderItem */
            $orderItem = OrderItem::query()->where('id', $orderItemId)->lockForUpdate()->first();
            if (! $orderItem) {
                throw new RuntimeException('Dòng đơn #' . $orderItemId . ' không tồn tại.');
            }

            $restorable = $this->restorableQtyForOrderItem($orderItemId);
            if ($restorable <= 0) {
                return;
            }
            if ($qty > $restorable) {
                throw new RuntimeException(
                    'Không thể hoàn ' . $qty . ' — chỉ còn ' . $restorable . ' trong phân bổ FIFO của dòng #' . $orderItemId . '.'
                );
            }

            $layerQty = $this->restorePartialLayersLocked($orderItemId, $qty);
            if ($layerQty <= 0) {
                throw new RuntimeException('Hoàn FIFO một phần thất bại cho dòng #' . $orderItemId . '.');
            }

            $variantId = (int) $orderItem->variant_id;
            if ($variantId <= 0) {
                throw new RuntimeException('Dòng đơn #' . $orderItemId . ' không có variant_id để hoàn kho.');
            }

            ProductVariant::query()->where('id', $variantId)->lockForUpdate()->first();

            /** @var InventoryService $inventory */
            $inventory = app(InventoryService::class);
            $orderRef = (int) $orderItem->order_id;
            $movementNote = $note !== null && $note !== ''
                ? $note
                : 'Hoàn một phần dòng đơn #' . $orderItemId . ' (đơn #' . $orderRef . ')';
            $stockResult = $inventory->restoreForOrder($variantId, $layerQty, $orderRef, $actorId, $movementNote);
            if (empty($stockResult['ok'])) {
                throw new RuntimeException((string) ($stockResult['message'] ?? 'Hoàn kho thất bại.'));
            }

            $variant = ProductVariant::query()->where('id', $variantId)->first();
            if ($variant) {
                $this->assertLayersMatchStock($variantId, (int) $variant->stock);
            }

            $restored = $layerQty;
        });

        return $restored;
    }

    /**
     * Chỉ khôi phục lớ FIFO + qty_restored (caller phải giữ lock / transaction).
     */
    private function restorePartialLayersLocked(int $orderItemId, int $qty): int
    {
        $remaining = $qty;
        $restored = 0;

        $allocations = OrderItemCostAllocation::query()
            ->where('order_item_id', $orderItemId)
            ->orderByDesc('id')
            ->lockForUpdate()
            ->get();

        foreach ($allocations as $alloc) {
            if ($remaining <= 0) {
                break;
            }
            $already = (int) ($alloc->qty_restored ?? 0);
            $active = max(0, (int) $alloc->qty - $already);
            if ($active <= 0) {
                continue;
            }

            $give = min($remaining, $active);

            /** @var InventoryCostLayer|null $layer */
            $layer = InventoryCostLayer::query()->where('id', (int) $alloc->cost_layer_id)->lockForUpdate()->first();
            if ($layer) {
                $layer->qty_remaining = (int) $layer->qty_remaining + $give;
                $layer->status = InventoryCostLayer::STATUS_OPEN;
                $layer->save();
            }

            $alloc->qty_restored = $already + $give;
            $alloc->save();

            $remaining -= $give;
            $restored += $give;
        }

        if ($remaining > 0) {
            throw new RuntimeException('Hoàn FIFO một phần thất bại cho dòng #' . $orderItemId . '.');
        }

        return $restored;
    }

    /** Hoàn toàn bộ phân bổ FIFO còn lại của dòng đơn (hủy đơn / hoàn kho). */
    public function restoreForOrderItem(int $orderItemId): void
    {
        if (! $this->isEnabled() || $orderItemId <= 0) {
            return;
        }

        if (! Schema::hasColumn('order_item_cost_allocations', 'qty_restored')) {
            $allocations = OrderItemCostAllocation::query()
                ->where('order_item_id', $orderItemId)
                ->lockForUpdate()
                ->get();

            foreach ($allocations as $alloc) {
                $giveBack = (int) $alloc->qty;
                if ($giveBack <= 0) {
                    $alloc->delete();

                    continue;
                }

                /** @var InventoryCostLayer|null $layer */
                $layer = InventoryCostLayer::query()->where('id', (int) $alloc->cost_layer_id)->lockForUpdate()->first();
                if ($layer) {
                    $layer->qty_remaining = (int) $layer->qty_remaining + $giveBack;
                    $layer->status = InventoryCostLayer::STATUS_OPEN;
                    $layer->save();
                }
                $alloc->delete();
            }

            return;
        }

        DB::transaction(function () use ($orderItemId) {
            $remaining = $this->restorableQtyForOrderItem($orderItemId);
            if ($remaining <= 0) {
                OrderItemCostAllocation::query()->where('order_item_id', $orderItemId)->delete();

                return;
            }

            $this->restorePartialForOrderItem($orderItemId, $remaining);
            OrderItemCostAllocation::query()->where('order_item_id', $orderItemId)->delete();
        });
    }

    public function sumRemainingQty(int $variantId): int
    {
        if (! $this->isEnabled()) {
            return 0;
        }

        return (int) InventoryCostLayer::query()
            ->where('variant_id', $variantId)
            ->sum('qty_remaining');
    }
}