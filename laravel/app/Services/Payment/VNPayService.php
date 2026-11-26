<?php

namespace App\Services\Payment;

use App\Support\Payment\BankTransfer;
use App\Support\Payment\VNPay\VNPayReference;
use App\Support\Payment\VNPay\VNPaySignature;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use InvalidArgumentException;
use RuntimeException;

/**
 * Tạo URL thanh toán VNPay và xác minh chữ ký IPN/Return (không ghi paid, không tin Return để xác nhận tiền).
 */
class VNPayService
{
    /** @var list<string> */
    private const REQUIRED_CREATE_FIELDS = [
        'txn_ref',
        'amount_vnd',
        'order_info',
        'client_ip',
    ];

    public function isConfigured(): bool
    {
        return $this->tmnCode() !== '' && $this->hashSecret() !== '';
    }

    /**
     * @param  array{
     *   txn_ref: string,
     *   amount_vnd: int|float|string,
     *   order_info: string,
     *   client_ip: string,
     *   bank_code?: string|null,
     *   locale?: string|null,
     *   return_url?: string|null,
     * }  $input
     */
    public function createPaymentUrl(array $input): string
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('VNPay chưa cấu hình: thiếu VNPAY_TMN_CODE hoặc VNPAY_HASH_SECRET.');
        }

        $this->assertPaymentUrlMatchesEnvironment();
        $this->assertCreateInput($input);

        $amountVnd = BankTransfer::amountVnd($input['amount_vnd']);
        if ($amountVnd <= 0) {
            throw new InvalidArgumentException('Số tiền thanh toán phải lớn hơn 0.');
        }

        $returnUrl = trim((string) ($input['return_url'] ?? config('vnpay.return_url', '')));
        if ($returnUrl === '') {
            throw new InvalidArgumentException('Thiếu VNPAY_RETURN_URL hoặc return_url trong request.');
        }

        $now = Carbon::now(config('vnpay.timezone', 'Asia/Ho_Chi_Minh'));
        $expireMinutes = max(1, (int) config('vnpay.payment_expire_minutes', 15));

        $params = [
            'vnp_Version' => (string) config('vnpay.version', '2.1.0'),
            'vnp_Command' => (string) config('vnpay.command', 'pay'),
            'vnp_TmnCode' => $this->tmnCode(),
            'vnp_Amount' => (string) ($amountVnd * 100),
            'vnp_CurrCode' => (string) config('vnpay.curr_code', 'VND'),
            'vnp_TxnRef' => (string) $input['txn_ref'],
            'vnp_OrderInfo' => (string) $input['order_info'],
            'vnp_OrderType' => (string) config('vnpay.order_type', 'other'),
            'vnp_Locale' => (string) ($input['locale'] ?? config('vnpay.locale', 'vn')),
            'vnp_ReturnUrl' => $returnUrl,
            'vnp_IpAddr' => (string) $input['client_ip'],
            'vnp_CreateDate' => $now->format('YmdHis'),
            'vnp_ExpireDate' => $now->copy()->addMinutes($expireMinutes)->format('YmdHis'),
        ];

        $bankCode = trim((string) ($input['bank_code'] ?? ''));
        if ($bankCode !== '') {
            $params['vnp_BankCode'] = $bankCode;
        }

        $baseUrl = rtrim((string) config('vnpay.payment_url', ''), '?&');
        $signed = VNPaySignature::buildSignedQuery($params, $this->hashSecret());

        return $baseUrl . '?' . $signed['query'];
    }

    /**
     * @param  array<string, mixed>  $vnpParams  Tham số vnp_* từ IPN hoặc Return (GET).
     */
    public function verifyResponseSignature(array $vnpParams): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        $filtered = $this->onlyVnpParams($vnpParams);
        if ($filtered === [] || ! isset($filtered['vnp_SecureHash'])) {
            return false;
        }

        return VNPaySignature::verify($filtered, $this->hashSecret());
    }

    /**
     * So khớp số tiền đơn (VND) với vnp_Amount (đã nhân 100).
     */
    public function amountMatchesOrderTotal(int $expectedAmountVnd, mixed $vnpAmount): bool
    {
        if (! is_numeric($vnpAmount)) {
            return false;
        }

        $vnpMinor = (int) round((float) $vnpAmount);
        $expectedMinor = (int) $expectedAmountVnd * 100;

        return $vnpMinor === $expectedMinor;
    }

    public static function referenceForOrder(int $orderId): string
    {
        return VNPayReference::forOrder($orderId);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function assertCreateInput(array $input): void
    {
        foreach (self::REQUIRED_CREATE_FIELDS as $field) {
            if (! Arr::has($input, $field)) {
                throw new InvalidArgumentException('Thiếu tham số bắt buộc: ' . $field);
            }
        }

        $txnRef = trim((string) $input['txn_ref']);
        if ($txnRef === '') {
            throw new InvalidArgumentException('txn_ref không được rỗng.');
        }
        if (strlen($txnRef) > 100) {
            throw new InvalidArgumentException('txn_ref vượt quá 100 ký tự.');
        }

        $orderInfo = trim((string) $input['order_info']);
        if ($orderInfo === '') {
            throw new InvalidArgumentException('order_info không được rỗng.');
        }
        if (strlen($orderInfo) > 255) {
            throw new InvalidArgumentException('order_info vượt quá 255 ký tự.');
        }

        $ip = trim((string) $input['client_ip']);
        if ($ip === '') {
            throw new InvalidArgumentException('client_ip không được rỗng.');
        }
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function onlyVnpParams(array $params): array
    {
        $out = [];
        foreach ($params as $key => $value) {
            if (! is_string($key) || ! str_starts_with($key, 'vnp_')) {
                continue;
            }
            if (is_scalar($value) || $value === null) {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    private function assertPaymentUrlMatchesEnvironment(): void
    {
        $env = strtolower((string) config('vnpay.environment', 'sandbox'));
        $url = (string) config('vnpay.payment_url', '');
        if ($url === '') {
            return;
        }

        $isSandboxHost = str_contains($url, 'sandbox.vnpayment.vn');
        if ($env === 'sandbox' && ! $isSandboxHost) {
            throw new RuntimeException(
                'VNPAY_PAYMENT_URL không trỏ sandbox.vnpayment.vn trong khi VNPAY_ENV=sandbox.'
            );
        }
        if ($env === 'production' && $isSandboxHost) {
            throw new RuntimeException(
                'VNPAY_PAYMENT_URL đang trỏ sandbox trong khi VNPAY_ENV=production.'
            );
        }
    }

    private function tmnCode(): string
    {
        return trim((string) config('vnpay.tmn_code', ''));
    }

    private function hashSecret(): string
    {
        return (string) config('vnpay.hash_secret', '');
    }
}