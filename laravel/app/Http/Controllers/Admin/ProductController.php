<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GenerateProductDescriptionRequest;
use App\Http\Requests\Admin\StoreProductRequest;
use App\Http\Requests\Admin\UpdateProductRequest;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Ai\ProductDescriptionService;
use App\Services\Catalog\ProductSalePriceService;
use App\Services\Catalog\VariantCostPriceHistoryService;
use App\Services\ProductAdminService;
use App\Support\Catalog\ProductSalePriceStatus;
use App\Support\Admin\AdminPermission;
use App\Support\Storefront\Csrf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use RuntimeException;

/**
 * B9 — Sản phẩm admin. Port CI3 admin/Product.
 */
class ProductController extends Controller
{
    public function __construct(
        private readonly ProductAdminService $products,
        private readonly ProductDescriptionService $productDescriptions,
        private readonly ProductSalePriceService $salePrices,
        private readonly VariantCostPriceHistoryService $variantCostHistory,
    ) {}

    public function generateDescription(GenerateProductDescriptionRequest $request): JsonResponse
    {
        $product = null;
        $productId = (int) $request->input('product_id', 0);
        if ($productId > 0) {
            $product = Product::query()->find($productId);
            if (! $product) {
                return response()->json(array_merge([
                    'ok' => false,
                    'message' => 'Không tìm thấy sản phẩm.',
                ], Csrf::jsonMeta()), 404);
            }
        }

        $input = $request->validated();
        $input['image_upload'] = $request->file('image');
        $input['gallery_uploads'] = $request->file('list_image', []);

        $result = $this->productDescriptions->generate($input, $product);

        $status = $result['ok'] ? 200 : ($result['error'] === 'rate_limited' ? 429 : 422);

        return response()->json(array_merge([
            'ok' => $result['ok'],
            'html' => $result['html'],
            'message' => $result['message'],
            'error' => $result['error'],
        ], Csrf::jsonMeta()), $status);
    }

    public function index(Request $request, int $offset = 0): View
    {
        return $this->renderIndex($request, $offset);
    }

    public function handlePath(Request $request, string $path = ''): View|RedirectResponse|JsonResponse|Response
    {
        $parts = explode('/', trim($path, '/'));
        $action = strtolower($parts[0] ?? '');

        return match ($action) {
            '', 'index' => $this->renderIndex($request, (int) ($parts[1] ?? 0)),
            'add' => $request->isMethod('post')
                ? $this->store(app(StoreProductRequest::class))
                : $this->create(),
            'edit' => $this->editFlow($request, (int) ($parts[1] ?? 0)),
            'del' => $this->destroy($request),
            'bulk_del' => $this->bulkDestroy($request),
            'approve-price' => $this->approvePrice($request, (int) ($parts[1] ?? 0)),
            'reject-price' => $this->rejectPrice($request, (int) ($parts[1] ?? 0)),
            'variant-cost-history' => $this->variantCostHistory($request, (int) ($parts[1] ?? 0)),
            default => abort(404),
        };
    }

    public function create(): View|RedirectResponse
    {
        if (! AdminPermission::can(Auth::guard('admin')->user(), 'product.catalog_write')) {
            return redirect()->route('admin.product-submissions.index')
                ->with('message_fail', 'Nhân viên vui lòng tạo sản phẩm qua mục Đề xuất sản phẩm.');
        }

        return view('admin.products.form', [
            'product' => null,
            'variants' => [],
            'catalog' => $this->products->catalogTree(),
            'colors' => $this->products->colors(),
            'sizes' => $this->products->sizes(),
            'admin_header_title' => 'Thêm sản phẩm',
            'variantSalePriceEnabled' => \App\Services\Catalog\UnifiedProductPricingService::variantSaleColumnReady(),
        ]);
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        if (! AdminPermission::can(Auth::guard('admin')->user(), 'product.catalog_write')) {
            return redirect()->route('admin.product-submissions.index')
                ->with('message_fail', 'Không có quyền thêm sản phẩm kèm giá tại đây.');
        }

        try {
            $gallery = $request->file('list_image', []);
            $admin = Auth::guard('admin')->user();
            $created = $this->products->create(
                $request->validated(),
                $request->file('image'),
                is_array($gallery) ? $gallery : [],
                (int) Auth::guard('admin')->id(),
                AdminPermission::can($admin, 'product.price')
            );
        } catch (RuntimeException $e) {
            return redirect()->to(url('admin/products/add'))
                ->with('message_fail', 'Không tải được ảnh đại diện. ' . $e->getMessage())
                ->withInput();
        }

        $warning = $created['warning'];

        return redirect()->to(url('admin/products'))->with(
            'message_success',
            'Sản phẩm đã tạo thành công. Tồn kho hiện tại = 0. Hãy tạo phiếu nhập để cập nhật số lượng thực tế.' . $warning
        );
    }

