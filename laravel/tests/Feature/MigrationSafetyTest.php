<?php

namespace Tests\Feature;

use App\Database\MigrationSafetyGuard;
use Illuminate\Support\Facades\DB;
use Tests\LegacyMysqlTestCase;
use Tests\Support\TestDatabaseGuard;

class MigrationSafetyTest extends LegacyMysqlTestCase
{
    public function test_guard_blocks_destructive_schema_commands_on_isolated_test_database(): void
    {
        $guard = app(MigrationSafetyGuard::class);
        $orders = (int) DB::table('orders')->count();
        $migrationRows = DB::table('migrations')->count();
        $database = TestDatabaseGuard::expectedMysqlDatabase();

        $this->assertSame($database, $guard->actualDatabase());
        $this->assertNotSame('webshop', $guard->actualDatabase());
        $this->assertContains($database, TestDatabaseGuard::ALLOWED_MYSQL_DATABASES);
        $this->assertNotNull($guard->blockReason('migrate:fresh'));
        $this->assertNotNull($guard->blockReason('migrate:refresh'));
        $this->assertNotNull($guard->blockReason('migrate:reset'));
        $this->assertNotNull($guard->blockReason('db:wipe'));
        $this->assertNull($guard->blockReason('about'));
        // Test DB đã có baseline V2 nên migrate/rollback không bị chặn như live webshop.
        $this->assertTrue($guard->baselineRecorded());
        $this->assertFalse($guard->allowsEmptyWebshopInstall('migrate'));
        $this->assertFalse($guard->allowsEmptyWebshopInstall('migrate:fresh'));
        $this->assertSame([], $guard->dangerousFilesInUse());
        $this->assertSame($orders, (int) DB::table('orders')->count());
        $this->assertSame($migrationRows, DB::table('migrations')->count());
    }
}
