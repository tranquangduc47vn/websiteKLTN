<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Báo cáo doanh thu, sản phẩm và FIFO. Chỉ đọc dữ liệu đã lưu.
 */
class ReportController extends Controller
{
    public function index(Request $request, ReportService $reports): View
    {
        try {
            $page = $reports->page(
                trim((string) $request->query('type', '')),
                trim((string) $request->query('date_from', '')),
                trim((string) $request->query('date_to', ''))
            );
        } catch (InvalidArgumentException $e) {
            abort(422, $e->getMessage());
        }
        $admin = Auth::guard('admin')->user();

        return view('admin.report.index', [
            'page' => $page,
            'canExport' => $admin instanceof Admin && (int) $admin->level === Admin::ROLE_ADMIN,
            'admin_header_title' => 'Thống kê doanh thu',
        ]);
    }
}