    private function editFlow(Request $request, int $id): View|RedirectResponse
    {
        $product = Product::query()->find($id);
        if (! $product) {
            return redirect()->to(url('admin/products'))->with('message_fail', 'Không tồn tại sản phẩm này');
        }
        if ($request->isMethod('post')) {
            if (! AdminPermission::can(Auth::guard('admin')->user(), 'product.catalog_write')) {
                return redirect()->route('admin.product-submissions.index')
                    ->with('message_fail', 'Không có quyền chỉnh sửa giá tại catalog cũ.');
            }

            return $this->update(app(UpdateProductRequest::class), $product);
        }

        if (! AdminPermission::can(Auth::guard('admin')->user(), 'product.catalog_write')) {
            return redirect()->route('admin.product-submissions.index')
                ->with('message_fail', 'Chỉ Admin được chỉnh sửa sản phẩm (giá) tại catalog.');
        }

        $extraColors = $product->color ? explode(',', (string) $product->color) : [];
        $extraSizes = $product->size ? explode(',', (string) $product->size) : [];

        $variants = $product->variants()->orderBy('color_name')->orderBy('size_name')->get();

        return view('admin.products.form', [
            'product' => $product,
            'variants' => $variants,
            'catalog' => $this->products->catalogTree(),
            'colors' => $this->products->colors($extraColors),
            'sizes' => $this->products->sizes($extraSizes),
            'admin_header_title' => 'Chỉnh sửa sản phẩm',
            'variantCostHistoryEnabled' => VariantCostPriceHistoryService::tableReady(),
            'variantCostHistoryIds' => $this->variantCostHistory->variantIdsWithHistory(
                $variants->pluck('id')->map(static fn ($id) => (int) $id)->all()
            ),
            'variantSalePriceEnabled' => \App\Services\Catalog\UnifiedProductPricingService::variantSaleColumnReady(),
        ]);
    }

    public function variantCostHistory(Request $request, int $variantId): JsonResponse
    {
        if (! $request->isMethod('get')) {
            abort(405);
        }

        $admin = Auth::guard('admin')->user();
        if (! AdminPermission::can($admin, 'product.manage')) {
            return response()->json(array_merge([
                'ok' => false,
                'message' => 'Không có quyền xem lịch sử giá vốn.',
            ], Csrf::jsonMeta()), 403);
        }

        $variant = ProductVariant::query()->find($variantId);
        if (! $variant) {
            return response()->json(array_merge([
                'ok' => false,
                'message' => 'Không tìm thấy biến thể.',
            ], Csrf::jsonMeta()), 404);
        }

        $rows = $this->variantCostHistory->listForVariant($variantId);
        $current = round((float) $variant->cost_price, 2);

        $entries = $rows->values()->map(static function ($row, int $index) use ($current) {
            $new = round((float) $row->new_cost_price, 2);

            return [
                'old_cost_price' => (float) $row->old_cost_price,
                'new_cost_price' => $new,
                'is_current' => $index === 0 && abs($new - $current) < 0.005,
                'changed_at' => $row->created_at?->format('d/m/Y H:i') ?? '—',
                'changed_by' => (string) ($row->admin?->name ?? '—'),
            ];
        })->all();

        return response()->json(array_merge([
            'ok' => true,
            'variant_id' => $variantId,
            'sku' => (string) $variant->sku,
            'current_cost_price' => $current,
            'entries' => $entries,
        ], Csrf::jsonMeta()));
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        try {
            $gallery = $request->file('list_image', []);
            $admin = Auth::guard('admin')->user();
            $warning = $this->products->update(
                $product,
                $request->validated(),
                $request->file('image'),
                is_array($gallery) ? $gallery : [],
                (int) Auth::guard('admin')->id(),
                AdminPermission::can($admin, 'product.price')
            );
        } catch (RuntimeException $e) {
            return redirect()->to(url('admin/products/edit/' . $product->id))
                ->with('message_fail', $e->getMessage())
                ->withInput();
        }

        return redirect()->to(url('admin/products'))
            ->with('message_success', 'Cập nhật sản phẩm thành công!' . $warning);
    }

    public function destroy(Request $request): JsonResponse|Response
    {
        if (! $request->ajax() && ! $request->isMethod('post')) {
            abort(404);
        }
        if (! $request->isMethod('post')) {
            abort(404);
        }

        $admin = Auth::guard('admin')->user();
        $ok = false;
        $message = 'Không xóa được sản phẩm.';
        if (AdminPermission::can($admin, 'product.delete_single')) {
            $id = (int) $request->input('id');
            if ($id > 0 && $this->products->hasOrderItems($id)) {
                $message = 'Không xóa được sản phẩm đã có trong đơn hàng. Hãy ẩn sản phẩm để giữ nguyên đơn cũ.';
            } else {
                $ok = $id > 0 && $this->products->deleteByIds([$id]) > 0;
                $message = $ok ? 'Xóa sản phẩm thành công!' : 'Không xóa được sản phẩm.';
            }
        }

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(array_merge([
                'ok' => $ok,
                'status' => $ok ? 'success' : 'failer',
                'message' => $message,
            ], Csrf::jsonMeta()));
        }

