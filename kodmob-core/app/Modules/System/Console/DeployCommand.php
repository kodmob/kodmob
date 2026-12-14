<?php

namespace App\Modules\System\Console;

use App\Core\Http\UiLanguage;
use App\Core\Setup\Deploy;
use App\Core\Setup\DeployCheck;
use Illuminate\Console\Command;
use Throwable;

/**
 * Canlıya yüklemeden sonra (docs/gelistirici/06-yayin.md; paket: node build.mjs → release/<profil>-<sürüm>-canli.zip):
 *   php artisan kodmob:deploy            tablolar (çatı, paketler, alt projeler), derlenen yapılandırmalar, sayfa
 *                                        önbelleği; sonra denetim (kurulum adresinin yaptığı, SSH'la)
 *   php artisan kodmob:deploy --check    yalnızca denetim: sunucu, .env, paket uyumu, tablolar, yazma izinleri, cron
 *   --json                               sonuç JSON (izleme için); hata varsa çıkış kodu 1
 */
final class DeployCommand extends Command
{
    protected $signature = 'kodmob:deploy {--check : Yalnızca denetle, hiçbir şey yazma} {--json : Sonucu JSON olarak yaz}';

    protected $description = 'Canlıya yüklemeden sonra: tablolar ve derlenenler, ardından denetim (--check: yalnızca denetim)';

    public function handle(): int
    {
        $json = (bool) $this->option('json');
        $applied = null;
        if (! $this->option('check')) {
            // Komut satırının çıktısı Türkçe (denetimin metinleri isteğin dilinde: UiLanguage).
            $blocking = array_values(array_filter(UiLanguage::using('tr', static fn () => DeployCheck::requirements()), static fn ($c) => $c['level'] === 'error'));
            if ($blocking === []) {
                try {
                    $applied = Deploy::apply();
                } catch (Throwable $e) {
                    $applied = ['error' => mb_substr($e->getMessage(), 0, 300)];
                }
            } else {
                $applied = ['error' => 'Sunucu denetimi geçmedi; tablolar kurulmadı (aşağıda).'];
            }
        }
        $checks = UiLanguage::using('tr', static fn () => DeployCheck::run());
        $level = isset($applied['error']) ? 'error' : DeployCheck::worst($checks);
        if ($json) {
            $this->line((string) json_encode(['level' => $level, 'applied' => $applied, 'checks' => $checks], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

            return $level === 'error' ? 1 : 0;
        }
        if ($applied !== null) {
            if (isset($applied['error'])) {
                $this->error('Yükleme adımları: '.$applied['error']);
            } else {
                $ran = substr_count((string) $applied['main'], 'DONE');
                $this->info('Tablolar '.($ran > 0 ? "güncellendi ({$ran} migration)" : 'güncel').'; SEO ve dil yapılandırması derlendi, sayfa önbelleği boşaltıldı.');
                foreach ($applied['sites'] as $site) {
                    $site['ok'] ? $this->line("  alt proje {$site['key']}: tamam") : $this->error("  alt proje {$site['key']}: {$site['output']}");
                }
            }
        }
        $titles = ['server' => 'Sunucu', 'env' => 'Ortam (.env)', 'build' => 'Sürüm ve paket', 'files' => 'Dosyalar', 'database' => 'Veritabanı', 'cron' => 'Cron'];
        $marks = ['ok' => '<fg=green>✓</>', 'info' => '<fg=cyan>i</>', 'warn' => '<fg=yellow>!</>', 'error' => '<fg=red>✗</>'];
        $group = null;
        foreach ($checks as $check) {
            if ($check['group'] !== $group) {
                $group = $check['group'];
                $this->line('');
                $this->line('<options=bold>'.($titles[$group] ?? $group).'</>');
            }
            $this->line("  {$marks[$check['level']]} {$check['label']}: {$check['detail']}");
            if ($check['fix'] !== '') {
                $this->line("      → {$check['fix']}");
            }
        }
        $counts = array_count_values(array_column($checks, 'level'));
        $this->line('');
        $summary = sprintf('%d hata, %d uyarı', $counts['error'] ?? 0, $counts['warn'] ?? 0);
        match ($level) {
            'error' => $this->error("Canlıya hazır değil: {$summary}."),
            'warn' => $this->warn("Çalışır, bakılacaklar var: {$summary}."),
            default => $this->info('Canlıya hazır.'),
        };

        return $level === 'error' ? 1 : 0;
    }
}
