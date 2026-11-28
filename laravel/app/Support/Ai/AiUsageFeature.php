<?php

namespace App\Support\Ai;

final class AiUsageFeature
{
    public const PRODUCT_DESCRIPTION = 'product_description';

    public const CUSTOMER_CHAT = 'customer_chat';

    public const OTHER = 'other';

    public static function fromAiFeature(string $feature): string
    {
        return match ($feature) {
            AiFeature::PRODUCT_DESCRIPTION => self::PRODUCT_DESCRIPTION,
            AiFeature::CHAT => self::CUSTOMER_CHAT,
            default => self::OTHER,
        };
    }

    public static function label(string $usageFeature): string
    {
        return match ($usageFeature) {
            self::PRODUCT_DESCRIPTION => 'AI viết mô tả sản phẩm',
            self::CUSTOMER_CHAT => 'AI Chat tư vấn',
            self::OTHER => 'Khác',
            default => $usageFeature,
        };
    }

    /** @return list<string> */
    public static function filterable(): array
    {
        return [
            self::PRODUCT_DESCRIPTION,
            self::CUSTOMER_CHAT,
            self::OTHER,
        ];
    }
}