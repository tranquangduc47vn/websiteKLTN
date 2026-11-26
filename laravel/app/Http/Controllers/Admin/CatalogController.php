<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCatalogRequest;
use App\Http\Requests\Admin\UpdateCatalogRequest;
use App\Models\Catalog;
use App\Support\Admin\AdminPermission;
use App\Support\Admin\CatalogTreePresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * B9 — Danh mục admin. Port CI3 admin/Catalog.
 */
class CatalogController extends Controller
{
    public function index(Request $request): View
    {
        $allRows = Catalog::query()->orderBy('sort_order')->orderBy('id')->get();
        $all = CatalogTreePresenter::scopeProductCatalog($allRows);
        $q = trim((string) $request->query('q', ''));
        $parentFilter = (int) $request->query('parent', 0);

        $forest = CatalogTreePresenter::forest($all);
        if ($parentFilter > 0) {
            $forest = CatalogTreePresenter::filterByParent($forest, $parentFilter);
        }
        if ($q !== '') {
            $forest = CatalogTreePresenter::filterBySearch($forest, $q);
        }

        $productCounts = DB::table('products')
            ->select('category_id', DB::raw('COUNT(*) as aggregate'))
            ->groupBy('category_id')
            ->pluck('aggregate', 'category_id');

        $childCounts = DB::table('categories')
            ->select('parent_id', DB::raw('COUNT(*) as aggregate'))
            ->whereNotNull('parent_id')
            ->where('parent_id', '>', 0)
            ->groupBy('parent_id')
            ->pluck('aggregate', 'parent_id');

        return view('admin.catalog.index', [
            'tree' => $forest,
            'allCatalogs' => $all,
            'search' => $q,
            'parentFilter' => $parentFilter,
            'parentFilterOptions' => CatalogTreePresenter::filterParentOptions($all),
            'totalCount' => $all->count(),
            'productCounts' => $productCounts,
            'childCounts' => $childCounts,
            'canDelete' => AdminPermission::can(Auth::guard('admin')->user(), 'catalog.delete'),
            'admin_header_title' => 'Quản lý danh mục',
        ]);
    }

    public function handlePath(Request $request, string $path = ''): View|RedirectResponse
    {
        $parts = explode('/', trim($path, '/'));
        $action = strtolower($parts[0] ?? '');

        return match ($action) {
            '', 'index' => $this->index($request),
            'add' => $request->isMethod('post')
                ? $this->store(app(StoreCatalogRequest::class))
                : $this->create($request),
            'edit' => $this->editFlow($request, (int) ($parts[1] ?? 0)),
            'del' => $this->destroy($request, (int) ($parts[1] ?? 0)),
            default => abort(404),
        };
    }

    public function create(Request $request): View
    {
        $presetParent = (int) $request->query('parent_id', CatalogTreePresenter::FASHION_ROOT_ID);
        if ($presetParent <= 0) {
            $presetParent = CatalogTreePresenter::FASHION_ROOT_ID;
        }

        return view('admin.catalog.form', [
            'catalog' => null,
            'parentOptions' => $this->parentChoices(),
            'presetParentId' => $presetParent,
            'admin_header_title' => 'Thêm danh mục',
        ]);
    }

    public function store(StoreCatalogRequest $request): RedirectResponse
    {
        $parentId = (int) $request->input('parent_id', 0);
        if ($parentId <= 0) {
            $parentId = CatalogTreePresenter::FASHION_ROOT_ID;
        }
        $all = Catalog::query()->get();
        if (! CatalogTreePresenter::isInProductCatalog($parentId, $all)) {
            return redirect()->to(url('admin/catalog/add'))
                ->with('message_fail', 'Chỉ được thêm danh mục trong nhánh Thời trang.')
                ->withInput();
        }

        Catalog::query()->create([
            'name' => $request->string('name')->toString(),
            'description' => $request->input('description') ?: null,
            'parent_id' => $parentId,
            'sort_order' => (int) $request->input('sort_order', 1),
        ]);

        return redirect()->to(url('admin/catalog'))->with('message_success', 'Thêm danh mục thành công');
    }

