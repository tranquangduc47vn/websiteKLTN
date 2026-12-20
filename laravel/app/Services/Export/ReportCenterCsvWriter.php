<?php

namespace App\Services\Export;

use App\Support\Admin\ReportPeriod;
use DateTimeImmutable;
use DateTimeZone;

class ReportCenterCsvWriter
{
    /** @param  array<string, mixed>  $definition */
    public function write(array $definition): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new \RuntimeException('Không tạo được bộ nhớ CSV.');
        }

        fwrite($handle, "\xEF\xBB\xBF");
        $this->row($handle, ['Báo cáo', (string) $definition['title']]);
        $this->row($handle, ['Webshop', (string) $definition['shop']]);
        $this->row($handle, ['Thời gian xuất', (string) $definition['generated_at'] . ' (' . $definition['timezone'] . ')']);
        if (($definition['prepared_by'] ?? '') !== '') {
            $this->row($handle, ['Người lập', (string) $definition['prepared_by']]);
        }
        foreach ($definition['filter_lines'] as $line) {
            $this->row($handle, [(string) $line['label'], $this->filterValue((string) $line['label'], (string) $line['value'])]);
        }
        $this->row($handle, []);

        if ($definition['kpis'] !== []) {
            $this->row($handle, ['Chỉ số', 'Giá trị']);
            foreach ($definition['kpis'] as $kpi) {
                $this->row($handle, [
                    (string) $kpi['label'],
                    $this->cell($kpi['value'], (string) $kpi['format'], (string) ($kpi['unavailable'] ?? '')),
                ]);
            }
            $this->row($handle, []);
        }

        $headers = [];
        foreach ($definition['columns'] as $column) {
            $headers[] = (string) $column['label'];
        }
        $this->row($handle, $headers);

        foreach ($definition['rows'] as $data) {
            $line = [];
            foreach ($definition['columns'] as $column) {
                $line[] = $this->cell($data[$column['key']] ?? '', (string) $column['type']);
            }
            $this->row($handle, $line);
        }

        $this->row($handle, []);
        foreach ($definition['page_totals'] as $total) {
            $this->row($handle, [(string) $total['label'], $this->cell($total['value'], (string) $total['type'])]);
        }
        foreach ($definition['totals'] as $total) {
            $this->row($handle, [(string) $total['label'], $this->cell($total['value'], (string) $total['type'])]);
        }
        foreach ($definition['notes'] as $note) {
            $this->row($handle, [(string) $note]);
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    public function protectText(string $value): string
    {
        if ($value === '') {
            return $value;
        }
        $first = $value[0];
        if (in_array($first, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }

        return $value;
    }

    /** @param  resource  $handle */
    private function row($handle, array $values): void
    {
        $safe = [];
        foreach ($values as $value) {
            $safe[] = is_int($value) || is_float($value) ? $value : $this->protectText((string) $value);
        }
        fputcsv($handle, $safe, ';', '"', '\\');
    }

    private function cell(mixed $value, string $type, string $unavailable = ''): int|float|string
    {
        if ($value === null) {
            return $unavailable !== '' ? $unavailable : 'Chưa đầy đủ';
        }
        if (in_array($type, ['money', 'int'], true) && is_numeric($value)) {
            return $type === 'int' ? (int) $value : (0 + $value);
        }
        if ($type === 'date' && is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return $this->vnDate($value);
        }

        return (string) $value;
    }

    private function filterValue(string $label, string $value): string
    {
        if (in_array($label, ['Từ ngày', 'Đến ngày'], true) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return $this->vnDate($value);
        }

        return $value;
    }

    private function vnDate(string $ymd): string
    {
        return (new DateTimeImmutable($ymd . ' 00:00:00', new DateTimeZone(ReportPeriod::TZ)))->format('d/m/Y');
    }
}
