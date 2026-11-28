<?php

/*
| Cổng duyệt nội dung sản phẩm — mặc định tắt (Phase 2 không bật production).
*/

return [
    'gate_enabled' => (bool) env('PRODUCT_SUBMISSION_GATE_ENABLED', false),
];