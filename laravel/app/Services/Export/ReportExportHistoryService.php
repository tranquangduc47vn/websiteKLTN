<?php

namespace App\Services\Export;

use App\Models\Admin;
use App\Support\Admin\ReportCatalog;
use App\Support\Admin\ReportPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReportExportHistoryService
{
    public const PER_PAGE = 20;

    public function available(): bool
    {
        return Schema::hasTable('report_export_histories');
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $definition
     */
    public function record(
        mixed $admin,
        string $reportKey,
        string $format,
        array $query,
        string $status,
        ?array $definition = null,
        ?string $filename = null,
        ?string $errorSummary = null
    ): void {
        if (! $this->available() || ! $admin instanceof Admin) {
            return;
        }

        $item = ReportCatalog::find($reportKey);
        DB::table('report_export_histories')->insert([
            'admin_id' => (int) $admin->id,
            'admin_name' => mb_substr(trim((string) $admin->name), 0, 120),
            'report_key' => mb_substr($reportKey, 0, 64),
            'report_title' => mb_substr((string) ($item['title'] ?? $reportKey), 0, 120),
            'format' => mb_substr($format, 0, 16),
            'filters_snapshot' => json_encode($this->safeFilters($query), JSON_UNESCAPED_UNICODE),
            'status' => $status === 'success' ? 'success' : 'failed',
            'row_count' => $definition['exported_rows'] ?? null,
            'filename' => $filename !== null ? mb_substr($filename, 0, 180) : null,
            'error_summary' => $errorSummary !== null ? mb_substr($errorSummary, 0, 200) : null,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function page(array $query): array
    {
        if (! $this->available()) {
            return [
                'deployed' => false,
                'rows' => [],
                'filters' => $this->listFilters($query),
                'pagination' => ['page' => 1, 'last_page' => 1, 'total' => 0],
            ];
        }

        $filters = $this->listFilters($query);
        $builder = DB::table('report_export_histories');
        if ($filters['report'] !== '') {
            $builder->where('report_key', $filters['report']);
        }
        if ($filters['format'] !== '') {
            $builder->where('format', $filters['format']);
        }
        if ($filters['utc_start'] !== null) {
            $builder->where('created_at', '>=', $filters['utc_start']);
        }
        if ($filters['utc_end'] !== null) {
            $builder->where('created_at', '<=', $filters['utc_end']);
        }

        $total = (int) $builder->count();
        $last = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($filters['page'], $last);
        $rows = $builder
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->offset(($page - 1) * self::PER_PAGE)
            ->limit(self::PER_PAGE)
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $snapshot = json_decode((string) $row->filters_snapshot, true);
            $out[] = [
                'id' => (int) $row->id,
                'admin_id' => (int) $row->admin_id,
                'admin_name' => (string) ($row->admin_name ?: ('Admin #' . $row->admin_id)),
                'report_key' => (string) $row->report_key,
                'report_title' => (string) $row->report_title,
                'format' => (string) $row->format,
                'filters' => is_array($snapshot) ? $snapshot : [],
                'status' => (string) $row->status,
                'row_count' => $row->row_count !== null ? (int) $row->row_count : null,
                'filename' => (string) ($row->filename ?? ''),
                'error_summary' => (string) ($row->error_summary ?? ''),
                'created_at' => $row->created_at ? ReportPeriod::formatUtc((string) $row->created_at) : '—',
            ];
        }

        return [
            'deployed' => true,
            'rows' => $out,
            'filters' => $filters,
            'pagination' => ['page' => $page, 'last_page' => $last, 'total' => $total],
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function safeFilters(array $query): array
    {
        $allowed = ['type', 'date_from', 'date_to', 'q', 'status', 'sort', 'dir', 'orientation'];
        $safe = [];
        foreach ($allowed as $key) {
            $value = trim((string) ($query[$key] ?? ''));
            if ($value === '') {
                continue;
            }
            $safe[$key] = mb_substr($value, 0, 80);
        }

        return $safe;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function listFilters(array $query): array
    {
        $report = trim((string) ($query['report'] ?? ''));
        if ($report !== '' && ! in_array($report, ['sales', 'orders', 'products', 'inventory', 'fifo', 'customers', 'vouchers', 'ai-usage'], true)) {
            $report = '';
        }
        $format = trim((string) ($query['format'] ?? ''));
        if (! in_array($format, ['csv', 'excel', 'pdf'], true)) {
            $format = '';
        }
        $dateFrom = trim((string) ($query['date_from'] ?? ''));
        $dateTo = trim((string) ($query['date_to'] ?? ''));
        $utcStart = null;
        $utcEnd = null;
        try {
            if ($dateFrom !== '' || $dateTo !== '') {
                $period = ReportPeriod::resolve('', $dateFrom, $dateTo);
                $utcStart = $period['utc_start'];
                $utcEnd = $period['utc_end'];
                $dateFrom = (string) $period['local_from'];
                $dateTo = (string) $period['local_to'];
            }
        } catch (\InvalidArgumentException) {
            $dateFrom = '';
            $dateTo = '';
        }

        return [
            'report' => $report,
            'format' => $format,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'utc_start' => $utcStart,
            'utc_end' => $utcEnd,
            'page' => max(1, (int) ($query['page'] ?? 1)),
        ];
    }
}
