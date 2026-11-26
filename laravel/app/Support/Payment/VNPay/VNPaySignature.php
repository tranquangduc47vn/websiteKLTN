<?php

namespace App\Support\Payment\VNPay;

/**
 * Chữ ký VNPay API 2.1.0 — HMAC-SHA512 trên chuỗi tham số đã sắp xếp + urlencode.
 *
 * @see https://sandbox.vnpayment.vn/apis/docs/chuyen-doi-thuat-toan/changeTypeHash.html
 * @see https://sandbox.vnpayment.vn/apis/docs/thanh-toan-pay/pay.html
 */
final class VNPaySignature
{
    /** @var list<string> */
    private const EXCLUDE_FROM_HASH = [
        'vnp_SecureHash',
        'vnp_SecureHashType',
    ];

  /**
   * @param  array<string, scalar|null>  $params
   */
    public static function sign(array $params, string $hashSecret): string
    {
        $data = self::sortedSignPayload($params);

        return hash_hmac('sha512', $data, $hashSecret);
    }

    /**
     * @param  array<string, scalar|null>  $params
     */
    public static function verify(array $params, string $hashSecret): bool
    {
        $received = (string) ($params['vnp_SecureHash'] ?? '');
        if ($received === '') {
            return false;
        }

        $expected = self::sign($params, $hashSecret);

        return hash_equals($expected, $received);
    }

    /**
     * @param  array<string, scalar|null>  $params  Không chứa vnp_SecureHash khi build URL query.
     * @return array{query: string, secure_hash: string}
     */
    public static function buildSignedQuery(array $params, string $hashSecret): array
    {
        $filtered = [];
        foreach ($params as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            if (in_array($key, self::EXCLUDE_FROM_HASH, true)) {
                continue;
            }
            $filtered[$key] = $value;
        }

        ksort($filtered);

        $parts = [];
        foreach ($filtered as $key => $value) {
            $parts[] = urlencode((string) $key) . '=' . urlencode((string) $value);
        }

        $secureHash = hash_hmac('sha512', self::sortedSignPayload($filtered), $hashSecret);
        $parts[] = 'vnp_SecureHash=' . $secureHash;

        return [
            'query' => implode('&', $parts),
            'secure_hash' => $secureHash,
        ];
    }

    /**
     * @param  array<string, scalar|null>  $params
     */
    public static function sortedSignPayload(array $params): string
    {
        $filtered = [];
        foreach ($params as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            if (in_array($key, self::EXCLUDE_FROM_HASH, true)) {
                continue;
            }
            $filtered[$key] = $value;
        }

        ksort($filtered);

        $hashData = '';
        $i = 0;
        foreach ($filtered as $key => $value) {
            if ($i === 1) {
                $hashData .= '&' . urlencode((string) $key) . '=' . urlencode((string) $value);
            } else {
                $hashData .= urlencode((string) $key) . '=' . urlencode((string) $value);
                $i = 1;
            }
        }

        return $hashData;
    }
}