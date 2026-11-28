<?php

namespace App\Support\Inventory;

/** Nguồn lớp tồn FIFO. */
final class FifoLayerSource
{
    public const RECEIPT = 'receipt';

    /** Tồn kho trước Phase 5 — không phải lịch sử nhập theo lô thật. */
    public const LEGACY_OPENING = 'legacy_opening';

    /** Điều chỉnh tăng kiểm kê — không gắn phiếu nhập mua. */
    public const ADJUSTMENT_INCREASE = 'adjustment_in';

    public const REFERENCE_STOCK_MOVEMENT = 'stock_movement';

    public const COST_METHOD_FIFO = 'fifo';

    public const COST_METHOD_LEGACY = 'legacy_variant';
}