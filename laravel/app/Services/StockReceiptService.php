<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockReceipt;
use App\Models\StockReceiptItem;
use App\Models\Supplier;
use App\Services\StockReceipt\StockReceiptMarginValidator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Phiếu nhập. Port Stock_service.
 *
 * Tạo phiếu từ form admin là xác nhận ngay và cộng tồn trong cùng transaction.
 * Sửa / hủy chỉ phiếu nháp. Hủy nháp không đổi tồn. Phiếu đã nhập không hoàn kho.
 */
class StockReceiptService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly VariantStockService $variants,
        private readonly StockReceiptMarginValidator $margins,
        private readonly AuditLogService $audit,
    ) {
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array{ok: bool, message: string, receipt_id?: int, receipt_code?: string}
     */
    /**
     * @param  list<int>  $marginConfirmedVariantIds
     */
    public function createConfirmed(
        int $supplierId,
        string $note,
        array $lines,
        int $adminId,
        array $marginConfirmedVariantIds = [],
        array $marginConfirmBases = []
    ): array {
        return $this->store($supplierId, $note, $lines, $adminId, true, $marginConfirmedVariantIds, $marginConfirmBases);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array{ok: bool, warnings: list<array<string, mixed>>}
     */
    public function previewMarginWarnings(array $lines): array
    {
        $validation = $this->validateLines($lines);
        if (! $validation['ok']) {
            return ['ok' => false, 'warnings' => [], 'message' => implode(' ', $validation['errors'])];
        }

        return [
            'ok' => true,
            'warnings' => $this->margins->warningsForLines($validation['lines']),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array{ok: bool, message: string, receipt_id?: int}
     */
    public function updateDraft(int $receiptId, int $supplierId, string $note, array $lines): array
    {
        $supplier = $this->activeSupplier($supplierId);
        if (! $supplier['ok']) {
            return $supplier;
        }

        $receipt = StockReceipt::query()->find($receiptId);
        if (! $receipt) {
            return ['ok' => false, 'message' => 'Phiếu nhập không tồn tại.'];
        }
        if ((string) $receipt->status !== StockReceipt::STATUS_DRAFT) {
            return ['ok' => false, 'message' => 'Chỉ được sửa phiếu ở trạng thái nháp.'];
        }

        $validation = $this->validateLines($lines);
        if (! $validation['ok']) {
            return ['ok' => false, 'message' => implode(' ', $validation['errors'])];
        }

        $totals = $this->totals($validation['lines']);

        DB::transaction(function () use ($receipt, $supplierId, $note, $validation, $totals) {
            $receipt->supplier_id = $supplierId;
            $receipt->note = trim($note);
            $receipt->total_qty = $totals['qty'];
            $receipt->total_amount = $totals['amount'];
            $receipt->save();

            StockReceiptItem::query()->where('receipt_id', $receipt->id)->delete();
            $this->insertLines((int) $receipt->id, $validation['lines']);
        });

        return ['ok' => true, 'message' => 'Đã cập nhật phiếu nháp.', 'receipt_id' => $receiptId];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    /**
     * @param  list<int>  $marginConfirmedVariantIds
     */
    public function confirm(int $receiptId, int $adminId, array $marginConfirmedVariantIds = [], array $marginConfirmBases = []): array
    {
        try {
            return DB::transaction(function () use ($receiptId, $adminId, $marginConfirmedVariantIds, $marginConfirmBases) {
                $receipt = StockReceipt::query()->where('id', $receiptId)->lockForUpdate()->first();
                if (! $receipt) {
                    return ['ok' => false, 'message' => 'Phiếu nhập không tồn tại.'];
                }
                if ((string) $receipt->status !== StockReceipt::STATUS_DRAFT) {
                    return ['ok' => false, 'message' => 'Phiếu đã xác nhận hoặc đã hủy, không thể xác nhận lại.'];
                }

                $items = StockReceiptItem::query()->where('receipt_id', $receiptId)->orderBy('id')->get();
                if ($items->isEmpty()) {
                    return ['ok' => false, 'message' => 'Phiếu không có dòng sản phẩm.'];
                }

                $now = now()->timestamp;
                $lines = [];
                foreach ($items as $item) {
                    $variant = ProductVariant::query()->find((int) $item->variant_id);
                    if (! $variant) {
                        return ['ok' => false, 'message' => 'Biến thể không còn tồn tại trên phiếu nháp.'];
                    }
                    $currentCost = round((float) $variant->cost_price, 2);
                    $savedCost = round((float) $item->unit_cost, 2);
                    if ($currentCost <= 0) {
                        return ['ok' => false, 'message' => 'Biến thể ' . $variant->sku . ' chưa có giá vốn.'];
                    }
                    if (abs($currentCost - $savedCost) > 0.009) {
                        return ['ok' => false, 'message' => 'Giá vốn ' . $variant->sku . ' đã thay đổi kể từ khi lập phiếu. Cập nhật phiếu nháp rồi xác nhận lại.'];
                    }
                    $qty = (int) $item->qty;
                    $lines[] = [
                        'variant_id' => (int) $item->variant_id,
                        'product_id' => (int) $variant->product_id,
                        'size' => (string) $item->size_name,
                        'color' => (string) $item->color_name,
                        'qty' => $qty,
                        'unit_cost' => $currentCost,
                        'subtotal' => $currentCost * $qty,
                    ];
                }

                $this->margins->assertConfirmationsOrFail($lines, $marginConfirmedVariantIds, $marginConfirmBases);
                $lines = $this->margins->enrichSnapshotMetadata($lines, $marginConfirmedVariantIds, $adminId, $marginConfirmBases);
                $this->updateLineSnapshots((int) $receipt->id, $lines);

                $applied = $this->applyLines((int) $receipt->id, (string) $receipt->receipt_code, $lines, $adminId, $now);
                $receipt->status = StockReceipt::STATUS_CONFIRMED;
                $receipt->confirmed_by = $adminId > 0 ? $adminId : null;
                $receipt->confirmed_at = now();
                $receipt->total_amount = $applied;
                $receipt->save();

                $this->audit->record(
                    'stock.receipt.confirm',
                    'Xác nhận phiếu nhập ' . $receipt->receipt_code,
                    'stock_receipt',
                    (int) $receipt->id,
                    ['status' => StockReceipt::STATUS_DRAFT],
                    ['status' => StockReceipt::STATUS_CONFIRMED, 'receipt_code' => (string) $receipt->receipt_code],
                    'stock.receipt.confirm:' . $receipt->id
                );

                return ['ok' => true, 'message' => 'Đã xác nhận phiếu ' . $receipt->receipt_code . ' và cộng tồn kho.'];
            });
        } catch (RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function cancel(int $receiptId): array
    {
        $receipt = StockReceipt::query()->find($receiptId);
        if (! $receipt) {
            return ['ok' => false, 'message' => 'Phiếu nhập không tồn tại.'];
        }
        if ((string) $receipt->status !== StockReceipt::STATUS_DRAFT) {
            return ['ok' => false, 'message' => 'Chỉ hủy được phiếu nháp.'];
        }

        $receipt->status = StockReceipt::STATUS_CANCELLED;
        $receipt->cancelled_at = now();
        $receipt->save();

        return ['ok' => true, 'message' => 'Đã hủy phiếu ' . $receipt->receipt_code . '.'];
    }

    public function statusLabel(string $status): string
    {
        return match ($status) {
            StockReceipt::STATUS_DRAFT => 'Nháp',
            StockReceipt::STATUS_CONFIRMED => 'Đã nhập',
            StockReceipt::STATUS_CANCELLED => 'Đã hủy',
            default => $status,
        };
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array{ok: bool, message: string, receipt_id?: int, receipt_code?: string}
     */
    /**
     * @param  list<int>  $marginConfirmedVariantIds
     */
    private function store(
        int $supplierId,
        string $note,
        array $lines,
        int $adminId,
        bool $confirm,
        array $marginConfirmedVariantIds = [],
        array $marginConfirmBases = []
    ): array {
        $supplier = $this->activeSupplier($supplierId);
        if (! $supplier['ok']) {
            return $supplier;
        }

        $validation = $this->validateLines($lines);
        if (! $validation['ok']) {
            return ['ok' => false, 'message' => implode(' ', $validation['errors'])];
        }

        $totals = $this->totals($validation['lines']);

        try {
            $this->margins->assertConfirmationsOrFail($validation['lines'], $marginConfirmedVariantIds, $marginConfirmBases);
            $snapshotLines = $this->margins->enrichSnapshotMetadata(
                $validation['lines'],
                $marginConfirmedVariantIds,
                $adminId,
                $marginConfirmBases
            );
        } catch (RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }

        try {
            return DB::transaction(function () use ($supplierId, $note, $adminId, $confirm, $snapshotLines, $totals) {
                $now = now()->timestamp;
                $code = $this->nextCode();
                $receipt = StockReceipt::query()->create([
                    'receipt_code' => $code,
                    'supplier_id' => $supplierId,
                    'status' => $confirm ? StockReceipt::STATUS_CONFIRMED : StockReceipt::STATUS_DRAFT,
                    'note' => trim($note),
                    'total_qty' => $totals['qty'],
                    'total_amount' => $totals['amount'],
                    'receipt_date' => now()->toDateString(),
                    'created_by' => $adminId > 0 ? $adminId : null,
                    'confirmed_by' => $confirm && $adminId > 0 ? $adminId : null,
                    'confirmed_at' => $confirm ? now() : null,
                    'cancelled_at' => null,
                ]);

                $this->insertLines((int) $receipt->id, $snapshotLines);

                if ($confirm) {
                    $amount = $this->applyLines((int) $receipt->id, $code, $snapshotLines, $adminId, $now);
                    if ($amount > 0) {
                        $receipt->total_amount = $amount;
                        $receipt->save();
                    }
                    $this->audit->record(
                        'stock.receipt.confirm',
                        'Nhập kho phiếu ' . $code,
                        'stock_receipt',
                        (int) $receipt->id,
                        null,
                        ['status' => StockReceipt::STATUS_CONFIRMED, 'receipt_code' => $code],
                        'stock.receipt.confirm:' . $receipt->id
                    );
                }

                return [
                    'ok' => true,
                    'message' => 'Đã nhập kho thành công. Mã phiếu ' . $code . '.',
                    'receipt_id' => (int) $receipt->id,
                    'receipt_code' => $code,
                ];
            });
        } catch (RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array{ok: bool, errors: list<string>, lines: list<array<string, mixed>>}
     */
    private function validateLines(array $lines): array
    {
        $errors = [];
        $normalized = [];

        if ($lines === []) {
            return ['ok' => false, 'errors' => ['Phiếu nhập cần ít nhất một dòng sản phẩm.'], 'lines' => []];
        }

        foreach ($lines as $idx => $line) {
            $variantId = (int) ($line['variant_id'] ?? 0);
            $qty = (int) ($line['qty'] ?? 0);
            $costBasis = array_key_exists('unit_cost_basis', $line)
                ? (float) $line['unit_cost_basis']
                : null;

            if ($variantId <= 0) {
                $productId = (int) ($line['product_id'] ?? 0);
                if ($productId > 0) {
                    $product = Product::query()->find($productId);
                    if ($product) {
                        $resolved = $this->variants->resolveVariant(
                            $product,
                            (string) ($line['color'] ?? ''),
                            (string) ($line['size'] ?? '')
                        );
                        $variantId = (int) ($resolved['variant_id'] ?? 0);
                    }
                }
            }

            if ($variantId <= 0) {
                $errors[] = 'Dòng ' . ($idx + 1) . ': chọn biến thể (SKU).';

                continue;
            }

            $variant = ProductVariant::query()->find($variantId);
            if (! $variant || (string) $variant->status !== ProductVariant::STATUS_ACTIVE) {
                $errors[] = 'Dòng ' . ($idx + 1) . ': biến thể không tồn tại hoặc đã ngưng.';

                continue;
            }

            if ($qty < 0) {
                $errors[] = 'Dòng ' . ($idx + 1) . ': số lượng không được âm.';

                continue;
            }
            if ($qty <= 0 || $qty > 999999) {
                $errors[] = 'Dòng ' . ($idx + 1) . ': số lượng phải từ 1 đến 999.999.';

                continue;
            }
            $unitCost = round((float) $variant->cost_price, 2);
            if ($unitCost <= 0) {
                $errors[] = 'Dòng ' . ($idx + 1) . ' (' . $variant->sku . '): chưa thiết lập giá vốn tại sản phẩm.';

                continue;
            }

            if ($costBasis !== null && abs($costBasis - $unitCost) > 0.009) {
                $errors[] = 'Dòng ' . ($idx + 1) . ' (' . $variant->sku . '): giá vốn đã thay đổi (hiển thị '
                    . number_format($costBasis, 0, ',', '.') . ' → hiện tại '
                    . number_format($unitCost, 0, ',', '.') . '). Tải lại phiếu và xác nhận lại.';

                continue;
            }

            $key = (string) $variantId;
            if (isset($normalized[$key])) {
                $normalized[$key]['qty'] += $qty;
            } else {
                $normalized[$key] = [
                    'variant_id' => $variantId,
                    'product_id' => (int) $variant->product_id,
                    'size' => (string) $variant->size,
                    'color' => (string) $variant->color,
                    'qty' => $qty,
                    'unit_cost' => $unitCost,
                    'subtotal' => $unitCost * $qty,
                ];
            }
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors, 'lines' => []];
        }

        foreach ($normalized as &$row) {
            $row['subtotal'] = $row['unit_cost'] * $row['qty'];
        }
        unset($row);

        return ['ok' => true, 'errors' => [], 'lines' => array_values($normalized)];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function applyLines(int $receiptId, string $code, array $lines, int $adminId, int $now): float
    {
        $receiptItemIds = StockReceiptItem::query()
            ->where('receipt_id', $receiptId)
            ->pluck('id', 'variant_id');

        $total = 0.0;
        $products = [];
        foreach ($lines as $line) {
            $variantId = (int) $line['variant_id'];
            $applied = $this->inventory->receiveStock(
                $variantId,
                (int) $line['qty'],
                (float) $line['unit_cost'],
                (float) $line['subtotal'],
                $receiptId,
                $code,
                $adminId,
                $now,
                (int) ($line['product_id'] ?? 0),
                (int) ($receiptItemIds[$variantId] ?? 0) ?: null,
            );
            if (empty($applied['ok'])) {
                throw new RuntimeException((string) ($applied['message'] ?? 'Nhập kho thất bại.'));
            }
            $total += (float) $applied['line_amount'];
            $products[(int) $applied['product_id']] = true;
        }

        foreach (array_keys($products) as $productId) {
            $this->inventory->syncProductQuantityCache($productId);
        }

        return $total;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function insertLines(int $receiptId, array $lines): void
    {
        $hasSnapshot = Schema::hasColumn('stock_receipt_items', 'sale_price_at_import');

        foreach ($lines as $line) {
            $row = [
                'receipt_id' => $receiptId,
                'variant_id' => $line['variant_id'],
                'sku' => (string) (ProductVariant::query()->where('id', $line['variant_id'])->value('sku') ?? ''),
                'color_name' => (string) ($line['color'] ?? ''),
                'size_name' => (string) ($line['size'] ?? ''),
                'qty' => $line['qty'],
                'unit_cost' => $line['unit_cost'],
                'line_total' => $line['subtotal'],
                'note' => '',
            ];
            if ($hasSnapshot) {
                $row['product_id'] = $line['product_id'] ?? null;
                $row['sale_price_at_import'] = $line['sale_price_at_import'] ?? null;
                $row['sale_price_status_at_import'] = $line['sale_price_status_at_import'] ?? null;
                $row['import_margin_warning'] = (int) ($line['import_margin_warning'] ?? 0);
                $row['warning_confirmed_by'] = $line['warning_confirmed_by'] ?? null;
                $row['warning_confirmed_at'] = $line['warning_confirmed_at'] ?? null;
            }
            StockReceiptItem::query()->create($row);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function updateLineSnapshots(int $receiptId, array $lines): void
    {
        if (! Schema::hasColumn('stock_receipt_items', 'sale_price_at_import')) {
            return;
        }

        foreach ($lines as $line) {
            StockReceiptItem::query()
                ->where('receipt_id', $receiptId)
                ->where('variant_id', (int) $line['variant_id'])
                ->update([
                    'product_id' => $line['product_id'] ?? null,
                    'sale_price_at_import' => $line['sale_price_at_import'] ?? null,
                    'sale_price_status_at_import' => $line['sale_price_status_at_import'] ?? null,
                    'import_margin_warning' => (int) ($line['import_margin_warning'] ?? 0),
                    'warning_confirmed_by' => $line['warning_confirmed_by'] ?? null,
                    'warning_confirmed_at' => $line['warning_confirmed_at'] ?? null,
                ]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array{qty: int, amount: float}
     */
    private function totals(array $lines): array
    {
        $qty = 0;
        $amount = 0.0;
        foreach ($lines as $line) {
            $qty += (int) $line['qty'];
            $amount += (float) $line['subtotal'];
        }

        return ['qty' => $qty, 'amount' => $amount];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    private function activeSupplier(int $supplierId): array
    {
        if ($supplierId <= 0) {
            return ['ok' => false, 'message' => 'Vui lòng chọn nhà cung cấp trước khi nhập kho.'];
        }
        $supplier = Supplier::query()->find($supplierId);
        if (! $supplier || (string) $supplier->status !== 'active') {
            return ['ok' => false, 'message' => 'Nhà cung cấp không hợp lệ hoặc đã ngưng hoạt động.'];
        }

        return ['ok' => true, 'message' => ''];
    }

    private function nextCode(): string
    {
        $date = now()->format('Ymd');
        $prefix = 'PN' . $date;
        $seq = 1;
        $row = DB::table('stock_receipts')
            ->where('receipt_code', 'like', $prefix . '%')
            ->orderByDesc('receipt_code')
            ->lockForUpdate()
            ->first();
        if ($row && preg_match('/^PN' . $date . '(\d{3})$/', (string) $row->receipt_code, $match)) {
            $seq = (int) $match[1] + 1;
        }

        $code = $prefix . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
        $attempts = 0;
        while (StockReceipt::query()->where('receipt_code', $code)->exists() && $attempts < 5) {
            $attempts++;
            $seq++;
            $code = $prefix . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
        }

        return $code;
    }
}
