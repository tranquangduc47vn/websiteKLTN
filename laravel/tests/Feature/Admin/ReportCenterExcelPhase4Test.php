<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Services\Reporting\FifoProfitService;
use App\Services\Reporting\ReportCenterService;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ReportCenterExcelPhase4Test extends AdminTestCase
{
    /** @var list<int> */
    private array $orderIds = [];

    /** @var list<int> */
    private array $paymentIds = [];

    /** @var list<int> */
    private array $productIds = [];

    /** @var list<int> */
    private array $variantIds = [];

    protected function tearDown(): void
    {
        if ($this->paymentIds !== []) {
            DB::table('payments')->whereIn('id', $this->paymentIds)->delete();
        }
        if ($this->orderIds !== []) {
            DB::table('payments')->whereIn('order_id', $this->orderIds)->delete();
            DB::table('order_items')->whereIn('order_id', $this->orderIds)->delete();
            DB::table('orders')->whereIn('id', $this->orderIds)->delete();
        }
        if ($this->variantIds !== []) {
            DB::table('product_variants')->whereIn('id', $this->variantIds)->delete();
        }
        if ($this->productIds !== []) {
            DB::table('products')->whereIn('id', $this->productIds)->delete();
        }
        $dir = storage_path('app/private/report-exports');
        if (is_dir($dir)) {
            foreach (glob($dir . DIRECTORY_SEPARATOR . '*.xlsx') ?: [] as $file) {
                @unlink($file);
            }
        }
        parent::tearDown();
    }

    public function test_only_admin_can_export_report_center_excel(): void
    {
        $this->get('/admin/reports/sales/excel')->assertRedirect('/admin/login');

        $this->actingAs($this->makeAdmin(Admin::ROLE_MOD), 'admin');
        $this->get('/admin/reports/sales/excel')->assertForbidden();
        $this->get('/admin/reports/sales')->assertOk()->assertDontSee('Xuất Excel');

        Auth::guard('admin')->logout();
        $this->actingAs($this->makeAdmin(Admin::ROLE_USER), 'admin');
        $warehouse = $this->get('/admin/reports/sales/excel');
        $this->assertNotSame(200, $warehouse->status());
        $this->assertStringNotContainsString('spreadsheetml', (string) $warehouse->headers->get('content-type'));

        Auth::guard('admin')->logout();
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $this->get('/admin/reports/returns/excel')->assertNotFound();
        $this->get('/admin/reports/not-a-report/excel')->assertNotFound();
        $this->get('/admin/reports/sales')->assertOk()->assertSee('Xuất Excel');
    }

    public function test_sales_excel_matches_screen_filters_and_formulas(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $day = $this->localDate();
        $orderId = $this->insertOrder('completed', 88000);
        $this->paymentIds[] = (int) DB::table('payments')->insertGetId([
            'order_id' => $orderId,
            'method' => 'cod',
            'status' => 'cod',
            'received_amount' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $screen = app(ReportCenterService::class)->show('sales', [
            'date_from' => $day,
            'date_to' => $day,
        ], $admin);
        $response = $this->get('/admin/reports/sales/excel?date_from=' . $day . '&date_to=' . $day);
        $response->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $sheet = $this->sheet((string) $response->getContent());
        $this->assertSame('Sales Report', $sheet->getTitle());
        $this->assertNotNull($sheet->getFreezePane());
        $this->assertNotSame('', $sheet->getAutoFilter()->getRange());
        $text = $this->sheetText($sheet);
        $this->assertStringContainsString('Sales Report', $text);
        $this->assertStringContainsString('Asia/Ho_Chi_Minh', $text);
        $this->assertStringContainsString('Doanh thu đơn hoàn thành', $text);
        $this->assertStringContainsString('Tiền đã thu', $text);
        $this->assertStringContainsString('COD chưa xác minh', $text);
        $this->assertSame((float) $this->kpi($screen, 'revenue'), $this->numericByLabel($sheet, 'Doanh thu đơn hoàn thành'));
        $this->assertSame((float) $this->kpi($screen, 'collected'), $this->numericByLabel($sheet, 'Tiền đã thu'));
        $this->assertSame((float) $this->kpi($screen, 'unverified_cod'), $this->numericByLabel($sheet, 'COD chưa xác minh'));
        $this->assertMatchesRegularExpression('/Từ ngày: \d{2}\/\d{2}\/\d{4}/', $this->filterDateHint($sheet));
        $this->assertStringNotContainsString('p4@example.test', $text);
        $this->assertStringNotContainsString('0900555666', $text);
        $this->assertStringStartsWith('PK', (string) $response->getContent());

        $moneyFound = false;
        foreach ($sheet->getRowIterator() as $row) {
            foreach ($row->getCellIterator() as $cell) {
                if (str_contains($cell->getStyle()->getNumberFormat()->getFormatCode(), '₫')) {
                    $moneyFound = true;
                    break 2;
                }
            }
        }
        $this->assertTrue($moneyFound);
    }

    public function test_fifo_incomplete_and_customer_privacy_are_exported(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $day = $this->localDate();
        $orderId = $this->insertOrder('completed', 30000);
        $categoryId = (int) DB::table('categories')->orderBy('id')->value('id');
        $productId = (int) DB::table('products')->insertGetId([
            'category_id' => $categoryId,
            'name' => 'P4 Excel',
            'code' => 'P4EX' . substr(uniqid(), -6),
            'content' => '',
            'list_price' => 30000,
            'discount_amount' => 0,
            'status' => 'active',
            'view_count' => 0,
            'sold_count' => 0,
            'rating_total' => 0,
            'rating_count' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $variantId = (int) DB::table('product_variants')->insertGetId([
            'product_id' => $productId,
            'sku' => 'P4-' . $productId,
            'color_name' => 'Đen',
            'size_name' => 'M',
            'cost_price' => 1000,
            'stock' => 2,
            'min_stock' => 1,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->productIds[] = $productId;
        $this->variantIds[] = $variantId;
        DB::table('order_items')->insert([
            'order_id' => $orderId,
            'product_id' => $productId,
            'variant_id' => $variantId,
            'product_name' => 'P4 Excel',
            'sku' => 'P4-' . $productId,
            'size_name' => 'M',
            'color_name' => 'Den',
            'qty' => 1,
            'unit_price' => 30000,
            'line_subtotal' => 30000,
            'cost_price' => 9999,
        ]);

        $fifo = app(FifoProfitService::class)->snapshot(
            (new DateTimeImmutable($day . ' 00:00:00', new DateTimeZone('Asia/Ho_Chi_Minh')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            (new DateTimeImmutable($day . ' 23:59:59', new DateTimeZone('Asia/Ho_Chi_Minh')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s')
        );
        $this->assertNull($fifo['gross_profit']);

        $fifoSheet = $this->sheet((string) $this->get('/admin/reports/fifo/excel?date_from=' . $day . '&date_to=' . $day)->assertOk()->getContent());
        $this->assertStringContainsString('Chưa đầy đủ', $this->sheetText($fifoSheet));

        $customerSheet = $this->sheet((string) $this->get('/admin/reports/customers/excel?date_from=' . $day . '&date_to=' . $day)->assertOk()->getContent());
        $customerText = $this->sheetText($customerSheet);
        $this->assertStringNotContainsString('p4@example.test', $customerText);
        $this->assertStringNotContainsString('0900555666', $customerText);
        $this->assertStringNotContainsString('P4 Buyer', $customerText);
    }

    public function test_all_active_reports_export_and_ai_does_not_invent_cost(): void
    {
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        foreach (ReportCenterService::EXPORTABLE as $slug) {
            $response = $this->get('/admin/reports/' . $slug . '/excel?type=month');
            $response->assertOk();
            $sheet = $this->sheet((string) $response->getContent());
            $this->assertNotSame('', $sheet->getTitle());
            $this->assertStringContainsString('Asia/Ho_Chi_Minh', $this->sheetText($sheet));
        }
        $ai = $this->sheetText($this->sheet((string) $this->get('/admin/reports/ai-usage/excel?type=month')->assertOk()->getContent()));
        $this->assertStringContainsString('không bịa chi phí', $ai);
        $this->assertStringNotContainsString('USD', $ai);
    }

    public function test_invalid_filter_is_rejected_and_temp_files_are_removed(): void
    {
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $this->get('/admin/reports/sales/excel?date_from=2026-13-40&date_to=2026-12-20')->assertStatus(422);
        $this->get('/admin/reports/orders/excel?type=month')->assertOk();
        $this->get('/admin/reports/sales?_export=1&per_page=200')->assertOk();
        $screen = app(ReportCenterService::class)->show('sales', ['_export' => 1, 'per_page' => 200], $this->makeAdmin(Admin::ROLE_ADMIN));
        $this->assertSame(20, $screen['filters']['per_page']);
        $dir = storage_path('app/private/report-exports');
        $leftover = is_dir($dir) ? (glob($dir . DIRECTORY_SEPARATOR . '*.xlsx') ?: []) : [];
        $this->assertSame([], $leftover);
        $this->assertFalse(str_starts_with(storage_path('app/private/report-exports'), public_path()));
        $blocked = $this->get('/storage/app/private/report-exports/secret.xlsx');
        $this->assertContains($blocked->status(), [403, 404]);
        $this->assertStringNotContainsString('spreadsheetml', (string) $blocked->headers->get('content-type'));
    }

    public function test_export_limit_and_chunk_are_bounded(): void
    {
        $this->assertSame(200, ReportCenterService::EXPORT_CHUNK);
        $this->assertSame(5000, ReportCenterService::EXPORT_MAX_ROWS);
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        for ($i = 0; $i < 210; $i++) {
            $this->insertOrder('completed', 10000 + $i);
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $definition = app(ReportCenterService::class)->export('orders', [
            'date_from' => $this->localDate(),
            'date_to' => $this->localDate(),
        ], $admin);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertLessThanOrEqual(ReportCenterService::EXPORT_MAX_ROWS, $definition['exported_rows']);
        $this->assertGreaterThanOrEqual(210, $definition['exported_rows']);
        $this->assertGreaterThan(ReportCenterService::EXPORT_CHUNK, $definition['exported_rows']);
        $limited = 0;
        foreach ($queries as $query) {
            $sql = strtolower((string) ($query['query'] ?? ''));
            if (str_contains($sql, 'limit')) {
                $limited++;
                $this->assertTrue(
                    str_contains($sql, 'limit ' . ReportCenterService::EXPORT_CHUNK)
                    || in_array(ReportCenterService::EXPORT_CHUNK, $query['bindings'] ?? [], true)
                    || in_array((string) ReportCenterService::EXPORT_CHUNK, $query['bindings'] ?? [], true)
                );
            }
        }
        $this->assertGreaterThanOrEqual(2, $limited);
        $this->assertLessThan(80, count($queries));
    }

    private function sheet(string $bytes): \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet
    {
        $path = storage_path('framework/testing/phase4-export.xlsx');
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }
        file_put_contents($path, $bytes);
        try {
            return IOFactory::load($path)->getActiveSheet();
        } finally {
            @unlink($path);
        }
    }

    private function sheetText(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet): string
    {
        $text = '';
        foreach ($sheet->getRowIterator() as $row) {
            foreach ($row->getCellIterator() as $cell) {
                $text .= ' ' . (string) $cell->getFormattedValue();
            }
        }

        return $text;
    }

    /**
     * @param  array<string, mixed>  $page
     */
    private function kpi(array $page, string $key): mixed
    {
        foreach ($page['kpis'] as $kpi) {
            if ($kpi['key'] === $key) {
                return $kpi['value'];
            }
        }
        $this->fail('Missing KPI ' . $key);
    }

    private function numericByLabel(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet, string $label): float
    {
        foreach ($sheet->getRowIterator() as $row) {
            foreach ($row->getCellIterator() as $cell) {
                if ((string) $cell->getValue() === $label) {
                    $below = $sheet->getCell($cell->getColumn() . ($cell->getRow() + 1))->getValue();
                    $this->assertTrue(is_numeric($below), $label . ' is not numeric');

                    return (float) $below;
                }
            }
        }
        $this->fail('Missing label ' . $label);
    }

    private function filterDateHint(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet): string
    {
        foreach ($sheet->getRowIterator() as $row) {
            foreach ($row->getCellIterator() as $cell) {
                $value = (string) $cell->getValue();
                if (str_starts_with($value, 'Từ ngày:')) {
                    return $value;
                }
            }
        }

        return '';
    }

    private function localDate(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d');
    }

    private function insertOrder(string $status, int $amount): int
    {
        $created = (new DateTimeImmutable('now', new DateTimeZone('Asia/Ho_Chi_Minh')))
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s');
        $id = (int) DB::table('orders')->insertGetId([
            'status' => $status,
            'user_id' => null,
            'customer_name' => 'P4 Buyer',
            'customer_email' => 'p4@example.test',
            'customer_phone' => '0900555666',
            'shipping_address' => 'HN',
            'note' => '',
            'subtotal' => $amount,
            'discount_amount' => 0,
            'shipping_fee' => 0,
            'total' => $amount,
            'voucher_code' => null,
            'created_at' => $created,
            'updated_at' => $created,
        ]);
        $this->orderIds[] = $id;

        return $id;
    }
}
