<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PricingSubmissionProductRequest;
use App\Models\Product;
use App\Services\Catalog\ProductSalePriceService;
use App\Services\Catalog\ProductSubmissionService;
use App\Services\Catalog\UnifiedProductPricingService;
use App\Services\ProductAdminService;
use App\Support\Admin\AdminPermission;
use App\Support\Catalog\ProductSalePriceStatus;
use App\Support\Catalog\ProductSubmissionStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ProductSubmissionPricingController extends Controller
{
    public function __construct(
        private readonly ProductSubmissionService $submissions,
        private readonly ProductAdminService $products,
        private readonly ProductSalePriceService $salePrices,
        private readonly UnifiedProductPricingService $pricing,
    ) {}

    public function index(Request $request, int $offset = 0): View|RedirectResponse
    {
        if (! $this->submissions->workflowReady()) {
            return redirect()->route('admin.home')
                ->with('message_fail', 'Workflow đề xuất chưa sẵn sàng trên database.');
        }

        $filters = [
            'tab' => (string) $request->query('tab', 'awaiting_price'),
            'name' => (string) $request->query('name', ''),
        ];
        $page = $this->submissions->listForPricing($filters, $offset);

        return view('admin.product-submissions.pricing-index', [
            'page' => $page,
            'filters' => $filters,
            'admin_header_title' => 'Định giá đề xuất',
        ]);
    }

    public function show(int $id): View|RedirectResponse
    {
        $product = Product::query()->with(['variants', 'catalog'])->find($id);
        if (! $product) {
            return redirect()->route('admin.product-submissions.pricing.index')
                ->with('message_fail', 'Không tìm thấy sản phẩm.');
        }

        if (! in_array((string) ($product->submission_status ?? ''), [
            ProductSubmissionStatus::APPROVED,
            ProductSubmissionStatus::PUBLISHED,
        ], true)) {
            return redirect()->route('admin.product-submissions.pricing.index')
                ->with('message_fail', 'Sản phẩm chưa được duyệt nội dung.');
        }

        $quotes = [];
        foreach ($product->variants as $variant) {
            $quotes[(int) $variant->id] = $this->pricing->quote($product, $variant);
        }

        $saleStatus = \Illuminate\Support\Facades\Schema::hasColumn('products', 'sale_price_status')
            ? (string) ($product->sale_price_status ?? '')
            : '';

        return view('admin.product-submissions.pricing-show', [
            'product' => $product,
            'variants' => $product->variants,
            'quotes' => $quotes,
            'saleStatus' => $saleStatus,
            'saleStatusLabel' => $saleStatus !== '' ? ProductSalePriceStatus::label($saleStatus) : '—',
            'canPublish' => $this->submissions->canPublish($product),
            'publishBlockers' => $this->submissions->publishBlockers($product),
            'admin_header_title' => 'Định giá: ' . $product->name,
        ]);
    }

    public function save(PricingSubmissionProductRequest $request, int $id): RedirectResponse
    {
        $product = Product::query()->find($id);
        if (! $product) {
            return redirect()->route('admin.product-submissions.pricing.index')
                ->with('message_fail', 'Không tìm thấy sản phẩm.');
        }

        if ((string) ($product->submission_status ?? '') !== ProductSubmissionStatus::APPROVED) {
            return redirect()->route('admin.product-submissions.pricing.show', $id)
                ->with('message_fail', 'Chỉ định giá khi nội dung đã duyệt và chưa công khai.');
        }

        $result = $this->products->applyPricingOnly(
            $product,
            (float) $request->input('price_value'),
            $request->input('discount', ''),
            $request->input('variant', []),
            (int) Auth::guard('admin')->id(),
            $request->input('loss_price_confirm')
        );

        $key = $result['ok'] ? 'message_success' : 'message_fail';

        return redirect()->route('admin.product-submissions.pricing.show', $id)
            ->with($key, $result['message'] !== '' ? $result['message'] : ($result['ok'] ? 'Đã lưu giá.' : 'Lỗi'));
    }

    public function approvePrice(Request $request, int $id): RedirectResponse
    {
        if (! $request->isMethod('post')) {
            abort(404);
        }

        $product = Product::query()->find($id);
        if (! $product) {
            return redirect()->route('admin.product-submissions.pricing.index')
                ->with('message_fail', 'Không tìm thấy sản phẩm.');
        }

        $result = $this->salePrices->approve($product, (int) Auth::guard('admin')->id(), (string) $request->input('note', ''));
        $key = $result['ok'] ? 'message_success' : 'message_fail';

        return redirect()->route('admin.product-submissions.pricing.show', $id)->with($key, $result['message']);
    }

    public function rejectPrice(Request $request, int $id): RedirectResponse
    {
        if (! $request->isMethod('post')) {
            abort(404);
        }

        $product = Product::query()->find($id);
        if (! $product) {
            return redirect()->route('admin.product-submissions.pricing.index')
                ->with('message_fail', 'Không tìm thấy sản phẩm.');
        }

        $result = $this->salePrices->reject($product, (int) Auth::guard('admin')->id(), (string) $request->input('note', ''));
        $key = $result['ok'] ? 'message_success' : 'message_fail';

        return redirect()->route('admin.product-submissions.pricing.show', $id)->with($key, $result['message']);
    }

    public function publish(Request $request, int $id): RedirectResponse
    {
        if (! $request->isMethod('post')) {
            abort(404);
        }

        if (! AdminPermission::can(Auth::guard('admin')->user(), 'product.publish')) {
            return redirect()->route('admin.product-submissions.pricing.index')
                ->with('message_fail', 'Không có quyền công khai sản phẩm.');
        }

        $product = Product::query()->find($id);
        if (! $product) {
            return redirect()->route('admin.product-submissions.pricing.index')
                ->with('message_fail', 'Không tìm thấy sản phẩm.');
        }

        $result = $this->submissions->publish($product, (int) Auth::guard('admin')->id());
        $key = $result['ok'] ? 'message_success' : 'message_fail';

        return redirect()->route('admin.product-submissions.pricing.show', $id)->with($key, $result['message']);
    }
}