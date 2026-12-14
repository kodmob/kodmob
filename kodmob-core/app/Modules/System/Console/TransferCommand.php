<?php

namespace App\Modules\System\Console;

use App\Modules\Content\Transfer\Transfer;
use Illuminate\Console\Command;

/**
 * Aktarım (docs/aktarim-raporu.md): seçilen birimleri dışa aktarır ya da başka sitenin dosyasını birleştirerek içe
 * aktarır (aynı anahtar güncellenir, yeni eklenir, dosyada olmayana dokunulmaz). Birimler: `units`.
 *
 *   php artisan kodmob:transfer units
 *   php artisan kodmob:transfer export aktarim.json --only=content:projects,part:news
 *   php artisan kodmob:transfer plan aktarim.json            (yazmaz)
 *   php artisan kodmob:transfer import aktarim.json [--only=…] [--personal]
 */
final class TransferCommand extends Command
{
    protected $signature = 'kodmob:transfer {action : units | export | plan | import} {file?} {--only= : Birim anahtarları, virgülle} {--personal : Kişisel veri taşıyan birimler de}';

    protected $description = 'Aktarım: seçilen içerik / modül verisini dışa aktarır ya da birleştirerek içe aktarır';

    public function handle(): int
    {
        $action = (string) $this->argument('action');
        $file = $this->argument('file');
        $only = array_values(array_filter(array_map('trim', explode(',', (string) $this->option('only')))));
        $personal = (bool) $this->option('personal');
        $transfer = new Transfer;
        if ($action === 'units') {
            $this->table(['Anahtar', 'Ad', 'Grup', 'Kişisel', 'Kayıt'], array_map(static fn ($u) => [$u['key'], $u['label'], $u['group'], $u['personal'] ? 'evet' : '', $u['count']], Transfer::catalog()));

            return 0;
        }
        if (! $file) {
            $this->error('Dosya adı gerekli.');

            return 1;
        }
        if ($action === 'export') {
            $package = $transfer->export($only, $personal);
            @mkdir(dirname($file), 0755, true);
            file_put_contents($file, json_encode($package, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            foreach ((array) $package['units'] as $key => $unit) {
                $this->line(sprintf('  %s: %d', $key, $unit['count']));
            }
            $this->info(sprintf('Yazıldı: %s (%d görsel)', $file, count((array) $package['media'])));

            return 0;
        }
        if (! is_file($file)) {
            $this->error('Dosya yok: '.$file);

            return 1;
        }
        $package = Transfer::decode((string) file_get_contents($file));
        $plan = $transfer->plan($package, $only, $personal);
        $this->table(['Birim', 'Eklenecek', 'Güncellenecek', 'Aynı', 'Hedefte daha yeni'], array_map(static fn ($u) => [$u['label'], $u['add'], $u['update'], $u['same'], $u['newer']], $plan['units']));
        if ($plan['skipped']) {
            $this->warn('Bu sitede olmayan birimler atlanır: '.implode(', ', $plan['skipped']));
        }
        if ($action === 'plan') {
            return 0;
        }
        if ($action !== 'import') {
            $this->error('Geçersiz işlem: '.$action);

            return 1;
        }
        $result = $transfer->import($package, $only, $personal);
        $this->info(sprintf('Aktarıldı. Görseller: %d bulundu, %d indirildi%s. Önceki hâl: %s', $result['media']['reused'], $result['media']['downloaded'],
            $result['media']['failed'] ? ', '.count($result['media']['failed']).' indirilemedi' : '', $result['snapshot']));

        return 0;
    }
}
