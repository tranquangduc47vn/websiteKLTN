<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SubmissionProductRequest;
use App\Models\Product;
use App\Services\Catalog\ProductSubmissionService;
use App\Services\ProductAdminService;
use App\Support\Admin\AdminPermission;
use App\Support\Catalog\ProductSubmissionStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use RuntimeException;

class ProductSubmissionController extends Controller
{
    public function __construct(
        private readonly ProductSubmissionService $submissions,
        private readonly ProductAdminService $products,
    ) {}

    public function index(Request $request, int $offset = 0): View|RedirectResponse
    {
        if (! $this->submissions->workflowReady()) {
            return redirect()->route('admin.home')
                ->with('message_fail', 'Workflow đề xuất chưa sẵn sàng trên database.');
        }

        $admin = Auth::guard('admin')->user();
        $adminId = (int) Auth::guard('admin')->id();
        $canReview = AdminPermission::can($admin, 'product.review');
        $queue = (string) $request->query('queue', 'mine');
        if ($queue === 'review' && ! $canReview) {
            return redirect()->route('admin.product-submissions.index')
                ->with('message_fail', 'Chỉ Admin được duyệt nội dung đề xuất.');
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
                $filters['tab'] = ProductSubmissionStatus::PENDING;
            }
            $page = $this->submissions->listForReview($filters, $offset);
            $statusTabs = array_merge(
                ['all' => 'Tất cả'],
                array_combine(
                    ProductSubmissionStatus::all(),
                    array_map(fn ($s) => ProductSubmissionStatus::label($s), ProductSubmissionStatus::all())
                )
            );
        } else {
            $page = $this->submissions->listForSubmitter($adminId, $filters, $offset);
            $statusTabs = ProductSubmissionStatus::all();
        }

        return view('admin.product-submissions.index', [
            'page' => $page,
            'filters' => $filters,
            'tabs' => $statusTabs,
            'queue' => $queue,
            'canReview' => $canReview,
            'canSubmit' => AdminPermission::can($admin, 'product.submit'),
            'admin_header_title' => 'Đề xuất sản phẩm',
        ]);
    }

    public function create(): View|RedirectResponse
    {
        if (! $this->submissions->workflowReady()) {
            return redirect()->route('admin.home')
                ->with('message_fail', 'Workflow đề xuất chưa sẵn sàng trên database.');
        }

        return view('admin.product-submissions.form', [
            'product' => null,
            'variants' => [],
            'catalog' => $this->products->catalogTree(),
            'colors' => $this->products->colors(),
            'sizes' => $this->products->sizes(),
            'admin_header_title' => 'Tạo đề xuất sản phẩm',
            'readOnly' => false,
        ]);
    }

    public function store(SubmissionProductRequest $request): RedirectResponse
    {
        $adminId = (int) Auth::guard('admin')->id();
        $gallery = $request->file('list_image', []);

        try {
            $product = $this->submissions->createDraft(
                $request->validated(),
                $request->file('image'),
                is_array($gallery) ? $gallery : [],
                $adminId
            );
        } catch (RuntimeException $e) {
            return redirect()->route('admin.product-submissions.create')
                ->with('message_fail', $e->getMessage())
                ->withInput();
        }

        if ($request->input('intent') === 'submit') {
            $result = $this->submissions->submit($product, $adminId);
            $key = $result['ok'] ? 'message_success' : 'message_fail';

            return redirect()->route('admin.product-submissions.index')
                ->with($key, $result['message']);
        }

        return redirect()->route('admin.product-submissions.edit', $product->id)
            ->with('message_success', 'Đã lưu bản nháp.');
    }

    public function edit(int $id): View|RedirectResponse
    {
        $product = Product::query()->find($id);
        if (! $product) {
            return redirect()->route('admin.product-submissions.index')
                ->with('message_fail', 'Không tìm thấy sản phẩm.');
        }

        $adminId = (int) Auth::guard('admin')->id();
        try {
            $this->submissions->assertSubmitterCanEdit($product, $adminId);
        } catch (RuntimeException $e) {
            return redirect()->route('admin.product-submissions.show', $id)
                ->with('message_fail', $e->getMessage());
        }

        $variants = $product->variants()->orderBy('color_name')->orderBy('size_name')->get();

        return view('admin.product-submissions.form', [
            'product' => $product,
            'variants' => $variants,
            'catalog' => $this->products->catalogTree(),
            'colors' => $this->products->colors($product->colorList()),
            'sizes' => $this->products->sizes($product->sizeList()),
            'admin_header_title' => 'Chỉnh sửa đề xuất',
            'readOnly' => false,
        ]);
    }

    public function update(SubmissionProductRequest $request, int $id): RedirectResponse
    {
        $product = Product::query()->find($id);
        if (! $product) {
            return redirect()->route('admin.product-submissions.index')
                ->with('message_fail', 'Không tìm thấy sản phẩm.');
        }

        $adminId = (int) Auth::guard('admin')->id();
        $gallery = $request->file('list_image', []);

        try {
            $product = $this->submissions->updateDraft(
                $product,
                $request->validated(),
                $request->file('image'),
                is_array($gallery) ? $gallery : [],
                $adminId
            );
        } catch (RuntimeException $e) {
            return redirect()->route('admin.product-submissions.edit', $id)
                ->with('message_fail', $e->getMessage())
                ->withInput();
        }

        if ($request->input('intent') === 'submit') {
            $result = $this->submissions->submit($product, $adminId);
            $key = $result['ok'] ? 'message_success' : 'message_fail';

            return redirect()->route('admin.product-submissions.index')
                ->with($key, $result['message']);
        }

        return redirect()->route('admin.product-submissions.edit', $id)
            ->with('message_success', 'Đã lưu bản nháp.');
    }

    public function submit(Request $request, int $id): RedirectResponse
    {
        if (! $request->isMethod('post')) {
            abort(404);
        }

        $product = Product::query()->find($id);
        if (! $product) {
            return redirect()->route('admin.product-submissions.index')
                ->with('message_fail', 'Không tìm thấy sản phẩm.');
        }

        $result = $this->submissions->submit($product, (int) Auth::guard('admin')->id());
        $key = $result['ok'] ? 'message_success' : 'message_fail';

        return redirect()->route('admin.product-submissions.show', $id)->with($key, $result['message']);
    }

    public function show(int $id): View|RedirectResponse
    {
        $product = Product::query()->with(['variants', 'images'])->find($id);
        if (! $product) {
            return redirect()->route('admin.product-submissions.index')
                ->with('message_fail', 'Không tìm thấy sản phẩm.');
        }

        $adminId = (int) Auth::guard('admin')->id();
        if (! $this->submissions->isOwner($product, $adminId)) {
            return redirect()->route('admin.product-submissions.index')
                ->with('message_fail', 'Bạn không có quyền xem đề xuất này.');
        }

        return view('admin.product-submissions.show', [
            'product' => $product,
            'history' => $this->submissions->workflowReady()
                ? $this->submissions->historyForProduct($id)
                : collect(),
            'admin_header_title' => 'Chi tiết đề xuất',
            'canEdit' => in_array((string) $product->submission_status, ProductSubmissionService::editableBySubmitterStatuses(), true),
        ]);
    }
}