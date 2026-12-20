<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InventoryReconciliation;
use App\Models\ProductVariant;
use App\Services\Inventory\InventoryReconciliationService;
use App\Support\Admin\AdminPermission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class InventoryReconciliationController extends Controller
{
    public function __construct(private readonly InventoryReconciliationService $reconciliation)
    {
    }

    public function index(): View|RedirectResponse
    {
        if ($denied = $this->denyCount()) {
            return $denied;
        }
        if (! $this->reconciliation->tablesReady()) {
            return redirect()->to(url('admin/inventory'))
                ->with('message_fail', 'Chưa có bảng đối soát tồn kho trên database này.');
        }

        $admin = Auth::guard('admin')->user();
        $rows = InventoryReconciliation::query()
            ->with(['counter', 'approver'])
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return view('admin.inventory.reconciliation-index', [
            'rows' => $rows,
            'canAdjust' => AdminPermission::can($admin, 'inventory.adjust'),
            'admin_header_title' => 'Đối soát tồn kho',
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        if ($denied = $this->denyCount()) {
            return $denied;
        }
        if (! $this->reconciliation->tablesReady()) {
            return redirect()->to(url('admin/inventory'))
                ->with('message_fail', 'Chưa có bảng đối soát tồn kho trên database này.');
        }

        $sku = trim((string) $request->query('sku', ''));
        $query = DB::table('product_variants')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('product_variants.status', ProductVariant::STATUS_ACTIVE)
            ->orderBy('products.name')
            ->orderBy('product_variants.sku')
            ->limit(80);
        if ($sku !== '') {
            $query->where('product_variants.sku', 'like', '%' . addcslashes($sku, '%_\\') . '%');
        }

        return view('admin.inventory.reconciliation-create', [
            'rows' => $query->get([
                'product_variants.id',
                'product_variants.sku',
                'product_variants.color_name',
                'product_variants.size_name',
                'product_variants.stock',
                'products.name as product_name',
            ]),
            'sku' => $sku,
            'admin_header_title' => 'Kiểm đếm tồn kho',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if ($denied = $this->denyCount()) {
            return $denied;
        }

        $variantIds = array_values((array) $request->input('variant_id', []));
        $counted = array_values((array) $request->input('counted_qty', []));
        $reasons = array_values((array) $request->input('reason', []));
        $lines = [];
        foreach ($variantIds as $i => $variantId) {
            $lines[] = [
                'variant_id' => (int) $variantId,
                'counted_qty' => (int) ($counted[$i] ?? -1),
                'reason' => (string) ($reasons[$i] ?? ''),
            ];
        }

        $result = $this->reconciliation->recordCount(
            $lines,
            (int) Auth::guard('admin')->id(),
            (string) $request->input('note', '')
        );

        if (empty($result['ok'])) {
            return redirect()->to(url('admin/inventory/reconciliation/create'))
                ->with('message_fail', $result['message'])
                ->withInput();
        }

        return redirect()->to(url('admin/inventory/reconciliation/' . (int) $result['id']))
            ->with('message_success', $result['message']);
    }

    public function show(int $id): View|RedirectResponse
    {
        if ($denied = $this->denyCount()) {
            return $denied;
        }

        $sheet = InventoryReconciliation::query()->with(['lines.variant.product', 'counter', 'approver'])->find($id);
        if (! $sheet) {
            return redirect()->to(url('admin/inventory/reconciliation'))
                ->with('message_fail', 'Phiếu đối soát không tồn tại.');
        }

        $admin = Auth::guard('admin')->user();

        return view('admin.inventory.reconciliation-show', [
            'sheet' => $sheet,
            'canAdjust' => AdminPermission::can($admin, 'inventory.adjust'),
            'admin_header_title' => 'Phiếu đối soát ' . $sheet->code,
        ]);
    }

    public function approve(int $id): RedirectResponse
    {
        $admin = Auth::guard('admin')->user();
        if (! AdminPermission::can($admin, 'inventory.adjust')) {
            return redirect()->to(url('admin/inventory/reconciliation/' . $id))
                ->with('message_fail', 'Chỉ Admin mới được phê duyệt điều chỉnh kho.');
        }

        $result = $this->reconciliation->approve($id, (int) Auth::guard('admin')->id());

        return redirect()->to(url('admin/inventory/reconciliation/' . $id))->with(
            $result['ok'] ? 'message_success' : 'message_fail',
            $result['message']
        );
    }

    private function denyCount(): ?RedirectResponse
    {
        if (AdminPermission::can(Auth::guard('admin')->user(), 'inventory.count')) {
            return null;
        }

        return redirect()->to(url('admin/inventory'))
            ->with('message_fail', 'Bạn không có quyền kiểm đếm hoặc đối soát tồn kho.');
    }
}
