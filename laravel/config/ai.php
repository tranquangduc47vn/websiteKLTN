<?php

return [
    /*
    | Provider được phép trong AI Model Manager (UI). OpenAI vẫn tồn tại trong code/tests.
    | Mặc định chỉ Gemini — đổi qua AI_MANAGER_PROVIDERS=gemini,openai nếu cần.
    */
    'manager_providers' => array_values(array_filter(array_map(
        static fn (string $p) => strtolower(trim($p)),
        explode(',', (string) env('AI_MANAGER_PROVIDERS', 'gemini'))
    ))),

    'provider' => env('AI_PROVIDER', 'gemini'),
    'gemini_api_key' => env('GEMINI_API_KEY', ''),
    'gemini_model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),

    /** null = dùng bảng alias mặc định trong GeminiModelResolver. */
    'gemini_model_aliases' => null,

    /** Thử lần lượt khi model đã chọn không gọi được (tối đa 5 lần / chuỗi resolver). */
    'gemini_model_fallbacks' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env(
            'GEMINI_MODEL_FALLBACKS',
            'gemini-3.5-flash-lite,gemini-2.5-flash'
        ))
    ))),
    'gemini_endpoint' => env('GEMINI_ENDPOINT', 'https://generativelanguage.googleapis.com/v1beta/models'),
    'gemini_discovery_endpoint' => env('GEMINI_DISCOVERY_ENDPOINT', 'https://generativelanguage.googleapis.com/v1beta/models'),
    'discovery_timeout' => (int) env('AI_DISCOVERY_TIMEOUT', 25),
    'timeout' => (int) env('GEMINI_TIMEOUT', 10),
    'max_tokens' => (int) env('GEMINI_MAX_TOKENS', 1024),
    'temperature' => (float) env('GEMINI_TEMPERATURE', 0.4),
    'rate_limit_max' => 8,
    'rate_limit_window' => 30,
    'history_size' => 6,
    'faq_threshold' => 0.45,
    'message_max' => 500,
    'poll_interval_ms' => 1500,
    'idle_warn_seconds' => (int) env('AI_CHAT_IDLE_WARN_SECONDS', 240),
    'idle_grace_seconds' => (int) env('AI_CHAT_IDLE_GRACE_SECONDS', 60),
    'quick_replies' => [
        'Tìm sản phẩm',
        'Tư vấn size',
        'Tra cứu đơn hàng',
        'Khuyến mãi',
        'Gặp nhân viên',
    ],
    'welcome_intro' => "Mình có thể hỗ trợ:\n• Tìm sản phẩm\n• Tư vấn size\n• Gợi ý theo ngân sách\n• Kiểm tra đơn hàng\n• Chính sách đổi trả\n• Voucher\n\nNếu cần mình sẽ kết nối bạn với nhân viên.",

    /*
    | Ước tính chi phí (USD / 1M token). Để trống hoặc thiếu key → Dashboard hiển thị "Chưa có dữ liệu giá".
    */
    'usage_pricing' => [
        // 'gemini-3.1-flash-lite' => [
        //     'input_per_million_usd' => 0.0,
        //     'output_per_million_usd' => 0.0,
        //     'cached_per_million_usd' => 0.0,
        // ],
    ],

    'usage_log_retention_days' => (int) env('AI_USAGE_LOG_RETENTION_DAYS', 0),

    /** TTL cache filter model trên dashboard (giây) — không ảnh hưởng số liệu aggregate. */
    'usage_distinct_models_cache_seconds' => (int) env('AI_USAGE_DISTINCT_MODELS_CACHE_SECONDS', 600),

    /** Kích thước batch cho ai:usage-prune */
    'usage_prune_batch_size' => (int) env('AI_USAGE_PRUNE_BATCH', 500),

    'product_description' => [
        'rate_limit_max' => 5,
        'rate_limit_window' => 60,
        'max_images' => (int) env('GEMINI_PRODUCT_DESC_MAX_IMAGES', 2),
        'max_image_bytes' => 5 * 1024 * 1024,
        'max_image_edge' => 1280,
        'optimize_target_bytes' => 450_000,
        'max_decode_pixels' => 12_000_000,
        'max_total_inline_bytes' => 900_000,
        'safe_max_edge_without_resize' => 1600,
        'timeout' => (int) env('GEMINI_PRODUCT_DESC_TIMEOUT', 120),
        'max_output_tokens' => 2048,
        'temperature' => 0.45,
    ],
];
