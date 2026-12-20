<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Services\Reporting\FifoProfitService;
use App\Services\Reporting\ReportCenterService;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ReportCenterPdfPhase5Test extends AdminTestCase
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
        parent::tearDown();
    }

    public function test_only_admin_can_preview_print_and_download_pdf(): void
    {
        $this->get('/admin/reports/sales/pdf')->assertRedirect('/admin/login');
        $this->get('/admin/reports/sales/preview')->assertRedirect('/admin/login');

        $this->actingAs($this->makeAdmin(Admin::ROLE_MOD), 'admin');
        $this->get('/admin/reports/sales/pdf')->assertForbidden();
        $this->get('/admin/reports/sales/preview')->assertForbidden();
        $this->get('/admin/reports/sales')
            ->assertOk()
            ->assertDontSee('Download PDF')
            ->assertDontSee('Preview');

        Auth::guard('admin')->logout();
        $this->actingAs($this->makeAdmin(Admin::ROLE_USER), 'admin');
        $warehouse = $this->get('/admin/reports/sales/pdf');
        $this->assertNotSame(200, $warehouse->status());
        $this->assertStringNotContainsString('application/pdf', (string) $warehouse->headers->get('content-type'));

        Auth::guard('admin')->logout();
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $this->get('/admin/reports/returns/pdf')->assertNotFound();
        $this->get('/admin/reports/not-a-report/preview')->assertNotFound();
        $this->get('/admin/reports/sales')
            ->assertOk()
            ->assertSee('Preview')
            ->assertSee('Print')
            ->assertSee('Download PDF');
    }

    public function test_sales_pdf_and_preview_match_screen_filters_and_formulas(): void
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
        $preview = $this->get('/admin/reports/sales/preview?date_from=' . $day . '&date_to=' . $day);
        $preview->assertOk()
            ->assertSee('Sales Report')
            ->assertSee('qD Design')
            ->assertSee('Doanh thu đơn hoàn thành')
            ->assertSee('Tiền đã thu')
            ->assertSee('COD chưa xác minh')
            ->assertSee('Print')
            ->assertSee('Download PDF')
            ->assertSee('Portrait')
            ->assertSee('Landscape')
            ->assertSee('admin-report-print.css', false)
            ->assertSee('no-print', false)
            ->assertDontSee('p4pdf@example.test')
            ->assertDontSee('0900555777')
            ->assertDontSee('admin-sidebar', false);
        $this->assertStringContainsString(number_format((float) $this->kpi($screen, 'revenue'), 0, ',', '.') . ' ₫', (string) $preview->getContent());
        $this->assertStringContainsString(number_format((float) $this->kpi($screen, 'unverified_cod'), 0, ',', '.') . ' ₫', (string) $preview->getContent());
        $this->assertMatchesRegularExpression('/\d{2}\/\d{2}\/\d{4}/', (string) $preview->getContent());

        $pdf = $this->get('/admin/reports/sales/pdf?date_from=' . $day . '&date_to=' . $day);
        $pdf->assertOk()->assertHeader('content-type', 'application/pdf');
        $bytes = (string) $pdf->getContent();
        $this->assertStringStartsWith('%PDF', $bytes);
        $this->assertGreaterThan(1000, strlen($bytes));
        $this->assertStringNotContainsString('p4pdf@example.test', $bytes);
        $this->assertStringNotContainsString(storage_path('app/mpdf'), $bytes);
        $this->assertGreaterThanOrEqual(1, $this->pageCount($bytes));
    }

    public function test_all_eight_reports_export_pdf_and_preview(): void
    {
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        foreach (ReportCenterService::EXPORTABLE as $slug) {
            $preview = $this->get('/admin/reports/' . $slug . '/preview?type=month');
            $preview->assertOk()->assertSee('Xem trước khi in')->assertSee('Asia/Ho_Chi_Minh');
            $pdf = $this->get('/admin/reports/' . $slug . '/pdf?type=month');
            $pdf->assertOk();
            $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());
        }
        $ai = (string) $this->get('/admin/reports/ai-usage/preview?type=month')->assertOk()->getContent();
        $this->assertStringContainsString('không bịa chi phí', $ai);
        $this->assertStringNotContainsString('USD', $ai);
    }

    public function test_orientation_fifo_incomplete_privacy_and_invalid_filter(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_ADMIN);
        $this->actingAs($admin, 'admin');
        $day = $this->localDate();
        $orderId = $this->insertOrder('completed', 30000);
        $categoryId = (int) DB::table('categories')->orderBy('id')->value('id');
        $productId = (int) DB::table('products')->insertGetId([
            'category_id' => $categoryId,
            'name' => 'P5 PDF',
            'code' => 'P5PDF' . substr(uniqid(), -6),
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
            'sku' => 'P5-' . $productId,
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
            'product_name' => 'P5 PDF',
            'sku' => 'P5-' . $productId,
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

        $this->get('/admin/reports/fifo/preview?date_from=' . $day . '&date_to=' . $day)
            ->assertOk()
            ->assertSee('Chưa đầy đủ')
            ->assertSee('is-landscape', false);
        $this->get('/admin/reports/sales/preview?orientation=landscape')
            ->assertOk()
            ->assertSee('is-landscape', false);
        $this->get('/admin/reports/inventory/preview?orientation=portrait')
            ->assertOk()
            ->assertSee('is-portrait', false);
        $this->get('/admin/reports/inventory/preview')
            ->assertOk()
            ->assertSee('Tồn')
            ->assertSee('Giá trị FIFO');

        $customer = (string) $this->get('/admin/reports/customers/preview?date_from=' . $day . '&date_to=' . $day)->assertOk()->getContent();
        $this->assertStringNotContainsString('p4pdf@example.test', $customer);
        $this->assertStringNotContainsString('0900555777', $customer);
        $this->assertStringNotContainsString('P4 PDF Buyer', $customer);

        $this->get('/admin/reports/sales/pdf?date_from=2026-13-40&date_to=2026-12-20')->assertStatus(422);
        $this->get('/admin/reports/sales/preview?orientation=../../.env')->assertOk()->assertSee('is-portrait', false);
    }

    public function test_print_preview_css_and_multipage_inventory_pdf(): void
    {
        $this->actingAs($this->makeAdmin(Admin::ROLE_ADMIN), 'admin');
        $css = (string) file_get_contents(public_path('assets/admin/css/admin-report-print.css'));
        $this->assertStringContainsString('@media print', $css);
        $this->assertStringContainsString('.no-print', $css);
        $this->assertStringContainsString('table-header-group', $css);

        $preview = $this->get('/admin/reports/sales/preview?print=1&type=month');
        $preview->assertOk()->assertSee('window.print()', false);

        $categoryId = (int) DB::table('categories')->orderBy('id')->value('id');
        $token = 'P5M' . substr(uniqid(), -6);
        for ($i = 0; $i < 45; $i++) {
            $productId = (int) DB::table('products')->insertGetId([
                'category_id' => $categoryId,
                'name' => 'P5 Multi ' . $i,
                'code' => $token . $i,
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
            $this->variantIds[] = (int) DB::table('product_variants')->insertGetId([
                'product_id' => $productId,
                'sku' => $token . '-' . $i,
                'color_name' => 'Đen',
                'size_name' => 'M',
                'cost_price' => 1000,
                'stock' => 3,
                'min_stock' => 1,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $pdf = $this->get('/admin/reports/inventory/pdf?q=' . $token);
        $pdf->assertOk();
        $this->assertGreaterThan(1, $this->pageCount((string) $pdf->getContent()));
        $this->get('/storage/app/mpdf/secret.pdf')->assertStatus(403);
    }

    private function pageCount(string $bytes): int
    {
        preg_match_all('/\/Type\s*\/Page(?!s)/', $bytes, $matches);

        return count($matches[0]);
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

    private function insertOrder(string $status, int $amount): int
    {
        $created = (new DateTimeImmutable('now', new DateTimeZone('Asia/Ho_Chi_Minh')))
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s');
        $id = (int) DB::table('orders')->insertGetId([
            'status' => $status,
            'user_id' => null,
            'customer_name' => 'P4 PDF Buyer',
            'customer_email' => 'p4pdf@example.test',
            'customer_phone' => '0900555777',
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
