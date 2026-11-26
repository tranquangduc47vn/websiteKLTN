<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mở rộng payments.method cho VNPay. Không đụng dữ liệu hiện có.
 *
 * Triển khai live: xem docs/reports/VNPAY_PHASE_2_IMPLEMENTATION.md (runbook).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        if (! Schema::hasTable('payments')) {
            return;
        }

        DB::statement(
            "ALTER TABLE `payments` MODIFY COLUMN `method` "
            . "ENUM('cod', 'bank_transfer', 'vnpay') NOT NULL"
        );
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        if (! Schema::hasTable('payments')) {
            return;
        }

        $hasVnpay = DB::table('payments')->where('method', 'vnpay')->exists();
        if ($hasVnpay) {
            throw new RuntimeException(
                'Không rollback: đã có payments.method = vnpay. Giữ migration hoặc chuyển dữ liệu trước.'
            );
        }

        DB::statement(
            "ALTER TABLE `payments` MODIFY COLUMN `method` "
            . "ENUM('cod', 'bank_transfer') NOT NULL"
        );
    }
};