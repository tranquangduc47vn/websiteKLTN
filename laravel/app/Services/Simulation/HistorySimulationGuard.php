<?php

namespace App\Services\Simulation;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class HistorySimulationGuard
{
    public const MARKER = '[SIMBIZ2026]';

    public const BATCH_ID = 'SIMBIZ2026';

    public const EMAIL_DOMAIN = 'example.test';

    public const EMAIL_PREFIX = 'sim.biz.';

    public const ISOLATED_DATABASE = 'webshop_sim_history_test';

    public const LIVE_DATABASE = 'webshop';

    /** @var list<string> */
    public const PROTECTED_DATABASES = [
        'webshop_golden_restore_test',
    ];

    public static function assertTarget(?string $requested, bool $allowLive = false): string
    {
        $requested = trim((string) $requested);
        if ($requested === '') {
            throw new RuntimeException('Cần chỉ định --database.');
        }
        if (in_array($requested, self::PROTECTED_DATABASES, true)) {
            throw new RuntimeException('Từ chối ghi database được bảo vệ: ' . $requested);
        }
        if ($requested === self::LIVE_DATABASE && ! $allowLive) {
            throw new RuntimeException('Từ chối ghi database thật khi chưa có --allow-live.');
        }
        if ($requested !== self::ISOLATED_DATABASE && $requested !== self::LIVE_DATABASE) {
            throw new RuntimeException('Chỉ được chạy trên webshop_sim_history_test hoặc webshop.');
        }

        config(['database.connections.mysql.database' => $requested]);
        DB::purge('mysql');
        DB::reconnect('mysql');

        $current = (string) DB::selectOne('SELECT DATABASE() AS db')->db;
        if ($current !== $requested) {
            throw new RuntimeException('Kết nối hiện tại không đúng database mục tiêu.');
        }
        if (in_array($current, self::PROTECTED_DATABASES, true)) {
            throw new RuntimeException('Kết nối đang trỏ database được bảo vệ.');
        }

        return $current;
    }

    public static function alreadySeeded(): bool
    {
        return DB::table('orders')->where('note', 'like', '%' . self::MARKER . '%')->exists()
            || DB::table('stock_receipts')->where('note', 'like', '%' . self::MARKER . '%')->exists()
            || DB::table('users')->where('email', 'like', self::EMAIL_PREFIX . '%@' . self::EMAIL_DOMAIN)->exists();
    }

    public static function assertLiveBaseline(): void
    {
        $orders = (int) DB::table('orders')->count();
        $receipts = (int) DB::table('stock_receipts')->count();
        $movements = (int) DB::table('stock_movements')->count();
        $users = (int) DB::table('users')->count();
        $stock = (int) DB::table('product_variants')->sum('stock');
        if ($orders !== 0 || $receipts !== 0 || $movements !== 0 || $users !== 1 || $stock !== 303) {
            throw new RuntimeException('Live không còn khớp baseline Golden Backup. Dừng import.');
        }
        if (self::alreadySeeded()) {
            throw new RuntimeException('Live đã có dữ liệu batch ' . self::BATCH_ID . '.');
        }
    }
}
