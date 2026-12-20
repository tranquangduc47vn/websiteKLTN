<?php

namespace App\Console\Commands;

use App\Services\Simulation\HistorySimulationGuard;
use App\Services\Simulation\HistorySimulationService;
use Illuminate\Console\Command;
use Throwable;

class SimulateHistoryCommand extends Command
{
    protected $signature = 'webshop:simulate-history
        {--database= : webshop_sim_history_test hoặc webshop}
        {--orders=100 : Số đơn giả lập}
        {--months=6 : Số tháng lịch sử}
        {--verify-only : Chỉ kiểm tra, không tạo dữ liệu}
        {--allow-live : Cho phép ghi database webshop sau khi đã backup}
        {--backup= : Đường dẫn backup live ngay trước import}
        {--backup-sha256= : SHA-256 của backup live}';

    protected $description = 'Tạo dữ liệu lịch sử kinh doanh giả lập. Mặc định chỉ chạy trên database độc lập.';

    public function handle(HistorySimulationService $simulation): int
    {
        try {
            $allowLive = (bool) $this->option('allow-live');
            $database = HistorySimulationGuard::assertTarget((string) $this->option('database'), $allowLive);
            $this->info('Database: ' . $database);

            if ($database === HistorySimulationGuard::LIVE_DATABASE) {
                $this->assertLiveBackup();
                if (! $this->option('verify-only')) {
                    HistorySimulationGuard::assertLiveBaseline();
                }
            }

            $result = $this->option('verify-only')
                ? $simulation->verifyOnly()
                : $simulation->run((int) $this->option('orders'), (int) $this->option('months'));

            $path = storage_path('golden_backup_20261220/sim_history_result.json');
            file_put_contents($path, json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return ! empty($result['ok']) ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $e) {
            $payload = [
                'ok' => false,
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ];
            file_put_contents(
                storage_path('golden_backup_20261220/sim_history_result.json'),
                json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            );
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private function assertLiveBackup(): void
    {
        $backup = trim((string) $this->option('backup'));
        $expected = strtolower(trim((string) $this->option('backup-sha256')));
        if ($backup === '' || ! is_file($backup)) {
            throw new \RuntimeException('Import live cần backup mới ngay trước khi ghi.');
        }
        if (str_contains(str_replace('\\', '/', $backup), 'webshop_golden_20261220.sql')) {
            throw new \RuntimeException('Không dùng Golden Backup cũ làm backup import live.');
        }
        $actual = hash_file('sha256', $backup);
        if ($expected === '' || ! hash_equals($expected, $actual)) {
            throw new \RuntimeException('SHA-256 backup live không khớp.');
        }
    }
}
