<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Services\Export\ReportCenterCsvWriter;
use App\Services\Export\ReportCenterExcelWriter;
use App\Services\Export\ReportCenterPdfWriter;
use App\Services\Export\ReportExportHistoryService;
use App\Services\Reporting\ReportCenterService;
use App\Support\Admin\AdminPermission;
use App\Support\Admin\ReportCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use InvalidArgumentException;
use Throwable;

class ReportCenterController extends Controller
{
    public function __construct(
        private readonly ReportCenterService $reports,
        private readonly ReportExportHistoryService $history,
    ) {
    }

    public function index(): View|RedirectResponse
    {
        $admin = Auth::guard('admin')->user();
        if (! AdminPermission::isStaff($admin) || ! AdminPermission::can($admin, 'order.manage')) {
            return redirect()->route('admin.home')->with('message_fail', 'Bạn không có quyền truy cập khu vực này!');
        }

        return view('admin.reports.index', [
            'catalog' => $this->reports->catalog($admin),
            'canHistory' => $admin instanceof Admin && (int) $admin->level === Admin::ROLE_ADMIN,
            'admin_header_title' => 'Report Center',
        ]);
    }

    public function show(Request $request, string $report): View|RedirectResponse
    {
        $admin = Auth::guard('admin')->user();
        if (! AdminPermission::isStaff($admin) || ! AdminPermission::can($admin, 'order.manage')) {
            return redirect()->route('admin.home')->with('message_fail', 'Bạn không có quyền truy cập khu vực này!');
        }
        $item = ReportCatalog::find($report);
        if ($item === null) {
            abort(404);
        }
        if (! ReportCatalog::allowed($item, $admin)) {
            return redirect()->to(url('admin/reports'))->with('message_fail', 'Bạn không có quyền xem báo cáo này.');
        }

        try {
            $page = $this->reports->show($report, $request->query(), $admin);
        } catch (InvalidArgumentException $e) {
            abort(404, $e->getMessage());
        }

        return view('admin.reports.show', [
            'page' => $page,
            'canExport' => $admin instanceof Admin && (int) $admin->level === Admin::ROLE_ADMIN,
            'admin_header_title' => $page['title'],
        ]);
    }

    public function exports(Request $request): View|RedirectResponse
    {
        $admin = Auth::guard('admin')->user();
        if (! $admin instanceof Admin || (int) $admin->level !== Admin::ROLE_ADMIN) {
            abort(403, 'Bạn không có quyền xem lịch sử xuất báo cáo.');
        }

        return view('admin.reports.exports', [
            'page' => $this->history->page($request->query()),
            'admin_header_title' => 'Export History',
        ]);
    }

    public function excel(Request $request, string $report, ReportCenterExcelWriter $writer): Response|RedirectResponse
    {
        return $this->download($request, $report, 'excel', 'xlsx', function (array $definition) use ($writer) {
            return $writer->write($definition);
        }, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function csv(Request $request, string $report, ReportCenterCsvWriter $writer): Response|RedirectResponse
    {
        return $this->download($request, $report, 'csv', 'csv', function (array $definition) use ($writer) {
            return $writer->write($definition);
        }, 'text/csv; charset=UTF-8');
    }

    public function preview(Request $request, string $report, ReportCenterPdfWriter $writer): View|Response|RedirectResponse
    {
        $definition = $this->exportDefinition($request, $report, 'pdf', false);

        return view('admin.reports.preview', [
            'definition' => $definition,
            'html' => $writer->html($definition, true),
            'autoPrint' => $request->boolean('print'),
        ]);
    }

    public function pdf(Request $request, string $report, ReportCenterPdfWriter $writer): Response|RedirectResponse
    {
        return $this->download($request, $report, 'pdf', 'pdf', function (array $definition) use ($writer) {
            return $writer->pdf($definition);
        }, 'application/pdf');
    }

    /**
     * @param  callable(array<string, mixed>): string  $render
     */
    private function download(Request $request, string $report, string $format, string $extension, callable $render, string $contentType): Response
    {
        $admin = $this->requireAdmin();
        if (! in_array($report, ReportCenterService::EXPORTABLE, true)) {
            abort(404);
        }

        $filename = preg_replace('/[^a-z0-9\-]/', '', $report) . '-' . now('Asia/Ho_Chi_Minh')->format('Ymd-His') . '.' . $extension;
        try {
            $definition = $this->reports->export($report, $request->query(), $admin);
            $bytes = $render($definition);
        } catch (InvalidArgumentException $e) {
            $this->history->record($admin, $report, $format, $request->query(), 'failed', null, $filename, 'Bộ lọc hoặc báo cáo không hợp lệ.');
            abort(422, $e->getMessage());
        } catch (Throwable) {
            $this->history->record($admin, $report, $format, $request->query(), 'failed', null, $filename, 'Xuất báo cáo thất bại.');
            abort(500, 'Xuất báo cáo thất bại.');
        }

        $this->history->record($admin, $report, $format, $request->query(), 'success', $definition, $filename);

        return response($bytes, 200, [
            'Content-Type' => $contentType,
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @return array<string, mixed> */
    private function exportDefinition(Request $request, string $report, string $format, bool $logFailure): array
    {
        $admin = $this->requireAdmin();
        if (! in_array($report, ReportCenterService::EXPORTABLE, true)) {
            abort(404);
        }

        try {
            return $this->reports->export($report, $request->query(), $admin);
        } catch (InvalidArgumentException $e) {
            if ($logFailure) {
                $this->history->record($admin, $report, $format, $request->query(), 'failed', null, null, 'Bộ lọc hoặc báo cáo không hợp lệ.');
            }
            abort(422, $e->getMessage());
        }
    }

    private function requireAdmin(): Admin
    {
        $admin = Auth::guard('admin')->user();
        if (! $admin instanceof Admin || (int) $admin->level !== Admin::ROLE_ADMIN) {
            abort(403, 'Bạn không có quyền xuất báo cáo.');
        }

        return $admin;
    }
}