        return response($ok ? 'success' : 'failer');
    }

    public function bulkDestroy(Request $request): RedirectResponse|Response
    {
        if (! $request->isMethod('post')) {
            abort(404);
        }
        $admin = Auth::guard('admin')->user();
        $ajax = $request->ajax() || $request->wantsJson();
        if (! AdminPermission::can($admin, 'product.bulk_delete')) {
            if ($ajax) {
                return response('failer');
            }

            return redirect()->to(url('admin/products'))
                ->with('message_fail', 'Tài khoản nhân viên (MOD) không có quyền xóa hàng loạt sản phẩm!');
        }

        $checkbox = $request->input('checkbox', []);
        if (! is_array($checkbox) || $checkbox === []) {
            if ($ajax) {
                return response('failer');
            }

            return redirect()->to(url('admin/products'))->with('message_fail', 'Không có sản phẩm nào được chọn');
        }

        $deleted = $this->products->deleteByIds($checkbox);
        if ($ajax) {
            return response($deleted > 0 ? 'success' : 'failer');
        }

        $selected = count(array_filter(array_map('intval', $checkbox)));
        if ($deleted > 0) {
            $msg = 'Xóa ' . $deleted . ' sản phẩm thành công';
            if ($deleted < $selected) {
                $msg .= ' (' . ($selected - $deleted) . ' sản phẩm không xóa được)';
            }

            return redirect()->to(url('admin/products'))->with('message_success', $msg);
        }

        return redirect()->to(url('admin/products'))
            ->with('message_fail', 'Không xóa được sản phẩm đã chọn. Sản phẩm đã có trong đơn hàng thì chỉ được ẩn, không xóa.');
    }

    public function approvePrice(Request $request, int $id): RedirectResponse
    {
        if (! $request->isMethod('post')) {
            abort(404);
        }
        if (! AdminPermission::can(Auth::guard('admin')->user(), 'product.price')) {
            return redirect()->to(url('admin/products'))->with('message_fail', 'Bạn không có quyền duyệt giá.');
        }
        $product = Product::query()->find($id);
        if (! $product) {
            return redirect()->to(url('admin/products'))->with('message_fail', 'Không tìm thấy sản phẩm.');
        }
        $result = $this->salePrices->approve($product, (int) Auth::guard('admin')->id(), (string) $request->input('note', ''));
        $key = $result['ok'] ? 'message_success' : 'message_fail';

        return redirect()->to(url('admin/products/edit/' . $id))->with($key, $result['message']);
    }

    public function rejectPrice(Request $request, int $id): RedirectResponse
    {
        if (! $request->isMethod('post')) {
            abort(404);
        }
        if (! AdminPermission::can(Auth::guard('admin')->user(), 'product.price')) {
            return redirect()->to(url('admin/products'))->with('message_fail', 'Bạn không có quyền từ chối giá.');
        }
        $product = Product::query()->find($id);
        if (! $product) {
            return redirect()->to(url('admin/products'))->with('message_fail', 'Không tìm thấy sản phẩm.');
        }
        $result = $this->salePrices->reject($product, (int) Auth::guard('admin')->id(), (string) $request->input('note', ''));
        $key = $result['ok'] ? 'message_success' : 'message_fail';

        return redirect()->to(url('admin/products/edit/' . $id))->with($key, $result['message']);
    }

    private function renderIndex(Request $request, int $offset): View
    {
        $status = (string) $request->query('status', '');
        if (! in_array($status, ['0', '1'], true)) {
            $status = '';
        }
        $sort = strtolower((string) $request->query('sort', 'id'));
        if (! in_array($sort, ProductAdminService::SORT_COLUMNS, true)) {
            $sort = 'id';
        }
        $dir = strtolower((string) $request->query('dir', ''));
        if (! in_array($dir, ['asc', 'desc'], true)) {
            $dir = $sort === 'id' ? 'desc' : 'asc';
        }
        $filters = [
            'name' => (string) $request->query('name', ''),
            'catalog_id' => (string) $request->query('catalog_id', ''),
            'status' => $status,
            'sort' => $sort,
            'dir' => $dir,
        ];
        $page = $this->products->list($filters, $offset);
        $admin = Auth::guard('admin')->user();

        return view('admin.products.index', [
            'page' => $page,
            'filters' => $filters,
            'catalog' => $this->products->catalogTree(),
            'canDelete' => AdminPermission::can($admin, 'product.delete_single'),
            'canBulkDelete' => AdminPermission::can($admin, 'product.bulk_delete'),
            'admin_header_title' => 'Quản lý sản phẩm',
        ]);
    }
}
