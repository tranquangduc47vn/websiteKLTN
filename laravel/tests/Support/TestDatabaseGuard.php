<?php

namespace Tests\Support;

use Dotenv\Dotenv;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Fail-fast: PHPUnit chỉ được dùng sqlite :memory: hoặc MySQL trong allowlist.
 * Không bao giờ chấp nhận database kinh doanh webshop.
 */
final class TestDatabaseGuard
{
    /** @var list<string> */
    public const ALLOWED_MYSQL_DATABASES = [
        'webshop_variant_checkout_e2e_test',
    ];

    /** @var list<string> */
    public const PROTECTED_DATABASES = [
        'webshop',
        'webshop_legacy_pre_v2',
        'webshop_v2_migration',
        'webshop_v2_cutover',
    ];

    public static function assertSafe(?Application $app = null): void
    {
        $app ??= app();
        $default = (string) $app['config']->get('database.default');
        $configured = (string) $app['config']->get('database.connections.' . $default . '.database');

        if ($default === 'sqlite') {
            if ($configured !== ':memory:') {
                throw new RuntimeException(
                    'PHPUnit sqlite chỉ được dùng :memory:, đang cấu hình [' . $configured . '].'
                );
            }

            return;
        }

        if ($default !== 'mysql') {
            throw new RuntimeException('PHPUnit từ chối driver database [' . $default . '].');
        }

        self::assertAllowedMysqlName($configured, $app);

        $actual = (string) DB::connection()->selectOne('select database() as name')->name;
        self::assertAllowedMysqlName($actual, $app);

        if ($actual !== $configured) {
            throw new RuntimeException(
                'Kết nối test [' . $actual . '] không khớp cấu hình [' . $configured . '].'
            );
        }
    }

    public static function assertAllowedMysqlName(string $database, ?Application $app = null): void
    {
        $database = trim($database);
        if ($database === '' || in_array($database, self::PROTECTED_DATABASES, true)) {
            throw new RuntimeException(
                'PHPUnit từ chối database được bảo vệ hoặc rỗng: [' . $database . '].'
            );
        }

        if (! in_array($database, self::ALLOWED_MYSQL_DATABASES, true)) {
            throw new RuntimeException(
                'PHPUnit từ chối database ngoài allowlist: [' . $database . '].'
            );
        }

        $app ??= app();
        $envPath = $app->basePath('.env');
        if (is_file($envPath)) {
            $env = Dotenv::parse((string) file_get_contents($envPath));
            $live = (string) ($env['DB_DATABASE'] ?? '');
            if ($live !== '' && $database === $live) {
                throw new RuntimeException(
                    'Database kiểm thử không được trùng DB_DATABASE trong .env.'
                );
            }
        }
    }

    public static function expectedMysqlDatabase(): string
    {
        $database = (string) (getenv('WEBSHOP_TEST_DATABASE') ?: ($_ENV['WEBSHOP_TEST_DATABASE'] ?? ''));
        self::assertAllowedMysqlName($database);

        return $database;
    }
}