    private function editFlow(Request $request, int $id): View|RedirectResponse
    {
        $catalog = Catalog::query()->find($id);
        if (! $catalog) {
            return redirect()->to(url('admin/catalog'))->with('message_fail', 'Danh mục không tồn tại');
        }
        $all = Catalog::query()->get();
        if (! CatalogTreePresenter::isInProductCatalog((int) $catalog->id, $all)) {
            return redirect()->to(url('admin/catalog'))
                ->with('message_fail', 'Danh mục menu (Bán chạy, Tin tức, …) không quản lý tại đây.');
        }
        if ($request->isMethod('post')) {
            return $this->update(app(UpdateCatalogRequest::class), $catalog);
        }

        return view('admin.catalog.form', [
            'catalog' => $catalog,
            'parentOptions' => $this->parentChoices($catalog->id),
            'presetParentId' => 0,
            'admin_header_title' => 'Sửa danh mục',
        ]);
    }

    public function update(UpdateCatalogRequest $request, Catalog $catalog): RedirectResponse
    {
        $parentId = (int) $request->input('parent_id', 0);
        $all = Catalog::query()->get();
        if ((int) $catalog->id === CatalogTreePresenter::FASHION_ROOT_ID) {
            $parentId = 0;
        } elseif ($parentId <= 0) {
            $parentId = CatalogTreePresenter::FASHION_ROOT_ID;
        }
        if (! CatalogTreePresenter::isInProductCatalog($parentId, $all) && $parentId > 0) {
            return redirect()->to(url('admin/catalog/edit/' . $catalog->id))
                ->with('message_fail', 'Danh mục cha phải thuộc nhánh Thời trang.')
                ->withInput();
        }
        if ($parentId === (int) $catalog->id || CatalogTreePresenter::isDescendant((int) $catalog->id, $parentId, CatalogTreePresenter::scopeProductCatalog($all))) {
            return redirect()->to(url('admin/catalog/edit/' . $catalog->id))
                ->with('message_fail', 'Không thể chọn chính danh mục này hoặc danh mục con làm danh mục cha.')
                ->withInput();
        }

        $catalog->update([
            'name' => $request->string('name')->toString(),
            'description' => $request->input('description') ?: null,
            'parent_id' => $parentId > 0 ? $parentId : null,
            'sort_order' => (int) $request->input('sort_order', $catalog->sort_order),
        ]);

        return redirect()->to(url('admin/catalog'))->with('message_success', 'Thay đổi danh mục thành công');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        if (! $request->isMethod('post')) {
            abort(404);
        }
        if (! AdminPermission::can(Auth::guard('admin')->user(), 'catalog.delete')) {
            return redirect()->to(url('admin/catalog'))
                ->with('message_fail', 'Bạn không có đủ quyền hạn để xóa danh mục sản phẩm!');
        }
        $catalog = Catalog::query()->find($id);
        if (! $catalog) {
            return redirect()->to(url('admin/catalog'))->with('message_fail', 'Danh mục không tồn tại');
        }
        $all = Catalog::query()->get();
        if (! CatalogTreePresenter::isInProductCatalog($id, $all)) {
            return redirect()->to(url('admin/catalog'))
                ->with('message_fail', 'Không thể xóa danh mục menu tại đây.');
        }
        if ($id === CatalogTreePresenter::FASHION_ROOT_ID) {
            return redirect()->to(url('admin/catalog'))
                ->with('message_fail', 'Không thể xóa danh mục gốc Thời trang.');
        }
        $productCount = (int) DB::table('products')->where('category_id', $id)->count();
        if ($productCount > 0) {
            return redirect()->to(url('admin/catalog'))
                ->with('message_fail', 'Không thể xóa danh mục «' . $catalog->name . '» vì đang có ' . $productCount . ' sản phẩm. Hãy chuyển hoặc gỡ sản phẩm trước.');
        }
        Catalog::query()->where('parent_id', $id)->update(['parent_id' => $catalog->parent_id]);
        $catalog->delete();

        return redirect()->to(url('admin/catalog'))->with('message_success', 'Xóa danh mục thành công');
    }

    /** @return list<array{value: int, label: string, depth: int}> */
    private function parentChoices(?int $excludeId = null): array
    {
        $all = CatalogTreePresenter::scopeProductCatalog(
            Catalog::query()->orderBy('sort_order')->orderBy('id')->get()
        );

        return CatalogTreePresenter::parentSelectOptions($all, $excludeId);
    }
}
