<?php

namespace App\Support\Admin;

/**
 * Chuẩn hóa link slider: bỏ base localhost/webshop cũ, giữ path hoặc URL ngoài.
 */
final class SliderLinkNormalizer
{
    public static function normalize(string $link): string
    {
        $link = trim($link);
        if ($link === '') {
            return '';
        }

        $legacyPrefixes = [
            'http://localhost/webshop/',
            'https://localhost/webshop/',
            'http://127.0.0.1/webshop/',
            'https://127.0.0.1/webshop/',
        ];
        foreach ($legacyPrefixes as $prefix) {
            if (str_starts_with(strtolower($link), strtolower($prefix))) {
                $link = '/' . ltrim(substr($link, strlen($prefix)), '/');
                break;
            }
        }

        $appUrl = rtrim((string) config('app.url'), '/');
        if ($appUrl !== '' && str_starts_with($link, $appUrl)) {
            $path = substr($link, strlen($appUrl));
            $link = $path === '' || $path === false ? '/' : (str_starts_with($path, '/') ? $path : '/' . $path);
        }

        if (! preg_match('#^https?://#i', $link) && $link !== '' && $link[0] !== '/') {
            $link = '/' . $link;
        }

        return mb_substr($link, 0, 255);
    }

    /** Sửa hàng loạt link cũ trong DB (idempotent). */
    public static function repairLegacyRows(): int
    {
        $updated = 0;
        foreach (\App\Models\Slider::query()->cursor() as $row) {
            $old = (string) $row->link;
            $new = self::normalize($old);
            if ($new !== '' && $new !== $old) {
                $row->update(['link' => $new]);
                $updated++;
            }
        }

        return $updated;
    }
}