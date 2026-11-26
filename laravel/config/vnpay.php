<?php

/*
| VNPay — chỉ đọc từ môi trường. Không đặt TMN / Hash Secret thật trong file này.
|
| Thuật toán chữ ký: API 2.1.0, HMAC-SHA512 (sandbox.vnpayment.vn — thanh toán pay / changeTypeHash).
*/

$environment = strtolower((string) env('VNPAY_ENV', 'sandbox'));
$isSandbox = $environment !== 'production';

$defaults = $isSandbox
    ? [
        'payment_url' => 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html',
        'api_url' => 'https://sandbox.vnpayment.vn/merchant_webapi/api/transaction',
    ]
    : [
        'payment_url' => 'https://vnpayment.vn/paymentv2/vpcpay.html',
        'api_url' => 'https://vnpayment.vn/merchant_webapi/api/transaction',
    ];

return [
    'environment' => $isSandbox ? 'sandbox' : 'production',

    'tmn_code' => (string) env('VNPAY_TMN_CODE', ''),
    'hash_secret' => (string) env('VNPAY_HASH_SECRET', ''),

    'version' => (string) env('VNPAY_VERSION', '2.1.0'),
    'command' => 'pay',
    'curr_code' => 'VND',
    'locale' => (string) env('VNPAY_LOCALE', 'vn'),
    'order_type' => (string) env('VNPAY_ORDER_TYPE', 'other'),

    'payment_url' => (string) env('VNPAY_PAYMENT_URL', $defaults['payment_url']),
    'api_url' => (string) env('VNPAY_API_URL', $defaults['api_url']),
    'return_url' => (string) env('VNPAY_RETURN_URL', ''),
    'ipn_url' => (string) env('VNPAY_IPN_URL', ''),

    /** Thời gian hết hạn link thanh toán (phút, GMT+7). */
    'payment_expire_minutes' => (int) env('VNPAY_PAYMENT_EXPIRE_MINUTES', 15),

    'timezone' => 'Asia/Ho_Chi_Minh',
];