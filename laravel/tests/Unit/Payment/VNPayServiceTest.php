<?php

namespace Tests\Unit\Payment;

use App\Services\Payment\VNPayService;
use App\Support\Payment\VNPay\VNPaySignature;
use Illuminate\Support\Facades\Config;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class VNPayServiceTest extends TestCase
{
    private const TEST_SECRET = 'UNIT_TEST_VNPAY_HASH_SECRET_ONLY';

    private const TEST_TMN = 'TESTTMN1';

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('vnpay.tmn_code', self::TEST_TMN);
        Config::set('vnpay.hash_secret', self::TEST_SECRET);
        Config::set('vnpay.payment_url', 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html');
        Config::set('vnpay.return_url', 'https://example.test/thanh-toan/vnpay/return');
        Config::set('vnpay.version', '2.1.0');
        Config::set('vnpay.timezone', 'Asia/Ho_Chi_Minh');
        Config::set('vnpay.payment_expire_minutes', 15);
        Config::set('vnpay.environment', 'sandbox');
    }

    public function test_is_not_configured_without_credentials(): void
    {
        Config::set('vnpay.tmn_code', '');
        Config::set('vnpay.hash_secret', '');

        $service = new VNPayService;
        $this->assertFalse($service->isConfigured());
    }

    public function test_create_payment_url_with_test_credentials(): void
    {
        $service = new VNPayService;

        $url = $service->createPaymentUrl([
            'txn_ref' => 'VN100',
            'amount_vnd' => 18060,
            'order_info' => 'Thanh toan don hang :100',
            'client_ip' => '127.0.0.1',
        ]);

        $this->assertStringStartsWith('https://sandbox.vnpayment.vn/paymentv2/vpcpay.html?', $url);
        $this->assertStringContainsString('vnp_TmnCode=' . urlencode(self::TEST_TMN), $url);
        $this->assertStringContainsString('vnp_Amount=1806000', $url);
        $this->assertStringContainsString('vnp_TxnRef=VN100', $url);
        $this->assertStringContainsString('vnp_SecureHash=', $url);
        $this->assertStringNotContainsString(self::TEST_SECRET, $url);
    }

    public function test_create_payment_url_throws_when_not_configured(): void
    {
        Config::set('vnpay.hash_secret', '');
        $service = new VNPayService;

        $this->expectException(RuntimeException::class);
        $service->createPaymentUrl([
            'txn_ref' => 'VN1',
            'amount_vnd' => 10000,
            'order_info' => 'test',
            'client_ip' => '127.0.0.1',
        ]);
    }

    public function test_create_payment_url_missing_required_field(): void
    {
        $service = new VNPayService;

        $this->expectException(InvalidArgumentException::class);
        $service->createPaymentUrl([
            'amount_vnd' => 10000,
            'order_info' => 'test',
            'client_ip' => '127.0.0.1',
        ]);
    }

    public function test_create_payment_url_rejects_non_positive_amount(): void
    {
        $service = new VNPayService;

        $this->expectException(InvalidArgumentException::class);
        $service->createPaymentUrl([
            'txn_ref' => 'VN1',
            'amount_vnd' => 0,
            'order_info' => 'test',
            'client_ip' => '127.0.0.1',
        ]);
    }

    public function test_verify_response_signature_round_trip(): void
    {
        $service = new VNPayService;
        $params = [
            'vnp_Version' => '2.1.0',
            'vnp_TxnRef' => 'VN100',
            'vnp_Amount' => '1806000',
            'vnp_ResponseCode' => '00',
        ];
        $params['vnp_SecureHash'] = VNPaySignature::sign($params, self::TEST_SECRET);

        $this->assertTrue($service->verifyResponseSignature($params));
    }

    public function test_verify_response_signature_rejects_invalid(): void
    {
        $service = new VNPayService;

        $this->assertFalse($service->verifyResponseSignature([
            'vnp_TxnRef' => 'VN1',
            'vnp_SecureHash' => 'deadbeef',
        ]));
    }

    public function test_amount_matches_order_total(): void
    {
        $service = new VNPayService;

        $this->assertTrue($service->amountMatchesOrderTotal(18060, '1806000'));
        $this->assertFalse($service->amountMatchesOrderTotal(18061, '1806000'));
        $this->assertFalse($service->amountMatchesOrderTotal(18060, 'not-a-number'));
    }

    public function test_amount_matches_uses_integer_minor_units(): void
    {
        $service = new VNPayService;

        $this->assertTrue($service->amountMatchesOrderTotal(585000, 58500000));
        $this->assertTrue($service->amountMatchesOrderTotal(585000, '58500000'));
    }

    public function test_create_payment_url_rounds_decimal_total_vnd(): void
    {
        $service = new VNPayService;

        $url = $service->createPaymentUrl([
            'txn_ref' => 'VN101',
            'amount_vnd' => '585000.40',
            'order_info' => 'Don hang',
            'client_ip' => '127.0.0.1',
        ]);

        $this->assertStringContainsString('vnp_Amount=58500000', $url);
    }

    public function test_create_payment_url_rejects_sandbox_env_with_production_host(): void
    {
        Config::set('vnpay.environment', 'sandbox');
        Config::set('vnpay.payment_url', 'https://vnpayment.vn/paymentv2/vpcpay.html');

        $service = new VNPayService;

        $this->expectException(RuntimeException::class);
        $service->createPaymentUrl([
            'txn_ref' => 'VN1',
            'amount_vnd' => 10000,
            'order_info' => 'test',
            'client_ip' => '127.0.0.1',
        ]);
    }

    public function test_verify_response_signature_ignores_non_vnp_keys(): void
    {
        $service = new VNPayService;
        $params = [
            'vnp_Version' => '2.1.0',
            'vnp_TxnRef' => 'VN100',
            'vnp_Amount' => '1806000',
        ];
        $params['vnp_SecureHash'] = VNPaySignature::sign($params, self::TEST_SECRET);
        $params['utm_source'] = 'evil';

        $this->assertTrue($service->verifyResponseSignature($params));
    }

    public function test_verify_response_signature_false_when_not_configured(): void
    {
        Config::set('vnpay.hash_secret', '');
        $service = new VNPayService;

        $this->assertFalse($service->verifyResponseSignature([
            'vnp_TxnRef' => 'VN1',
            'vnp_SecureHash' => 'abc',
        ]));
    }

    public function test_create_payment_url_requires_return_url(): void
    {
        Config::set('vnpay.return_url', '');
        $service = new VNPayService;

        $this->expectException(InvalidArgumentException::class);
        $service->createPaymentUrl([
            'txn_ref' => 'VN1',
            'amount_vnd' => 10000,
            'order_info' => 'test',
            'client_ip' => '127.0.0.1',
        ]);
    }

    public function test_reference_for_order(): void
    {
        $this->assertSame('VN889', VNPayService::referenceForOrder(889));
    }
}