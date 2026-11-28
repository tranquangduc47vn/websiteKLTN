<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RejectSubmissionRequest;
use App\Http\Requests\Admin\SubmissionProductRequest;
use App\Models\Product;
use App\Services\Catalog\ProductSubmissionService;
use App\Services\ProductAdminService;
use App\Support\Catalog\ProductSubmissionStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use RuntimeException;

class ProductSubmissionReviewController extends Controller
{
    public function __construct(
        private readonly ProductSubmissionService $submissions,
        private readonly ProductAdminService $products,
    ) {}

    public function index(Request $request, int $offset = 0): RedirectResponse
    {
        $params = ['queue' => 'review'];
        $tab = (string) $request->query('tab', '');
        if ($tab !== '') {
            $params['tab'] = $tab;
        }

        return redirect()->route('admin.product-submissions.index', $params);
    }

    public function show(int $id): View|RedirectResponse
    {
        $product = Product::query()->with(['variants', 'catalog', 'images'])->find($id);
        if (! $product) {
            return redirect()->route('admin.product-submissions.review.index')
                ->with('message_fail', 'Không tìm thấy sản phẩm.');
        }

        $creatorName = $product->created_by
            ? (string) (\App\Models\Admin::query()->find($product->created_by)?->name ?? '—')
            : '—';

        return view('admin.product-submissions.review-show', [
            'product' => $product,
            'creatorName' => $creatorName,
            'history' => $this->submissions->historyForProduct($id),
            'catalog' => $this->products->catalogTree(),
            'colors' => $this->products->colors($product->colorList()),
            'sizes' => $this->products->sizes($product->sizeList()),
            'variants' => $product->variants,
            'admin_header_title' => 'Kiểm duyệt: ' . $product->name,
            'canDecide' => (string) $product->submission_status === ProductSubmissionStatus::PENDING,
        ]);
    }

    public function update(SubmissionProductRequest $request, int $id): RedirectResponse
    {
        $product = Product::query()->find($id);
        if (! $product) {
            return redirect()->route('admin.product-submissions.review.index')
                ->with('message_fail', 'Không tìm thấy sản phẩm.');
        }

        $gallery = $request->file('list_image', []);
        try {
            $this->submissions->adminUpdateWhilePending(
                $product,
                $request->validated(),
                $request->file('image'),
                is_array($gallery) ? $gallery : [],
                (int) Auth::guard('admin')->id()
            );
        } catch (RuntimeException $e) {
            return redirect()->route('admin.product-submissions.review.show', $id)
                ->with('message_fail', $e->getMessage())
                ->withInput();
        }

        return redirect()->route('admin.product-submissions.review.show', $id)
            ->with('message_success', 'Đã cập nhật thông tin đề xuất.');
    }

    public function approve(Request $request, int $id): RedirectResponse
    {
        if (! $request->isMethod('post')) {
            abort(404);
        }

        $product = Product::query()->find($id);
        if (! $product) {
            return redirect()->route('admin.product-submissions.review.index')
                ->with('message_fail', 'Không tìm thấy sản phẩm.');
        }

        $result = $this->submissions->approveContent($product, (int) Auth::guard('admin')->id(), (string) $request->input('note', ''));
        $key = $result['ok'] ? 'message_success' : 'message_fail';

        return redirect()->route('admin.product-submissions.review.show', $id)->with($key, $result['message']);
    }

    public function reject(RejectSubmissionRequest $request, int $id): RedirectResponse
    {
        $product = Product::query()->find($id);
        if (! $product) {
            return redirect()->route('admin.product-submissions.review.index')
                ->with('message_fail', 'Không tìm thấy sản phẩm.');
        }

        $result = $this->submissions->rejectContent(
            $product,
            (int) Auth::guard('admin')->id(),
            (string) $request->validated('rejection_reason')
        );
        $key = $result['ok'] ? 'message_success' : 'message_fail';

        return redirect()->route('admin.product-submissions.review.show', $id)->with($key, $result['message']);
    }
}