<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RejectSubmissionRequest;
use App\Http\Requests\Admin\VariantExpansionRequest;
use App\Models\Product;
use App\Models\ProductVariantExpansion;
use App\Services\Catalog\ProductVariantExpansionService;
use App\Services\ProductAdminService;
use App\Support\Admin\AdminPermission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use RuntimeException;

class ProductVariantExpansionController extends Controller
{
    public function __construct(
        private readonly ProductVariantExpansionService $expansions,
        private readonly ProductAdminService $products,
    ) {}

    public function index(Request $request, int $offset = 0): View|RedirectResponse
    {
        if (! $this->expansions->workflowReady()) {
            return redirect()->route('admin.home')
                ->with('message_fail', 'Chức năng bổ sung biến thể chưa sẵn sàng — chạy migration.');
        }

        $admin = Auth::guard('admin')->user();
        $adminId = (int) Auth::guard('admin')->id();
        $canReview = AdminPermission::can($admin, 'product.review');
        $queue = (string) $request->query('queue', 'mine');
        if ($queue === 'review' && ! $canReview) {
            return redirect()->route('admin.product-submissions.expand.index')
                ->with('message_fail', 'Chỉ Admin được duyệt đề xuất bổ sung biến thể.');
        }
        if ($queue !== 'review') {
            $queue = 'mine';
        }

        $filters = [
            'name' => (string) $request->query('name', ''),
            'tab' => (string) $request->query('tab', ''),
        ];

        if ($queue === 'review') {
            if ($filters['tab'] === '') {
                $filters['tab'] = ProductVariantExpansion::STATUS_PENDING;
            }
            $page = $this->expansions->listForReview($filters, $offset);
            $statusTabs = array_merge(
                ['all' => 'Tất cả'],
                array_combine(
                    $this->expansions->statuses(),
                    array_map(fn ($s) => ProductVariantExpansion::statusLabel($s), $this->expansions->statuses())
                )
            );
        } else {
            $page = $this->expansions->listForSubmitter($adminId, $filters, $offset);
            $statusTabs = $this->expansions->statuses();
        }

        return view('admin.product-variant-expansions.index', [
            'page' => $page,
            'filters' => $filters,
            'tabs' => $statusTabs,
            'queue' => $queue,
            'canReview' => $canReview,
            'canSubmit' => AdminPermission::can($admin, 'product.submit'),
            'admin_header_title' => 'Bổ sung biến thể',
        ]);
    }

    public function pick(Request $request, int $offset = 0): View|RedirectResponse
    {
        if (! $this->expansions->workflowReady()) {
            return redirect()->route('admin.home')
                ->with('message_fail', 'Chức năng bổ sung biến thể chưa sẵn sàng — chạy migration.');
        }

        $name = (string) $request->query('name', '');
        $page = $this->expansions->searchEligibleProducts($name, $offset);

        return view('admin.product-variant-expansions.pick', [
            'page' => $page,
            'filters' => ['name' => $name],
            'admin_header_title' => 'Chọn sản phẩm để bổ sung biến thể',
        ]);
    }

    public function create(int $productId): View|RedirectResponse
    {
        if (! $this->expansions->workflowReady()) {
            return redirect()->route('admin.home')
                ->with('message_fail', 'Chức năng bổ sung biến thể chưa sẵn sàng — chạy migration.');
        }

        $product = Product::query()->with(['variants', 'catalog'])->find($productId);
        if (! $product) {
            return redirect()->route('admin.product-submissions.expand.pick')
                ->with('message_fail', 'Không tìm thấy sản phẩm.');
        }

        try {
            $this->expansions->assertProductEligible($product);
        } catch (RuntimeException $e) {
            return redirect()->route('admin.product-submissions.expand.pick')
                ->with('message_fail', $e->getMessage());
        }

        $existingMap = [];
        foreach ($product->variants as $v) {
            if ((string) $v->status !== \App\Models\ProductVariant::STATUS_ACTIVE) {
                continue;
            }
            $c = (string) $v->color_name;
            $s = (string) $v->size_name;
            if ($c === '') {
                continue;
            }
            $existingMap[$c] ??= [];
            if ($s !== '' && ! in_array($s, $existingMap[$c], true)) {
                $existingMap[$c][] = $s;
            }
        }

        $excludePairs = [];
        foreach ($this->expansions->existingActivePairKeys($productId) as $key => $_) {
            [$c, $s] = explode('||', $key, 2);
            $excludePairs[] = ['color' => $c, 'size' => $s];
        }

        return view('admin.product-variant-expansions.form', [
            'product' => $product,
            'existingMap' => $existingMap,
            'excludePairs' => $excludePairs,
            'colors' => $this->products->colors($product->colorList()),
            'sizes' => $this->products->sizes($product->sizeList()),
            'admin_header_title' => 'Bổ sung biến thể: ' . $product->name,
        ]);
    }

