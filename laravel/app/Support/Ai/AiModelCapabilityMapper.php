<?php

namespace App\Support\Ai;

/**
 * Chuẩn hóa khả năng model; không suy luận vision/tools từ tên model.
 */
final class AiModelCapabilityMapper
{
    public const SUPPORTED = 'supported';

    public const UNSUPPORTED = 'unsupported';

    public const UNKNOWN = 'unknown';

    /**
     * @param  array<string, string>  $capabilities
     * @return list<string>
     */
    public static function compatibleFeatures(array $capabilities): array
    {
        $features = [];
        if (($capabilities['chat'] ?? self::UNKNOWN) === self::SUPPORTED) {
            $features[] = AiFeature::CHAT;
            $features[] = AiFeature::CONTENT_WRITER;
        }
        if (($capabilities['chat'] ?? self::UNKNOWN) === self::SUPPORTED
            || ($capabilities['vision'] ?? self::UNKNOWN) === self::SUPPORTED) {
            $features[] = AiFeature::PRODUCT_DESCRIPTION;
        }

        return array_values(array_unique($features));
    }

    /**
     * @return array<string, string>
     */
    public static function emptyCapabilities(): array
    {
        return [
            'chat' => self::UNKNOWN,
            'vision' => self::UNKNOWN,
            'embeddings' => self::UNKNOWN,
            'audio' => self::UNKNOWN,
            'tools' => self::UNKNOWN,
            'structured_output' => self::UNKNOWN,
        ];
    }
}