<?php

namespace App\Services;

use App\Models\OrderItem;
use App\Models\Transaction;
use App\Support\Payment\LargestRemainder;

/**
 * Tính tiền hoàn từ giá dòng và discount đã lưu trên đơn.
 * Không tính lại voucher. Không hoàn phí vận chuyển.
 */
class OrderRefundCalculator
{
    /**
     * @return array{ok: bool, message: string, lines?: array<int, array<string, int|string>>}
     */
    public function allocateOrder(Transaction $order): array
    {
        $items = OrderItem::query()->where('order_id', (int) $order->id)->orderBy('id')->get();
        if ($items->isEmpty()) {
            return ['ok' => false, 'message' => 'Đơn hàng không có dòng sản phẩm.'];
        }

        $weights = [];
        $ids = [];
        foreach ($items as $item) {
            $minor = $this->toMinor((string) $item->line_subtotal);
            $expected = $this->toMinor((string) $item->unit_price) * (int) $item->qty;
            if ($minor !== $expected) {
                return ['ok' => false, 'message' => 'Giá dòng hàng không khớp số lượng và đơn giá.'];
            }
            $weights[] = $minor;
            $ids[] = (int) $item->id;
        }

        $goods = array_sum($weights);
        $discount = $this->toMinor((string) $order->discount_amount);
        if ($discount < 0 || $discount > $goods) {
            return ['ok' => false, 'message' => 'Giảm giá vượt tổng giá trị hàng.'];
        }

        $allocated = LargestRemainder::allocate($weights, $discount);
        $lines = [];
        $discountSum = 0;
        foreach ($ids as $index => $itemId) {
            $lineDiscount = $allocated[$index];
            if ($lineDiscount > $weights[$index]) {
                return ['ok' => false, 'message' => 'Giảm giá phân bổ vượt giá trị dòng hàng.'];
            }
            $discountSum += $lineDiscount;
            $item = $items[$index];
            $lines[$itemId] = [
                'order_item_id' => $itemId,
                'qty' => (int) $item->qty,
                'line_subtotal_minor' => $weights[$index],
                'discount_minor' => $lineDiscount,
                'net_minor' => $weights[$index] - $lineDiscount,
            ];
        }

        if ($discountSum !== $discount) {
            return ['ok' => false, 'message' => 'Tổng giảm giá phân bổ không khớp đơn hàng.'];
        }

        return ['ok' => true, 'message' => '', 'lines' => $lines];
    }

    /**
     * Tiền hoàn cho một phần số lượng, dựa trên giá thực trả của cả dòng.
     * Các lần hoàn liên tiếp cộng lại đúng bằng giá trị dòng khi hoàn hết số lượng mua.
     */
    public function refundMinorForQty(int $lineNetMinor, int $boughtQty, int $alreadyRefundedQty, int $refundQty): int
    {
        if ($boughtQty <= 0 || $refundQty <= 0 || $alreadyRefundedQty < 0 || $alreadyRefundedQty + $refundQty > $boughtQty) {
            throw new \InvalidArgumentException('Số lượng hoàn không hợp lệ.');
        }

        $units = LargestRemainder::allocate(array_fill(0, $boughtQty, 1), $lineNetMinor);

        return array_sum(array_slice($units, $alreadyRefundedQty, $refundQty));
    }

    public function toMinor(string $amount): int
    {
        $normalized = number_format((float) $amount, 2, '.', '');
        [$major, $cents] = explode('.', $normalized);

        return ((int) $major * 100) + (int) $cents;
    }

    public function fromMinor(int $minor): string
    {
        $sign = $minor < 0 ? '-' : '';
        $minor = abs($minor);

        return $sign . intdiv($minor, 100) . '.' . str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }
}
