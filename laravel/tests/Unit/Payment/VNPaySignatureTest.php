<?php

namespace Tests\Unit\Payment;

use App\Support\Payment\VNPay\VNPaySignature;
use PHPUnit\Framework\TestCase;

class VNPaySignatureTest extends TestCase
{
    private const TEST_SECRET = 'UNIT_TEST_VNPAY_HASH_SECRET_ONLY';

    public function test_sign_is_stable_and_sorted(): void
    {
        $params = [
            'vnp_TxnRef' => 'VN42',
            'vnp_Amount' => '1000000',
            'vnp_Command' => 'pay',
            'vnp_Version' => '2.1.0',
        ];

        $hash1 = VNPaySignature::sign($params, self::TEST_SECRET);
        $hash2 = VNPaySignature::sign(array_reverse($params), self::TEST_SECRET);

        $this->assertSame($hash1, $hash2);
        $this->assertSame(128, strlen($hash1));
    }

    public function test_verify_accepts_valid_signature(): void
    {
        $params = [
            'vnp_Version' => '2.1.0',
            'vnp_Command' => 'pay',
            'vnp_TmnCode' => 'TESTTMN1',
            'vnp_Amount' => '2500000',
            'vnp_TxnRef' => 'VN99',
            'vnp_ResponseCode' => '00',
        ];

        $params['vnp_SecureHash'] = VNPaySignature::sign($params, self::TEST_SECRET);

        $this->assertTrue(VNPaySignature::verify($params, self::TEST_SECRET));
    }

    public function test_verify_rejects_tampered_amount(): void
    {
        $params = [
            'vnp_Version' => '2.1.0',
            'vnp_Amount' => '1000000',
            'vnp_TxnRef' => 'VN1',
        ];
        $params['vnp_SecureHash'] = VNPaySignature::sign($params, self::TEST_SECRET);
        $params['vnp_Amount'] = '9999999';

        $this->assertFalse(VNPaySignature::verify($params, self::TEST_SECRET));
    }

    public function test_url_encoding_in_hash_payload(): void
    {
        $params = [
            'vnp_OrderInfo' => 'Thanh toan don hang :5',
            'vnp_ReturnUrl' => 'https://example.test/return',
            'vnp_Version' => '2.1.0',
        ];

        $payload = VNPaySignature::sortedSignPayload($params);

        $this->assertStringContainsString(urlencode('vnp_OrderInfo') . '=' . urlencode('Thanh toan don hang :5'), $payload);
        $this->assertStringContainsString(urlencode('https://example.test/return'), $payload);
    }

    public function test_build_signed_query_excludes_secure_hash_type_from_hash(): void
    {
        $params = [
            'vnp_Version' => '2.1.0',
            'vnp_Command' => 'pay',
            'vnp_SecureHashType' => 'SHA256',
            'vnp_Amount' => '1000000',
        ];

        $signed = VNPaySignature::buildSignedQuery($params, self::TEST_SECRET);
        $this->assertStringContainsString('vnp_SecureHash=', $signed['query']);
        $this->assertStringNotContainsString('vnp_SecureHashType', $signed['query']);
    }

    public function test_hash_secret_not_in_query(): void
    {
        $signed = VNPaySignature::buildSignedQuery([
            'vnp_Version' => '2.1.0',
            'vnp_Amount' => '1000000',
        ], self::TEST_SECRET);

        $this->assertStringNotContainsString(self::TEST_SECRET, $signed['query']);
    }

    public function test_verify_rejects_missing_secure_hash(): void
    {
        $this->assertFalse(VNPaySignature::verify([
            'vnp_Version' => '2.1.0',
            'vnp_Amount' => '1000000',
        ], self::TEST_SECRET));
    }

    public function test_empty_values_excluded_from_signature(): void
    {
        $full = ['vnp_Version' => '2.1.0', 'vnp_Amount' => '1000000', 'vnp_BankCode' => ''];
        $minimal = ['vnp_Version' => '2.1.0', 'vnp_Amount' => '1000000'];

        $this->assertSame(
            VNPaySignature::sign($full, self::TEST_SECRET),
            VNPaySignature::sign($minimal, self::TEST_SECRET)
        );
    }

    public function test_verify_uses_hash_equals_wrong_secret(): void
    {
        $params = [
            'vnp_Version' => '2.1.0',
            'vnp_Amount' => '1000000',
        ];
        $params['vnp_SecureHash'] = VNPaySignature::sign($params, self::TEST_SECRET);

        $this->assertFalse(VNPaySignature::verify($params, 'OTHER_SECRET'));
    }

    public function test_build_signed_query_matches_sign_payload(): void
    {
        $params = [
            'vnp_Command' => 'pay',
            'vnp_Version' => '2.1.0',
            'vnp_Amount' => '2500000',
        ];
        $signed = VNPaySignature::buildSignedQuery($params, self::TEST_SECRET);

        $this->assertSame(VNPaySignature::sign($params, self::TEST_SECRET), $signed['secure_hash']);
    }
}