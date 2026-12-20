<?php

namespace App\Services\Export;

use App\Support\Admin\ReportPeriod;
use DateTimeImmutable;
use DateTimeZone;
use Mpdf\Mpdf;

class ReportCenterPdfWriter
{
    /** @param  array<string, mixed>  $definition */
    public function pdf(array $definition): string
    {
        $dir = storage_path('app/mpdf');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $landscape = ($definition['orientation'] ?? 'portrait') === 'landscape';
        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => $landscape ? 'A4-L' : 'A4',
            'tempDir' => $dir,
            'default_font' => 'dejavusans',
            'margin_left' => 12,
            'margin_right' => 12,
            'margin_top' => 22,
            'margin_bottom' => 18,
            'margin_header' => 8,
            'margin_footer' => 8,
        ]);
        $mpdf->SetTitle((string) $definition['title']);
        $mpdf->SetAuthor((string) $definition['shop']);
        $mpdf->SetHTMLHeader($this->textHeader($definition));
        $mpdf->SetHTMLFooter($this->footer($definition));
        $mpdf->WriteHTML($this->html($definition, false));

        return $mpdf->Output('', 'S');
    }

    /** @param  array<string, mixed>  $definition */
    public function html(array $definition, bool $preview = true): string
    {
        $esc = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        $html = '<style>' . $this->css(($definition['orientation'] ?? 'portrait') === 'landscape', $preview) . '</style>';
        $html .= '<div class="report-sheet">';
        $html .= $this->brandBlock($definition, $preview);
        $html .= '<table class="meta">';
        $html .= '<tr><td>Ngày lập</td><td>' . $esc($definition['generated_at']) . ' (' . $esc($definition['timezone']) . ')</td></tr>';
        if (($definition['prepared_by'] ?? '') !== '') {
            $html .= '<tr><td>Người lập</td><td>' . $esc($definition['prepared_by']) . '</td></tr>';
        }
        foreach ($definition['filter_lines'] as $line) {
            $html .= '<tr><td>' . $esc($line['label']) . '</td><td>' . $esc($this->filterValue((string) $line['label'], (string) $line['value'])) . '</td></tr>';
        }
        $html .= '</table>';

        if ($definition['kpis'] !== []) {
            $html .= '<table class="kpis"><tr>';
            foreach ($definition['kpis'] as $kpi) {
                $html .= '<td><div class="kpi-label">' . $esc($kpi['label']) . '</div><div class="kpi-value">' . $esc($this->display($kpi['value'], (string) $kpi['format'], (string) ($kpi['unavailable'] ?? ''))) . '</div></td>';
            }
            $html .= '</tr></table>';
        }

        $html .= '<table class="data"><thead><tr>';
        foreach ($definition['columns'] as $column) {
            $html .= '<th>' . $esc($column['label']) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        if ($definition['rows'] === []) {
            $html .= '<tr><td colspan="' . max(1, count($definition['columns'])) . '">Không có dòng dữ liệu theo bộ lọc hiện tại.</td></tr>';
        }
        foreach ($definition['rows'] as $row) {
            $html .= '<tr>';
            foreach ($definition['columns'] as $column) {
                $html .= '<td>' . $esc($this->display($row[$column['key']] ?? '', (string) $column['type'])) . '</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table>';

        $html .= '<table class="totals">';
        foreach ($definition['page_totals'] as $total) {
            $html .= '<tr><td>' . $esc($total['label']) . '</td><td>' . $esc($this->display($total['value'], (string) $total['type'])) . '</td></tr>';
        }
        foreach ($definition['totals'] as $total) {
            $html .= '<tr class="grand"><td>' . $esc($total['label']) . '</td><td>' . $esc($this->display($total['value'], (string) $total['type'])) . '</td></tr>';
        }
        $html .= '</table>';

        foreach ($definition['notes'] as $note) {
            $html .= '<p class="note">' . $esc($note) . '</p>';
        }
        $html .= '</div>';

        return $html;
    }

    /** @param  array<string, mixed>  $definition */
    private function textHeader(array $definition): string
    {
        $esc = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

        return '<div class="pdf-header"><span class="shop">' . $esc($definition['shop']) . '</span> · <span class="title">' . $esc($definition['title']) . '</span></div>';
    }

    /** @param  array<string, mixed>  $definition */
    private function footer(array $definition): string
    {
        $esc = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

        return '<div class="pdf-footer">' . $esc($definition['shop']) . ' · ' . $esc($definition['title']) . ' · Trang {PAGENO}/{nbpg}</div>';
    }

    /** @param  array<string, mixed>  $definition */
    private function brandBlock(array $definition, bool $preview): string
    {
        $esc = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        $html = '<div class="pdf-header">';
        $logo = $preview ? (string) ($definition['logo_url'] ?? '') : $this->pdfLogo((string) ($definition['logo_path'] ?? ''));
        if ($logo !== '' && ($preview || is_file($logo))) {
            $html .= '<img class="logo" src="' . $esc($logo) . '" width="42" height="50" alt="">';
        }
        $html .= '<div><div class="shop">' . $esc($definition['shop']) . '</div><div class="title">' . $esc($definition['title']) . '</div></div></div>';

        return $html;
    }

    private function css(bool $landscape, bool $preview): string
    {
        $page = $landscape ? 'A4 landscape' : 'A4 portrait';
        $pageCss = $preview ? '@page { size: ' . $page . '; margin: 14mm 12mm 16mm; }' : '';

        return $pageCss . '
            body, .report-sheet { font-family: dejavusans, sans-serif; color: #0f172a; font-size: 11px; }
            .pdf-header { width: 100%; border-bottom: 1px solid #cbd5e1; padding-bottom: 6px; }
            .pdf-header .logo { height: 28px; margin-right: 8px; vertical-align: middle; }
            .shop { font-size: 11px; color: #475569; }
            .title { font-size: 16px; font-weight: bold; }
            .pdf-footer { font-size: 9px; color: #64748b; text-align: right; border-top: 1px solid #e2e8f0; padding-top: 4px; }
            table { width: 100%; border-collapse: collapse; }
            .meta { margin: 10px 0; }
            .meta td { padding: 2px 6px 2px 0; vertical-align: top; }
            .meta td:first-child { width: 120px; color: #475569; }
            .kpis { margin: 8px 0 12px; }
            .kpis td { border: 1px solid #e2e8f0; padding: 6px; width: 16%; }
            .kpi-label { color: #64748b; font-size: 9px; }
            .kpi-value { font-weight: bold; font-size: 12px; }
            table.data { margin-top: 6px; }
            table.data th { background: #1d4ed8; color: #fff; text-align: left; padding: 5px; }
            table.data td { border-bottom: 1px solid #e2e8f0; padding: 4px 5px; }
            table.data thead { display: table-header-group; }
            table.data tr { page-break-inside: avoid; }
            table.totals { margin-top: 10px; width: 60%; }
            table.totals td { padding: 3px 0; }
            table.totals .grand td { font-weight: bold; }
            .note { color: #475569; font-size: 10px; margin: 4px 0; }
        ';
    }

    private function pdfLogo(string $source): string
    {
        if ($source === '' || ! is_file($source)) {
            return '';
        }
        $dir = storage_path('app/mpdf');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $dest = $dir . DIRECTORY_SEPARATOR . 'logo-report.png';
        if (is_file($dest) && filemtime($dest) >= filemtime($source)) {
            return $dest;
        }
        $info = @getimagesize($source);
        if ($info === false) {
            return $source;
        }
        $src = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($source),
            IMAGETYPE_PNG => @imagecreatefrompng($source),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($source) : false,
            IMAGETYPE_GIF => @imagecreatefromgif($source),
            default => false,
        };
        if ($src === false) {
            return $source;
        }
        $width = imagesx($src);
        $height = imagesy($src);
        $max = 120;
        $scale = min(1, $max / max($width, $height));
        $newW = max(1, (int) round($width * $scale));
        $newH = max(1, (int) round($height * $scale));
        $dst = imagecreatetruecolor($newW, $newH);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefilledrectangle($dst, 0, 0, $newW, $newH, $transparent);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $width, $height);
        imagepng($dst, $dest);
        imagedestroy($src);
        imagedestroy($dst);

        return is_file($dest) ? $dest : $source;
    }

    private function display(mixed $value, string $type, string $unavailable = ''): string
    {
        if ($value === null) {
            return $unavailable !== '' ? $unavailable : 'Chưa đầy đủ';
        }
        if ($type === 'money' && is_numeric($value)) {
            return number_format((float) $value, 0, ',', '.') . ' ₫';
        }
        if ($type === 'int' && is_numeric($value)) {
            return number_format((int) $value, 0, ',', '.');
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
