<?php

namespace App\Console\Commands;

use App\Services\Ai\GeminiOnlyConfigurator;
use Illuminate\Console\Command;

class AiGeminiOnlyCommand extends Command
{
    protected $signature = 'ai:gemini-only
        {--dry-run : Chỉ báo cáo, không ghi DB}
        {--force : Chạy lại dù đã đồng bộ}';

    protected $description = 'Tắt cấu hình OpenAI trong AI Model Manager, đặt Gemini làm mặc định (không xóa bản ghi).';

    public function handle(GeminiOnlyConfigurator $configurator): int
    {
        $report = $configurator->reconcile(
            (bool) $this->option('dry-run'),
            (bool) $this->option('force')
        );

        if (! ($report['ok'] ?? false)) {
            $this->error('Đồng bộ thất bại.');
            foreach ($report['warnings'] as $warning) {
                $this->warn($warning);
            }

            return self::FAILURE;
        }

        if ($report['already_applied'] ?? false) {
            $this->info('Đã đồng bộ Gemini-only trước đó (bỏ qua). Dùng --force để chạy lại.');
        }

        $this->line('OpenAI đã tắt (IDs): '.json_encode($report['openai_rows_touched'] ?? []));
        $this->line('Bindings điều chỉnh: '.json_encode($report['bindings_cleared'] ?? []));
        $this->line('Default Gemini ID: '.json_encode($report['default_model_id'] ?? null));

        return self::SUCCESS;
    }
}