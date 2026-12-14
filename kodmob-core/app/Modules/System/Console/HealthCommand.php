<?php

namespace App\Modules\System\Console;

use App\Core\Health\Health;
use Illuminate\Console\Command;

/**
 * Sistem Sağlığı (paneldeki ekranın aynısı; Core\Health): kartlar ve bulgular. Çıkış: 0 kritik bulgu yok,
 * 1 kritik var. `--json` makine için (izleme, CI).
 */
final class HealthCommand extends Command
{
    protected $signature = 'kodmob:health {--json : Raporu JSON olarak yazar}';

    protected $description = 'Sistem Sağlığı: sunucu, güvenlik, hız, veritabanı, depolama, arka plan, modüllerin kartları (kritikse 1 döner)';

    public function handle(): int
    {
        $report = Health::report();
        if ($this->option('json')) {
            $this->line((string) json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

            return $report['level'] === 'critical' ? 1 : 0;
        }
        $marks = ['critical' => 'KRİTİK', 'warn' => 'dikkat', 'info' => 'bilgi '];
        foreach ($report['sections'] as $s) {
            $this->line(sprintf('<options=bold>%s</> · %s', $s['title'], ['ok' => 'iyi', 'warn' => 'dikkat', 'critical' => 'KRİTİK'][$s['level']] ?? $s['level']));
            foreach ($s['rows'] as $r) {
                $this->line(sprintf('    %s: %s', $r['label'], $r['value']));
            }
            foreach ($s['flags'] as $f) {
                $this->line(sprintf('  %s  %s%s', $marks[$f['level']] ?? $f['level'], $f['text'], $f['fix'] !== '' ? ' → '.$f['fix'] : ''));
            }
        }
        $this->info(['ok' => 'Sistem iyi durumda.', 'warn' => 'Dikkat gerektiren bulgu var.', 'critical' => 'Kritik bulgu var.'][$report['level']] ?? '');

        return $report['level'] === 'critical' ? 1 : 0;
    }
}
