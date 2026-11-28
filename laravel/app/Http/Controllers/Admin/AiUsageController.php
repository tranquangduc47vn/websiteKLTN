<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Ai\AiUsageDashboardService;
use App\Support\Ai\AiUsageFeature;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AiUsageController extends Controller
{
    private const TABLES_MISSING_MESSAGE = 'Chưa cài bảng ai_usage_logs. Chạy migration trên dev/staging (chưa áp dụng trên live).';

    public function __construct(
        private readonly AiUsageDashboardService $dashboard,
    ) {}

    public function index(Request $request): View
    {
        if (! $this->dashboard->tableReady()) {
            return view('admin.ai.usage.setup', [
                'message' => self::TABLES_MISSING_MESSAGE,
            ]);
        }

        $filters = $this->dashboard->parseFilters($request->only([
            'preset', 'date_from', 'date_to', 'model_id', 'feature', 'status',
        ]));

        return view('admin.ai.usage.index', [
            'filters' => $filters,
            'summary' => $this->dashboard->summary($filters),
            'daily' => $this->dashboard->dailySeries($filters),
            'features' => $this->dashboard->featureBreakdown($filters),
            'logs' => $this->dashboard->paginateLogs($filters, 25),
            'modelOptions' => $this->dashboard->distinctModelIds(),
            'featureOptions' => AiUsageFeature::filterable(),
            'gemini' => $this->dashboard->geminiContext(),
        ]);
    }
}