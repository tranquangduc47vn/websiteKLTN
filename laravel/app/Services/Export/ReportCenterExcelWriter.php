<?php

namespace App\Services\Export;

use App\Support\Admin\ReportPeriod;
use DateTimeImmutable;
use DateTimeZone;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Throwable;

class ReportCenterExcelWriter
{
    /** @param  array<string, mixed>  $definition */
    public function write(array $definition): string
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);
        $spreadsheet->getProperties()
            ->setCreator((string) $definition['shop'])
            ->setTitle((string) $definition['title']);

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle($this->sheetTitle((string) $definition['title']));

        $row = 1;
        $sheet->setCellValue('A' . $row, (string) $definition['shop']);
        $sheet->getStyle('A' . $row)->getFont()->setBold(true)->setSize(14);
        $row++;
        $sheet->setCellValue('A' . $row, (string) $definition['title']);
        $sheet->getStyle('A' . $row)->getFont()->setBold(true)->setSize(12);
        $row++;
        $sheet->setCellValue('A' . $row, 'Thời gian xuất: ' . $definition['generated_at'] . ' (' . $definition['timezone'] . ')');
        $row++;
        foreach ($definition['filter_lines'] as $line) {
            $sheet->setCellValue('A' . $row, $line['label'] . ': ' . $this->filterValue((string) $line['label'], (string) $line['value']));
            $row++;
        }

        if ($definition['kpis'] !== []) {
            $row++;
            $col = 1;
            foreach ($definition['kpis'] as $kpi) {
                $labelCell = Coordinate::stringFromColumnIndex($col) . $row;
                $sheet->setCellValue($labelCell, (string) $kpi['label']);
                $sheet->getStyle($labelCell)->getFont()->setBold(true);
                $this->put($sheet, $col, $row + 1, $kpi['value'], (string) $kpi['format'], (string) ($kpi['unavailable'] ?? ''));
                $col++;
            }
            $row += 3;
        }

        $headerRow = $row;
        $col = 1;
        foreach ($definition['columns'] as $column) {
            $cell = Coordinate::stringFromColumnIndex($col) . $headerRow;
            $sheet->setCellValue($cell, (string) $column['label']);
            $col++;
        }
        $lastCol = Coordinate::stringFromColumnIndex(max(1, count($definition['columns'])));
        $sheet->getStyle('A' . $headerRow . ':' . $lastCol . $headerRow)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1D4ED8']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(22);

        $row = $headerRow + 1;
        foreach ($definition['rows'] as $data) {
            $col = 1;
            foreach ($definition['columns'] as $column) {
                $this->put($sheet, $col, $row, $data[$column['key']] ?? '', (string) $column['type']);
                $col++;
            }
            $row++;
        }
        $lastDataRow = max($headerRow, $row - 1);

        foreach ($definition['page_totals'] as $total) {
            $sheet->setCellValue('A' . $row, (string) $total['label']);
            $this->put($sheet, 2, $row, $total['value'], (string) $total['type']);
            $row++;
        }
        foreach ($definition['totals'] as $total) {
            $sheet->setCellValue('A' . $row, (string) $total['label']);
            $sheet->getStyle('A' . $row)->getFont()->setBold(true);
            $this->put($sheet, 2, $row, $total['value'], (string) $total['type']);
            $row++;
        }
        foreach ($definition['notes'] as $note) {
            $sheet->setCellValue('A' . $row, (string) $note);
            $row++;
        }

        $sheet->freezePane('A' . ($headerRow + 1));
        if (count($definition['columns']) > 0 && $lastDataRow >= $headerRow) {
            $sheet->setAutoFilter('A' . $headerRow . ':' . $lastCol . $lastDataRow);
        }
        foreach (range(1, max(1, count($definition['columns']))) as $index) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index))->setWidth($index === 1 ? 28 : 22);
        }

        $dir = storage_path('app/private/report-exports');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $tmp = $dir . DIRECTORY_SEPARATOR . 'xlsx-' . bin2hex(random_bytes(8)) . '.xlsx';
        try {
            (new Xlsx($spreadsheet))->save($tmp);
            $bytes = (string) file_get_contents($tmp);
        } catch (Throwable $e) {
            throw $e;
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
            $spreadsheet->disconnectWorksheets();
        }

        return $bytes;
    }

    private function put(Worksheet $sheet, int $col, int $row, mixed $value, string $type, string $unavailable = ''): void
    {
        $cell = Coordinate::stringFromColumnIndex($col) . $row;
        if ($value === null) {
            $sheet->setCellValue($cell, $unavailable !== '' ? $unavailable : 'Chưa đầy đủ');

            return;
        }
        if ($type === 'money' && is_numeric($value)) {
            $sheet->setCellValue($cell, (float) $value);
            $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('#,##0" ₫"');

            return;
        }
        if ($type === 'int' && is_numeric($value)) {
            $sheet->setCellValue($cell, (int) $value);
            $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('#,##0');

            return;
        }
        if ($type === 'percent' && is_numeric($value)) {
            $sheet->setCellValue($cell, ((float) $value) / 100);
            $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('0.0%');

            return;
        }
        if ($type === 'date' && is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            $sheet->setCellValue($cell, $this->vnDate($value));

            return;
        }
        $sheet->setCellValue($cell, (string) $value);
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

    private function sheetTitle(string $title): string
    {
        $title = preg_replace('/[\\\\\\/\\?\\*\\[\\]:]/', '', $title) ?: 'Bao cao';

        return mb_substr($title, 0, 31);
    }
}
