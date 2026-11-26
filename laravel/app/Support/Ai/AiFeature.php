<?php

namespace App\Support\Ai;

final class AiFeature
{
    public const PRODUCT_DESCRIPTION = 'product_description';

    public const CHAT = 'chat';

    public const CONTENT_WRITER = 'content_writer';

    /** @return list<string> */
    public static function all(): array
    {
        return [
            self::PRODUCT_DESCRIPTION,
            self::CHAT,
            self::CONTENT_WRITER,
        ];
    }

    public static function label(string $feature): string
    {
        return match ($feature) {
            self::PRODUCT_DESCRIPTION => 'Tạo mô tả sản phẩm',
            self::CHAT => 'Trợ lý AI (chat)',
            self::CONTENT_WRITER => 'Viết nội dung',
            default => $feature,
        };
    }
}