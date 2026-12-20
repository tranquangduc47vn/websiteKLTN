<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Tra cứu nhật ký thao tác. Chỉ đọc. Không sửa/xóa.
 */
class AuditLogController extends Controller
{
    public const PER_PAGE = 30;

    public function __construct(private readonly AuditLogService $audit)
    {
    }

    public function index(Request $request): View|RedirectResponse
    {
        if (! $this->audit->tableReady()) {
            return redirect()->route('admin.home')
                ->with('message_fail', 'Chưa có bảng nhật ký thao tác trên database này.');
        }

        $filters = [
            'actor' => trim((string) $request->query('actor', '')),
            'action' => trim((string) $request->query('action', '')),
            'target_type' => trim((string) $request->query('target_type', '')),
            'date_from' => trim((string) $request->query('date_from', '')),
            'date_to' => trim((string) $request->query('date_to', '')),
        ];

        $query = AdminAuditLog::query()->orderByDesc('created_at')->orderByDesc('id');
        if ($filters['actor'] !== '') {
            $like = '%' . addcslashes($filters['actor'], '%_\\') . '%';
            $query->where(function ($inner) use ($filters, $like) {
                $inner->where('actor_name', 'like', $like);
                if (ctype_digit($filters['actor'])) {
                    $inner->orWhere('actor_id', (int) $filters['actor']);
                }
            });
        }
        if ($filters['action'] !== '') {
            $query->where('action', $filters['action']);
        }
        if ($filters['target_type'] !== '') {
            $query->where('target_type', $filters['target_type']);
        }
        if ($filters['date_from'] !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['date_from'])) {
            $query->where('created_at', '>=', $filters['date_from'] . ' 00:00:00');
        }
        if ($filters['date_to'] !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['date_to'])) {
            $query->where('created_at', '<=', $filters['date_to'] . ' 23:59:59');
        }

        $logs = $query->paginate(self::PER_PAGE)->withQueryString();
        $actions = AdminAuditLog::query()->select('action')->distinct()->orderBy('action')->pluck('action');
        $targets = AdminAuditLog::query()->select('target_type')->whereNotNull('target_type')->distinct()->orderBy('target_type')->pluck('target_type');

        return view('admin.audit.index', [
            'logs' => $logs,
            'filters' => $filters,
            'actions' => $actions,
            'targets' => $targets,
            'admin_header_title' => 'Nhật ký thao tác',
        ]);
    }

    public function show(int $id): View|RedirectResponse
    {
        if (! $this->audit->tableReady()) {
            return redirect()->route('admin.home')
                ->with('message_fail', 'Chưa có bảng nhật ký thao tác trên database này.');
        }

        $log = AdminAuditLog::query()->find($id);
        if (! $log) {
            return redirect()->to(url('admin/audit-logs'))
                ->with('message_fail', 'Không tìm thấy nhật ký.');
        }

        return view('admin.audit.show', [
            'log' => $log,
            'admin_header_title' => 'Chi tiết nhật ký #' . $log->id,
        ]);
    }
}