    public function store(VariantExpansionRequest $request, int $productId): RedirectResponse
    {
        $adminId = (int) Auth::guard('admin')->id();
        $colorSizes = is_array($request->input('color_sizes')) ? $request->input('color_sizes') : [];

        try {
            $expansion = $this->expansions->create(
                $productId,
                $colorSizes,
                (string) $request->input('common_cost_price'),
                $adminId
            );
        } catch (RuntimeException $e) {
            return redirect()->route('admin.product-submissions.expand.create', $productId)
                ->with('message_fail', $e->getMessage())
                ->withInput();
        }

        return redirect()->route('admin.product-submissions.expand.show', $expansion->id)
            ->with('message_success', 'Đã gửi đề xuất bổ sung biến thể chờ Admin duyệt.');
    }

    public function show(int $id): View|RedirectResponse
    {
        $expansion = ProductVariantExpansion::query()->with(['product.catalog', 'creator'])->find($id);
        if (! $expansion) {
            return redirect()->route('admin.product-submissions.expand.index')
                ->with('message_fail', 'Không tìm thấy đề xuất.');
        }

        $adminId = (int) Auth::guard('admin')->id();
        $admin = Auth::guard('admin')->user();
        $canReview = AdminPermission::can($admin, 'product.review');
        if (! $canReview && (int) ($expansion->created_by ?? 0) !== $adminId) {
            abort(403);
        }

        $pairCount = $this->expansions->pairCountFromColorSizes(is_array($expansion->color_sizes) ? $expansion->color_sizes : []);

        return view('admin.product-variant-expansions.show', [
            'expansion' => $expansion,
            'product' => $expansion->product,
            'pairCount' => $pairCount,
            'admin_header_title' => 'Đề xuất bổ sung #' . $expansion->id,
        ]);
    }

    public function reviewShow(int $id): View|RedirectResponse
    {
        $expansion = ProductVariantExpansion::query()->with(['product.variants', 'product.catalog', 'creator'])->find($id);
        if (! $expansion) {
            return redirect()->route('admin.product-submissions.expand.index', ['queue' => 'review'])
                ->with('message_fail', 'Không tìm thấy đề xuất.');
        }

        $existingMap = [];
        if ($expansion->product) {
            foreach ($expansion->product->variants as $v) {
                if ((string) $v->status !== \App\Models\ProductVariant::STATUS_ACTIVE) {
                    continue;
                }
                $c = (string) $v->color_name;
                $s = (string) $v->size_name;
                $existingMap[$c] ??= [];
                if ($s !== '' && ! in_array($s, $existingMap[$c], true)) {
                    $existingMap[$c][] = $s;
                }
            }
        }

        $pairCount = $this->expansions->pairCountFromColorSizes(is_array($expansion->color_sizes) ? $expansion->color_sizes : []);

        return view('admin.product-variant-expansions.review-show', [
            'expansion' => $expansion,
            'product' => $expansion->product,
            'existingMap' => $existingMap,
            'pairCount' => $pairCount,
            'canDecide' => (string) $expansion->status === ProductVariantExpansion::STATUS_PENDING,
            'admin_header_title' => 'Duyệt bổ sung biến thể',
        ]);
    }

    public function approve(Request $request, int $id): RedirectResponse
    {
        $expansion = ProductVariantExpansion::query()->find($id);
        if (! $expansion) {
            return redirect()->route('admin.product-submissions.expand.index', ['queue' => 'review'])
                ->with('message_fail', 'Không tìm thấy đề xuất.');
        }

        $result = $this->expansions->approve($expansion, (int) Auth::guard('admin')->id());
        $key = $result['ok'] ? 'message_success' : 'message_fail';

        return redirect()->route('admin.product-submissions.expand.review.show', $id)->with($key, $result['message']);
    }

    public function reject(RejectSubmissionRequest $request, int $id): RedirectResponse
    {
        $expansion = ProductVariantExpansion::query()->find($id);
        if (! $expansion) {
            return redirect()->route('admin.product-submissions.expand.index', ['queue' => 'review'])
                ->with('message_fail', 'Không tìm thấy đề xuất.');
        }

        $result = $this->expansions->reject(
            $expansion,
            (int) Auth::guard('admin')->id(),
            (string) $request->validated('rejection_reason')
        );
        $key = $result['ok'] ? 'message_success' : 'message_fail';

        return redirect()->route('admin.product-submissions.expand.review.show', $id)->with($key, $result['message']);
    }
}