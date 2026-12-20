<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Services\Reporting\ReportCenterService;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReportCenterCsvPhase6Test extends AdminTestCase
{
    /** @var list<int> */
    private array $orderIds = [];

    /** @var list<int> */
    private array $paymentIds = [];

    /** @var list<int> */
    private array $productIds = [];

    /** @var list<int> */
    private array $historyIds = [];

    protected function tearDown(): void
    {
        if ($this->historyIds !== []) {
            DB::table('report_export_histories')->whereIn('id', $this->historyIds)->delete();
        }
        if ($this->paymentIds !== []) {
            DB::table('payments')->whereIn('id', $this->paymentIds)->delete();
        }
        if ($this->orderIds !== []) {
            DB::table('payments')->whereIn('order_id', $this->orderIds)->delete();
            DB::table('order_items')->whereIn('order_id', $this->orderIds)->delete();
            DB::table('orders')->whereIn('id', $this->orderIds)->delete();
        }
        if ($this->productIds !== []) {
            DB::table('product_variants')->whereIn('product_id', $this->productIds)->delete();
            DB::table('products')->whereIn('id', $this->productIds)->delete();
        }
        parent::tearDown();
    }

    public function test_only_admin_can_export_csv_and_view_history(): void
    {
        $this->get('/admin/reports/sales/csv')->assertRedirect('/admin/login');
        $this->get('/admin/reports/exports')->assertRedirect('/admin/login');

        $this->actingAs($this->makeAdmin(Admin::ROLE_MOD), 'admin');
        $this->get('/admin/reports/sales/csv')->assertForbidden();
        $this->get('/admin/reports/exports')->assertForbidden();
        $this->get('/admin/reports/sales')->assertOk()->assertDontSee('Xuất CSV');
        $this->get('/admin/reports')->assertOk()->assertDontSee('Export History');

        Auth::guard('admin')->logout();
        $this->actingAs($this->makeAdmin(Admin::ROLE_USER), 'admin');
        $warehouseCsv = $this->get('/admin/reports/sales/csv');
        $this->assertNotSame(200, $warehouseCsv->status());
        $warehouseHistory = $this->get('/admin/reports/exports');
        $this->assertNotSame(200, $warehouseHistory->status());

        Auth::guard('admin')->logout();
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $this->get('/admin/reports/returns/csv')->assertNotFound();
        $this->get('/admin/reports/sales')->assertOk()->assertSee('Xuất CSV');
        $this->get('/admin/reports')->assertOk()->assertSee('Export History');
        $this->get('/admin/reports/exports')->assertOk()->assertSee('Export History');
    }

    public function test_sales_csv_matches_screen_and_records_history(): void
    {
        $this->assertTrue(Schema::hasTable('report_export_histories'));
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $day = $this->localDate();
        $orderId = $this->insertOrder(88000);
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
        $response = $this->get('/admin/reports/sales/csv?date_from=' . $day . '&date_to=' . $day . '&table=orders');
        $response->assertOk();
        $csv = (string) $response->getContent();
        $this->assertTrue(str_starts_with($csv, "\xEF\xBB\xBF"));
        $this->assertStringContainsString('Sales Report', $csv);
        $this->assertStringContainsString('Doanh thu đơn hoàn thành', $csv);
        $this->assertStringContainsString('Tiền đã thu', $csv);
        $this->assertStringContainsString('COD chưa xác minh', $csv);
        $this->assertStringContainsString('Asia/Ho_Chi_Minh', $csv);
        $this->assertStringContainsString((string) $this->kpi($screen, 'revenue'), $csv);
        $this->assertStringContainsString((string) $this->kpi($screen, 'unverified_cod'), $csv);
        $this->assertStringContainsString('Tổng doanh thu', $csv);
        $this->assertMatchesRegularExpression('/\d{2}\/\d{2}\/\d{4}/', $csv);
        $this->assertStringNotContainsString('p6@example.test', $csv);
        $this->assertStringNotContainsString('0900555999', $csv);
        $this->assertStringNotContainsString('<html', strtolower($csv));
        $this->assertStringContainsString(';', $csv);

        $history = DB::table('report_export_histories')
            ->where('admin_id', $admin->id)
            ->where('report_key', 'sales')
            ->where('format', 'csv')
            ->orderByDesc('id')
            ->first();
        $this->assertNotNull($history);
        $this->historyIds[] = (int) $history->id;
        $this->assertSame('success', $history->status);
        $this->assertSame((int) $admin->id, (int) $history->admin_id);
        $snapshot = json_decode((string) $history->filters_snapshot, true);
        $this->assertSame($day, $snapshot['date_from'] ?? null);
        $this->assertArrayNotHasKey('table', $snapshot);
        $this->assertNotNull($history->row_count);
        $this->assertStringEndsWith('.csv', (string) $history->filename);
        $this->assertStringNotContainsString('p6@example.test', (string) $history->filters_snapshot);
    }

    public function test_all_eight_csv_reports_and_excel_pdf_history(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        foreach (ReportCenterService::EXPORTABLE as $slug) {
            $csv = (string) $this->get('/admin/reports/' . $slug . '/csv?type=month')->assertOk()->getContent();
            $this->assertTrue(str_starts_with($csv, "\xEF\xBB\xBF"));
            $this->assertStringContainsString('Asia/Ho_Chi_Minh', $csv);
            $row = DB::table('report_export_histories')->where('admin_id', $admin->id)->where('report_key', $slug)->where('format', 'csv')->orderByDesc('id')->first();
            $this->assertNotNull($row);
            $this->historyIds[] = (int) $row->id;
        }
        $this->get('/admin/reports/sales/excel?type=month')->assertOk();
        $this->get('/admin/reports/sales/pdf?type=month')->assertOk();
        foreach (['excel', 'pdf'] as $format) {
            $row = DB::table('report_export_histories')->where('admin_id', $admin->id)->where('format', $format)->orderByDesc('id')->first();
            $this->assertNotNull($row);
            $this->historyIds[] = (int) $row->id;
            $this->assertSame('success', $row->status);
        }
        $ai = (string) $this->get('/admin/reports/ai-usage/csv?type=month')->assertOk()->getContent();
        $this->assertStringContainsString('không bịa chi phí', $ai);
        $failedAi = DB::table('report_export_histories')->where('admin_id', $admin->id)->where('report_key', 'ai-usage')->where('format', 'csv')->orderByDesc('id')->first();
        if ($failedAi) {
            $this->historyIds[] = (int) $failedAi->id;
        }
    }

    public function test_csv_injection_quotes_privacy_and_failed_history(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $categoryId = (int) DB::table('categories')->orderBy('id')->value('id');
        $productId = (int) DB::table('products')->insertGetId([
            'category_id' => $categoryId,
            'name' => '=CMD|"inject"',
            'code' => 'P6INJ' . substr(uniqid(), -5),
            'content' => '',
            'list_price' => 10000,
            'discount_amount' => 0,
            'status' => 'active',
            'view_count' => 0,
            'sold_count' => 0,
            'rating_total' => 0,
            'rating_count' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->productIds[] = $productId;
        DB::table('product_variants')->insert([
            'product_id' => $productId,
            'sku' => '+P6SKU',
            'color_name' => 'Đen',
            'size_name' => 'M',
            'cost_price' => 1000,
            'stock' => 2,
            'min_stock' => 1,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $csv = (string) $this->get('/admin/reports/inventory/csv?q=P6SKU')->assertOk()->getContent();
        $this->assertStringContainsString("'=CMD", $csv);
        $this->assertStringContainsString("'+P6SKU", $csv);
        $this->assertStringNotContainsString("\n=CMD", $csv);

        $customer = (string) $this->get('/admin/reports/customers/csv?type=month')->assertOk()->getContent();
        $this->assertStringNotContainsString('p6@example.test', $customer);
        $this->assertStringNotContainsString('0900555999', $customer);

        $this->get('/admin/reports/sales/csv?date_from=2026-13-40&date_to=2026-12-20')->assertStatus(422);
        $failed = DB::table('report_export_histories')
            ->where('admin_id', $admin->id)
            ->where('report_key', 'sales')
            ->where('format', 'csv')
            ->where('status', 'failed')
            ->orderByDesc('id')
            ->first();
        $this->assertNotNull($failed);
        $this->historyIds[] = (int) $failed->id;
        $this->assertSame('Bộ lọc hoặc báo cáo không hợp lệ.', $failed->error_summary);
        $this->assertStringNotContainsString('SQLSTATE', (string) $failed->error_summary);

        foreach (DB::table('report_export_histories')->where('admin_id', $admin->id)->pluck('id') as $id) {
            $this->historyIds[] = (int) $id;
        }
    }

    public function test_history_filters_pagination_and_no_idor_download(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $other = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $this->get('/admin/reports/orders/csv?type=month')->assertOk();
        $this->get('/admin/reports/inventory/excel?type=month')->assertOk();

        Auth::guard('admin')->logout();
        $this->actingAs($other, 'admin');
        $this->get('/admin/reports/sales/csv?type=day')->assertOk();

        $page = $this->get('/admin/reports/exports?report=sales&format=csv');
        $page->assertOk()
            ->assertSee('Sales Report')
            ->assertSee('CSV')
            ->assertSee('Thành công')
            ->assertDontSee('p6@example.test');
        $this->get('/admin/reports/exports?format=excel')->assertOk()->assertSee('Inventory Report');
        $this->get('/admin/reports/exports/' . (int) DB::table('report_export_histories')->max('id'))->assertNotFound();
        $this->get('/admin/reports/exports/download/1')->assertNotFound();

        foreach (DB::table('report_export_histories')->whereIn('admin_id', [$admin->id, $other->id])->pluck('id') as $id) {
            $this->historyIds[] = (int) $id;
        }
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

    private function localDate(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d');
    }

    private function insertOrder(int $amount): int
    {
        $created = (new DateTimeImmutable('now', new DateTimeZone('Asia/Ho_Chi_Minh')))
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s');
        $id = (int) DB::table('orders')->insertGetId([
            'status' => 'completed',
            'user_id' => null,
            'customer_name' => 'P6 Buyer',
            'customer_email' => 'p6@example.test',
            'customer_phone' => '0900555999',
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
