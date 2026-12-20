<?php

namespace Tests\Unit;

use Tests\Support\TestDatabaseGuard;
use Tests\TestCase;

class TestDatabaseGuardTest extends TestCase
{
    public function test_sqlite_suite_uses_in_memory_database(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        TestDatabaseGuard::assertSafe($this->app);
    }

    public function test_protected_and_unknown_mysql_names_are_rejected(): void
    {
        $this->expectException(\RuntimeException::class);
        TestDatabaseGuard::assertAllowedMysqlName('webshop', $this->app);
    }

    public function test_unknown_mysql_name_is_rejected(): void
    {
        $this->expectException(\RuntimeException::class);
        TestDatabaseGuard::assertAllowedMysqlName('webshop_phase2_audit', $this->app);
    }

    public function test_allowlisted_test_database_name_is_accepted(): void
    {
        TestDatabaseGuard::assertAllowedMysqlName('webshop_variant_checkout_e2e_test', $this->app);
        $this->assertSame(
            'webshop_variant_checkout_e2e_test',
            TestDatabaseGuard::expectedMysqlDatabase()
        );
    }
}
