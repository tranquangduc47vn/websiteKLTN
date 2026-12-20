<?php

namespace App\Services\Simulation;

use App\Models\Admin;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Supplier;
use App\Models\Transaction;
use App\Models\User;
use App\Models\UserAddress;
use App\Models\UserPhone;
use App\Services\CartSessionService;
use App\Services\CheckoutService;
use App\Services\OrderAdminService;
use App\Services\Payment\SepayWebhookService;
use App\Services\StockReceiptService;
use App\Support\LegacyPassword;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class HistorySimulationService
{
    /** @var array<int, float> */
    private array $openingCost = [];

    public function __construct(
        private readonly StockReceiptService $receipts,
        private readonly CartSessionService $cart,
        private readonly CheckoutService $checkout,
        private readonly OrderAdminService $orders,
        private readonly SepayWebhookService $sepay,
        private readonly HistorySimulationVerifier $verifier,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function run(int $orderTarget = 100, int $months = 6): array
    {
        $this->applySimulationClock();
        $runNow = now()->copy();
        $openingStock = $this->openingStock();
        $this->openingCost = $this->currentCosts();

        if (HistorySimulationGuard::alreadySeeded()) {
            $verify = $this->verifier->verify($this->reconstructOpeningStock(), $runNow, $this->openingCost);

            return [
                'ok' => $verify['ok'],
                'skipped' => true,
                'message' => 'Dữ liệu giả lập đã tồn tại, không tạo trùng.',
                'counts' => $this->counts(),
                'verify' => $verify,
            ];
        }

        mt_srand(20261220);
        $adminId = $this->adminId();
        $suppliers = $this->supplierIds();
        $start = $runNow->copy()->subMonths($months)->startOfDay()->setTime(9, 0, 0);
        $endLimit = $runNow->copy()->subHours(2);

        $customers = $this->createCustomers($start, $endLimit, $runNow);
        $queue = array_merge(
            $this->buildReceiptPlan($start, $endLimit, $suppliers),
            $this->buildOrderPlan($customers, $start, $endLimit, $orderTarget)
        );

        $lastEventAt = $start->copy()->subDay();
        while ($queue !== []) {
            usort($queue, static fn (array $a, array $b): int => $a['at']->getTimestamp() <=> $b['at']->getTimestamp());
            $event = array_shift($queue);
            $at = $event['at']->copy();
            if ($at->lte($lastEventAt)) {
                $at = $lastEventAt->copy()->addMinutes(20);
                $event['at'] = $at;
            }
            if ($at->gte($endLimit) || $at->gt($runNow)) {
                continue;
            }
            $this->travel($at, $runNow);
            if ($event['type'] === 'order') {
                foreach ($this->placeAndCollectFollowUps($event, $endLimit) as $follow) {
                    $queue[] = $follow;
                }
            } else {
                $this->dispatch($event, $adminId, $endLimit, $runNow);
            }
            $lastEventAt = now()->copy();
        }

        $placed = (int) DB::table('orders')->where('note', 'like', '%' . HistorySimulationGuard::MARKER . '%')->count();
        if ($placed < $orderTarget) {
            throw new RuntimeException('Chưa đủ đơn giả lập. Đã tạo ' . $placed . '/' . $orderTarget . '.');
        }

        Carbon::setTestNow();
        $this->applySimulationClock();
        $verify = $this->verifier->verify($openingStock, $runNow, $this->openingCost);
        if (! $verify['ok']) {
            throw new RuntimeException('Kiểm thử sau giả lập thất bại: ' . implode(' ', $verify['failures']));
        }

        return [
            'ok' => true,
            'skipped' => false,
            'batch_id' => HistorySimulationGuard::BATCH_ID,
            'run_now' => $runNow->toDateTimeString(),
            'timezone' => 'Asia/Ho_Chi_Minh',
            'orders_created' => $placed,
            'counts' => $this->counts(),
            'verify' => $verify,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function verifyOnly(): array
    {
        $this->applySimulationClock();
        $runNow = now()->copy();
        $verify = $this->verifier->verify($this->reconstructOpeningStock(), $runNow);

        return [
            'ok' => $verify['ok'],
            'verify_only' => true,
            'counts' => $this->counts(),
            'verify' => $verify,
        ];
    }

    private function applySimulationClock(): void
    {
        config(['app.timezone' => 'Asia/Ho_Chi_Minh']);
        date_default_timezone_set('Asia/Ho_Chi_Minh');
        config([
            'sepay.enabled' => true,
            'sepay.webhook_secret' => 'sim-biz-isolated-secret',
            'sepay.account_number' => '',
        ]);
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function dispatch(array $event, int $adminId, Carbon $endLimit, Carbon $runNow): void
    {
        match ($event['type']) {
            'receipt' => $this->receiveForDemand((int) $event['supplier_id'], $adminId, (string) $event['note'], (int) $event['intensity']),
            'order' => throw new RuntimeException('Đơn hàng phải đi qua hàng đợi sự kiện.'),
            'pay' => $this->markBankPaid(Transaction::query()->findOrFail((int) $event['order_id'])),
            'accept' => $this->assertOk($this->orders->accept((int) $event['order_id']), 'Xác nhận đơn giả lập thất bại.'),
            'ship' => $this->assertOk($this->orders->ship((int) $event['order_id']), 'Giao đơn giả lập thất bại.'),
            'complete' => $this->assertOk($this->orders->complete((int) $event['order_id']), 'Hoàn thành đơn giả lập thất bại.'),
            'cancel' => $this->assertOk($this->orders->cancel((int) $event['order_id'], HistorySimulationGuard::MARKER . ' Khách đổi ý / hết nhu cầu'), 'Hủy đơn giả lập thất bại.'),
            default => throw new RuntimeException('Sự kiện giả lập không hỗ trợ.'),
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildReceiptPlan(Carbon $start, Carbon $endLimit, array $suppliers): array
    {
        $events = [];
        $cursor = $start->copy()->addDays(1)->setTime(9, 20, 0);
        $i = 0;
        while ($cursor->lt($endLimit->copy()->subDays(8))) {
            $events[] = [
                'type' => 'receipt',
                'at' => $cursor->copy(),
                'supplier_id' => $suppliers[$i % count($suppliers)],
                'intensity' => 3 + ($i % 4),
                'note' => HistorySimulationGuard::MARKER . ' Đợt nhập ' . ($i + 1),
            ];
            $cursor->addDays(16 + ($i % 7))->setTime(9 + ($i % 3), 10 + ($i * 7) % 40, 0);
            $i++;
        }

        return $events;
    }

    /**
     * @param  list<array{user: User, weight: int, first_order_at: Carbon}>  $customers
     * @return list<array<string, mixed>>
     */
    private function buildOrderPlan(array $customers, Carbon $start, Carbon $endLimit, int $orderTarget): array
    {
        $days = [];
        $cursor = $start->copy()->addDays(3)->startOfDay();
        $endDay = $endLimit->copy()->subDays(1)->startOfDay();
        $peakDates = [
            '2026-07-11', '2026-08-08', '2026-08-22', '2026-10-10',
            '2026-11-11', '2026-11-28', '2026-12-12', '2026-12-19',
        ];
        while ($cursor->lte($endDay)) {
            $key = $cursor->toDateString();
            $month = (int) $cursor->month;
            $dow = (int) $cursor->dayOfWeekIso;
            $orders = 0;
            if (in_array($key, $peakDates, true)) {
                $orders = in_array($key, ['2026-11-11', '2026-12-12'], true) ? 4 : 3;
            } else {
                $emptyChance = in_array($month, [11, 12], true) ? 28 : 46;
                if ($dow >= 6) {
                    $emptyChance -= 10;
                }
                if (mt_rand(1, 100) > $emptyChance) {
                    $orders = 1;
                    if ($dow >= 6 && mt_rand(1, 100) > 55) {
                        $orders = 2;
                    }
                }
            }
            if ($orders > 0) {
                $days[] = ['date' => $cursor->copy(), 'orders' => $orders, 'peak' => in_array($key, $peakDates, true)];
            }
            $cursor->addDay();
        }

        $planned = array_sum(array_column($days, 'orders'));
        $guard = 0;
        while ($planned > $orderTarget && $guard < 500) {
            $candidates = [];
            foreach ($days as $idx => $day) {
                if (empty($day['peak']) && $day['orders'] >= 1) {
                    $candidates[] = $idx;
                }
            }
            if ($candidates === []) {
                break;
            }
            $idx = $candidates[mt_rand(0, count($candidates) - 1)];
            if ($days[$idx]['orders'] > 1) {
                $days[$idx]['orders']--;
            } else {
                array_splice($days, $idx, 1);
            }
            $planned--;
            $guard++;
        }
        $guard = 0;
        while ($planned < $orderTarget && $guard < 500) {
            $idx = mt_rand(0, max(0, count($days) - 1));
            if (isset($days[$idx]) && empty($days[$idx]['peak']) && $days[$idx]['orders'] < 2) {
                $days[$idx]['orders']++;
                $planned++;
            }
            $guard++;
        }

        $events = [];
        $seq = 0;
        foreach ($days as $day) {
            for ($n = 0; $n < $day['orders'] && $seq < $orderTarget; $n++) {
                $at = $day['date']->copy()->setTime($this->orderHour($seq), 4 + (($seq * 11) % 50), 0);
                $customer = $this->pickCustomer($customers, $at, $seq);
                $events[] = [
                    'type' => 'order',
                    'at' => $at,
                    'user_id' => (int) $customer['user']->id,
                    'seq' => $seq,
                ];
                $seq++;
            }
        }

        return $events;
    }

    private function orderHour(int $seq): int
    {
        $hours = [9, 10, 11, 12, 14, 15, 16, 18, 19, 20, 21];

        return $hours[$seq % count($hours)];
    }

    /**
     * @param  list<array{user: User, weight: int, first_order_at: Carbon}>  $customers
     * @return array{user: User, weight: int, first_order_at: Carbon}
     */
    private function pickCustomer(array $customers, Carbon $at, int $seq): array
    {
        $eligible = array_values(array_filter(
            $customers,
            static fn (array $row): bool => $row['first_order_at']->lte($at)
        ));
        if ($eligible === []) {
            $eligible = $customers;
        }
        $bag = [];
        foreach ($eligible as $row) {
            for ($i = 0; $i < $row['weight']; $i++) {
                $bag[] = $row;
            }
        }

        return $bag[$seq % count($bag)];
    }

    /**
     * @param  array<string, mixed>  $event
     */
    /**
     * @param  array<string, mixed>  $event
     * @return list<array<string, mixed>>
     */
    private function placeAndCollectFollowUps(array $event, Carbon $endLimit): array
    {
        $user = User::query()->findOrFail((int) $event['user_id']);
        $session = $this->freshSession();
        $lines = $this->pickOrderLines();
        foreach ($lines as $line) {
            $added = $this->cart->add($session, $line['product_id'], $line['qty'], $line['size'], $line['color']);
            if (! $added->ok) {
                $this->receiveForDemand($this->supplierIds()[0], $this->adminId(), HistorySimulationGuard::MARKER . ' Nhập bổ sung trước đơn', 4);
                $added = $this->cart->add($session, $line['product_id'], $line['qty'], $line['size'], $line['color']);
            }
            if (! $added->ok) {
                throw new RuntimeException('Không thêm được giỏ giả lập: ' . $added->message);
            }
        }

        $seq = (int) $event['seq'];
        $bank = ($seq % 5) < 2;
        $result = $this->checkout->place($session, $user, [
            'name' => (string) $user->name,
            'email' => (string) $user->email,
            'phone' => (string) $user->phone,
            'address' => (string) $user->address,
            'message' => HistorySimulationGuard::MARKER . ' ' . HistorySimulationGuard::BATCH_ID,
            'payment' => $bank ? Transaction::FORM_TRANSFER : Transaction::FORM_COD,
        ]);
        if (! $result->ok || ! $result->transaction) {
            throw new RuntimeException('Đặt hàng giả lập thất bại: ' . $result->message);
        }

        $order = $result->transaction->fresh();
        $orderAt = now()->copy();
        $target = $this->targetStatus($seq, $orderAt, $endLimit);

        return $this->followUpEvents($order, $target, $bank, $orderAt, $endLimit);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function followUpEvents(Transaction $order, string $target, bool $bank, Carbon $orderAt, Carbon $endLimit): array
    {
        $events = [];
        $payAt = $orderAt->copy()->addMinutes(35 + ((int) $order->id % 40));
        $acceptAt = $orderAt->copy()->addHours(2 + ((int) $order->id % 5));
        $shipAt = $acceptAt->copy()->addHours(16 + ((int) $order->id % 10));
        $completeAt = $shipAt->copy()->addHours(20 + ((int) $order->id % 12));
        $cancelAt = $acceptAt->copy()->addHours(3 + ((int) $order->id % 5));

        $needsPaid = $bank && in_array($target, [
            Transaction::STATUS_CONFIRMED,
            Transaction::STATUS_PACKED,
            Transaction::STATUS_COMPLETED,
        ], true);
        if ($needsPaid && $payAt->lt($endLimit)) {
            $events[] = ['type' => 'pay', 'at' => $payAt, 'order_id' => (int) $order->id];
        }
        if ($target === Transaction::STATUS_NEW) {
            return $events;
        }
        if ($target === Transaction::STATUS_CANCELLED) {
            if (((int) $order->id % 2) === 0 && $acceptAt->lt($endLimit)) {
                $events[] = ['type' => 'accept', 'at' => $acceptAt, 'order_id' => (int) $order->id];
            }
            if ($cancelAt->lt($endLimit)) {
                $events[] = ['type' => 'cancel', 'at' => $cancelAt, 'order_id' => (int) $order->id];
            }

            return $events;
        }
        if ($acceptAt->lt($endLimit)) {
            $events[] = ['type' => 'accept', 'at' => $acceptAt, 'order_id' => (int) $order->id];
        }
        if (in_array($target, [Transaction::STATUS_PACKED, Transaction::STATUS_COMPLETED], true) && $shipAt->lt($endLimit)) {
            $events[] = ['type' => 'ship', 'at' => $shipAt, 'order_id' => (int) $order->id];
        }
        if ($target === Transaction::STATUS_COMPLETED && $completeAt->lt($endLimit)) {
            $events[] = ['type' => 'complete', 'at' => $completeAt, 'order_id' => (int) $order->id];
        }

        return $events;
    }

    private function targetStatus(int $index, Carbon $orderAt, Carbon $endLimit): string
    {
        if ($orderAt->gt($endLimit->copy()->subDays(2))) {
            return Transaction::STATUS_NEW;
        }
        if ($orderAt->gt($endLimit->copy()->subDays(6))) {
            return $index % 2 === 0 ? Transaction::STATUS_CONFIRMED : Transaction::STATUS_PACKED;
        }
        if ($index % 12 === 0) {
            return Transaction::STATUS_CANCELLED;
        }
        if ($index % 11 === 0) {
            return Transaction::STATUS_PACKED;
        }
        if ($index % 9 === 0) {
            return Transaction::STATUS_CONFIRMED;
        }

        return Transaction::STATUS_COMPLETED;
    }

    /**
     * @return list<array{product_id: int, qty: int, size: string, color: string}>
     */
    private function pickOrderLines(): array
    {
        $lineCount = 1;
        $roll = mt_rand(1, 100);
        if ($roll > 62) {
            $lineCount = 2;
        }
        if ($roll > 90) {
            $lineCount = 3;
        }

        $picked = [];
        $used = [];
        for ($i = 0; $i < $lineCount; $i++) {
            $variant = $this->pickSellableVariant($used);
            if (! $variant) {
                break;
            }
            $used[$variant->id] = true;
            $qty = 1;
            if ((int) $variant->stock >= 2 && mt_rand(1, 100) > 72) {
                $qty = 2;
            }
            if ((int) $variant->stock >= 3 && mt_rand(1, 100) > 94) {
                $qty = 3;
            }
            $picked[] = [
                'product_id' => (int) $variant->product_id,
                'qty' => min($qty, (int) $variant->stock),
                'size' => (string) $variant->size,
                'color' => (string) $variant->color,
            ];
        }
        if ($picked === []) {
            throw new RuntimeException('Không còn biến thể bán được để tạo đơn giả lập.');
        }

        return $picked;
    }

    /**
     * @param  array<int, bool>  $used
     */
    private function pickSellableVariant(array $used): ?ProductVariant
    {
        $weights = $this->productWeights();
        $bag = [];
        foreach ($this->sellableVariants() as $variant) {
            if (isset($used[$variant->id]) || (int) $variant->stock <= 0) {
                continue;
            }
            $weight = $weights[(int) $variant->product_id] ?? 1;
            for ($i = 0; $i < $weight; $i++) {
                $bag[] = $variant;
            }
        }
        if ($bag === []) {
            $this->receiveForDemand($this->supplierIds()[0], $this->adminId(), HistorySimulationGuard::MARKER . ' Nhập bổ sung vì hết hàng bán', 5);
            foreach ($this->sellableVariants() as $variant) {
                if (! isset($used[$variant->id]) && (int) $variant->stock > 0) {
                    $bag[] = $variant;
                }
            }
        }
        if ($bag === []) {
            return null;
        }

        return $bag[mt_rand(0, count($bag) - 1)]->fresh();
    }

    /** @return array<int, int> */
    private function productWeights(): array
    {
        return [
            1 => 16,
            13 => 14,
            11 => 12,
            12 => 11,
            8 => 9,
            3 => 7,
            4 => 4,
            9 => 2,
            10 => 2,
        ];
    }

    private function receiveForDemand(int $supplierId, int $adminId, string $note, int $intensity): void
    {
        $lines = [];
        $weights = $this->productWeights();
        foreach ($this->receivableVariants() as $variant) {
            $fresh = ProductVariant::query()->find($variant->id);
            if (! $fresh) {
                continue;
            }
            $weight = $weights[(int) $fresh->product_id] ?? 0;
            if ($weight <= 0) {
                continue;
            }
            $need = (int) $fresh->stock < (4 + $weight / 3) || mt_rand(1, 100) <= (8 + $weight);
            if (! $need && (int) $fresh->stock >= 3) {
                continue;
            }
            $qty = max(2, min(6, 1 + ($intensity % 3) + ($weight % 3) + mt_rand(0, 1)));
            $lines[] = [
                'variant_id' => (int) $fresh->id,
                'qty' => $qty,
                'unit_cost_basis' => round((float) $fresh->cost_price, 2),
            ];
        }
        if ($lines === []) {
            return;
        }
        if (count($lines) > 10) {
            $lines = array_slice($lines, 0, 6 + ($intensity % 4));
        }
        $this->confirmReceipt($supplierId, $adminId, $lines, $note);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function confirmReceipt(int $supplierId, int $adminId, array $lines, string $note): void
    {
        $preview = $this->receipts->previewMarginWarnings($lines);
        if (empty($preview['ok'])) {
            throw new RuntimeException((string) ($preview['message'] ?? 'Không xem trước được cảnh báo giá nhập.'));
        }
        $confirmed = [];
        $bases = [];
        foreach ($preview['warnings'] as $warning) {
            $variantId = (int) $warning['variant_id'];
            $confirmed[] = $variantId;
            $bases[$variantId] = (float) $warning['sale_price'];
        }
        $result = $this->receipts->createConfirmed($supplierId, $note, $lines, $adminId, $confirmed, $bases);
        if (empty($result['ok'])) {
            throw new RuntimeException((string) ($result['message'] ?? 'Nhập kho giả lập thất bại.'));
        }
    }

    /**
     * @return list<User>
     */
    private function createCustomers(Carbon $start, Carbon $endLimit, Carbon $runNow): array
    {
        $names = [
            'Nguyen Minh Anh', 'Tran Hoang Nam', 'Le Thu Ha', 'Pham Quoc Bao', 'Hoang Mai Linh',
            'Vo Duc Huy', 'Dang Thanh Tam', 'Bui Ngoc Han', 'Doan Gia Bao', 'Ly Khanh Vy',
            'Mai Tuan Kiet', 'Trinh Bao Chau', 'Phan Hai Yen', 'Ta Minh Quan', 'Chu Lan Anh',
            'Hua Duc Thinh', 'Kieu Phuong Nghi', 'Ong Hoai Nam', 'La Thanh Truc', 'Tong My Duyen',
            'Vu Nhat Minh', 'Dinh Thu Trang', 'Cao Tien Dat', 'Ha Bao Ngoc', 'Lam Quynh Nhu',
            'Truong Hai Dang', 'Ngoc Bao Tran', 'Dam Minh Chau',
        ];
        $customers = [];
        foreach ($names as $i => $name) {
            $n = $i + 1;
            $joinAt = $start->copy()->subDays(20 - ($i % 12))->addDays((int) floor($i / 3) * 6)->setTime(8 + ($i % 5), 10 + $i, 0);
            if ($joinAt->gte($endLimit->copy()->subDays(10))) {
                $joinAt = $endLimit->copy()->subDays(12 + ($i % 5))->setTime(9, 15, 0);
            }
            $this->travel($joinAt, $runNow);
            $email = HistorySimulationGuard::EMAIL_PREFIX . str_pad((string) $n, 2, '0', STR_PAD_LEFT) . '@' . HistorySimulationGuard::EMAIL_DOMAIN;
            $user = User::query()->create([
                'name' => $name,
                'email' => $email,
                'password_hash' => LegacyPassword::hash('SimBiz2026a'),
                'loyalty_points' => 0,
                'loyalty_lifetime_spend' => 0,
                'loyalty_completed_orders' => 0,
                'loyalty_tier' => User::TIER_MEMBER,
                'status' => User::STATUS_ACTIVE,
            ]);
            UserAddress::query()->create([
                'user_id' => (int) $user->id,
                'address_note' => HistorySimulationGuard::BATCH_ID . ' ' . $n,
                'province_id' => '79',
                'district_id' => '769',
                'ward_id' => '26848',
                'address_line' => 'So ' . (10 + $n) . ' duong mo phong, Phuong Phuoc Long B, Thanh pho Thu Duc, Thanh pho Ho Chi Minh',
                'is_default' => 1,
            ]);
            UserPhone::query()->create([
                'user_id' => (int) $user->id,
                'phone_label' => '',
                'phone_number' => '0902' . str_pad((string) (100000 + $n), 6, '0', STR_PAD_LEFT),
                'is_default' => 1,
            ]);
            $weight = 1;
            if ($n <= 8) {
                $weight = 5;
            } elseif ($n <= 16) {
                $weight = 2;
            }
            $customers[] = [
                'user' => $user->fresh(),
                'weight' => $weight,
                'first_order_at' => $joinAt->copy()->addDays(1),
            ];
        }

        return $customers;
    }

    /** @return list<ProductVariant> */
    private function sellableVariants(): array
    {
        $out = [];
        foreach (Product::query()->orderBy('id')->get() as $product) {
            if (! $product->isSellable() || $this->isTestProduct($product)) {
                continue;
            }
            foreach (ProductVariant::query()->where('product_id', $product->id)->where('status', ProductVariant::STATUS_ACTIVE)->orderBy('id')->get() as $variant) {
                $out[] = $variant;
            }
        }

        return $out;
    }

    /** @return list<ProductVariant> */
    private function receivableVariants(): array
    {
        return array_values(array_filter(
            $this->sellableVariants(),
            static fn (ProductVariant $variant): bool => (float) $variant->cost_price > 0
        ));
    }

    private function isTestProduct(Product $product): bool
    {
        $name = mb_strtolower((string) $product->name);

        return str_contains($name, 'test') || in_array((string) $product->code, ['SP00592', 'SP00593'], true);
    }

    private function markBankPaid(Transaction $order): void
    {
        $payment = Payment::query()->where('order_id', $order->id)->first();
        if (! $payment || $payment->method !== Payment::METHOD_BANK) {
            throw new RuntimeException('Không tìm thấy thanh toán chuyển khoản cho đơn #' . $order->id);
        }
        if ((string) $payment->status === Payment::STATUS_PAID) {
            return;
        }
        $payload = [
            'id' => (string) (900000000000 + (int) $order->id),
            'transferAmount' => (int) round((float) $order->total),
            'transferType' => 'in',
            'content' => 'WEB' . (int) $order->id,
            'transactionDate' => now()->format('Y-m-d H:i:s'),
        ];
        $request = Request::create(
            '/payment/webhook/sepay',
            'POST',
            [],
            [],
            [],
            [
                'HTTP_AUTHORIZATION' => 'Apikey sim-biz-isolated-secret',
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            json_encode($payload, JSON_UNESCAPED_UNICODE)
        );
        $result = $this->sepay->handle($request);
        if (($result['body']['result'] ?? '') !== 'paid') {
            throw new RuntimeException('Webhook SePay giả lập không đánh dấu paid cho đơn #' . $order->id . ' (' . json_encode($result) . ').');
        }
    }

    private function freshSession(): Store
    {
        $session = new Store('simbiz', new ArraySessionHandler(120));
        $session->start();

        return $session;
    }

    private function travel(Carbon $when, Carbon $runNow): void
    {
        if ($when->gt($runNow)) {
            throw new RuntimeException('Từ chối tạo sự kiện tương lai: ' . $when->toDateTimeString());
        }
        Carbon::setTestNow($when->copy());
    }

    /** @param  array{ok?: bool, message?: string}  $result */
    private function assertOk(array $result, string $fallback): void
    {
        if (empty($result['ok'])) {
            throw new RuntimeException((string) ($result['message'] ?? $fallback));
        }
    }

    private function adminId(): int
    {
        $id = (int) Admin::query()->where('level', Admin::ROLE_ADMIN)->orderBy('id')->value('id');
        if ($id <= 0) {
            throw new RuntimeException('Không tìm thấy admin để lập phiếu nhập.');
        }

        return $id;
    }

    /** @return list<int> */
    private function supplierIds(): array
    {
        $ids = Supplier::query()->where('status', 'active')->orderBy('id')->pluck('id')->map(static fn ($id) => (int) $id)->all();
        if ($ids === []) {
            throw new RuntimeException('Không tìm thấy nhà cung cấp đang hoạt động.');
        }

        return $ids;
    }

    /** @return array<int, int> */
    private function openingStock(): array
    {
        $out = [];
        foreach (DB::table('product_variants')->get(['id', 'stock']) as $row) {
            $out[(int) $row->id] = (int) $row->stock;
        }

        return $out;
    }

    /** @return array<int, int> */
    private function reconstructOpeningStock(): array
    {
        $opening = [];
        foreach (DB::table('product_variants')->get(['id', 'stock']) as $row) {
            $delta = (int) DB::table('stock_movements')->where('variant_id', $row->id)->sum('qty_change');
            $opening[(int) $row->id] = (int) $row->stock - $delta;
        }

        return $opening;
    }

    /** @return array<int, float> */
    private function currentCosts(): array
    {
        $out = [];
        foreach (DB::table('product_variants')->get(['id', 'cost_price']) as $row) {
            $out[(int) $row->id] = round((float) $row->cost_price, 2);
        }

        return $out;
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        $tables = [
            'users', 'user_addresses', 'user_phones', 'orders', 'order_items', 'payments',
            'stock_receipts', 'stock_receipt_items', 'stock_movements', 'inventory_cost_layers',
            'order_item_cost_allocations', 'point_logs', 'product_variants',
        ];
        $out = [];
        foreach ($tables as $table) {
            $out[$table] = (int) DB::table($table)->count();
        }
        $out['stock_total'] = (int) DB::table('product_variants')->sum('stock');
        $out['sim_orders'] = (int) DB::table('orders')->where('note', 'like', '%' . HistorySimulationGuard::MARKER . '%')->count();
        $out['sim_receipts'] = (int) DB::table('stock_receipts')->where('note', 'like', '%' . HistorySimulationGuard::MARKER . '%')->count();
        $out['sim_customers'] = (int) DB::table('users')->where('email', 'like', HistorySimulationGuard::EMAIL_PREFIX . '%@' . HistorySimulationGuard::EMAIL_DOMAIN)->count();

        return $out;
    }
}
