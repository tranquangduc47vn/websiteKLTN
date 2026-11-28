<?php

namespace App\Support\Ai;

final class AiDiscoveryError
{
    public const INVALID_API_KEY = 'INVALID_API_KEY';

    public const PERMISSION_DENIED = 'PERMISSION_DENIED';

    public const RATE_LIMITED = 'RATE_LIMITED';

    public const QUOTA_EXCEEDED = 'QUOTA_EXCEEDED';

    public const CONNECTION_TIMEOUT = 'CONNECTION_TIMEOUT';

    public const PROVIDER_UNAVAILABLE = 'PROVIDER_UNAVAILABLE';

    public const MODEL_DISCOVERY_FAILED = 'MODEL_DISCOVERY_FAILED';

    public const UNKNOWN_ERROR = 'UNKNOWN_ERROR';

    public static function message(string $code): string
    {
        return match ($code) {
            self::INVALID_API_KEY => 'API Key không hợp lệ hoặc đã hết hạn.',
            self::PERMISSION_DENIED => 'API Key không đủ quyền truy cập danh sách model.',
            self::RATE_LIMITED => 'Bị giới hạn tần suất. Vui lòng thử lại sau.',
            self::QUOTA_EXCEEDED => 'Hết hạn mức hoặc quota API.',
            self::CONNECTION_TIMEOUT => 'Hết thời gian chờ kết nối tới nhà cung cấp.',
            self::PROVIDER_UNAVAILABLE => 'Nhà cung cấp tạm thời không phản hồi.',
            self::MODEL_DISCOVERY_FAILED => 'Không lấy được danh sách model từ nhà cung cấp.',
            default => 'Lỗi không xác định. Vui lòng thử lại.',
        };
    }
}