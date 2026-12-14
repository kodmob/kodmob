<?php

namespace App\Modules\System\Console;

use App\Core\Exceptions\ValidationException;
use App\Core\Setup\FrameworkFiles;
use App\Core\Setup\FrameworkPackage;
use Illuminate\Console\Command;

/**
 * Çatı paketi ve güncelleme (kökteki kodmob.json; App\Core\Setup\FrameworkFiles, docs/acik-kaynak-raporu.md §5c):
 *   php artisan kodmob:pack                              çatının dosyaları + kilit → release/kodmob-<sürüm>.zip
 *                                                        (commit'lenmemiş çatı dosyası varsa durur; --allow-dirty)
 *   php artisan kodmob:lock                              projede kurulu sürümü işaretler (kodmob.lock.json)
 *   php artisan kodmob:upgrade --from=kodmob-2.6.0.zip   projede değişmemiş çatı dosyalarını yeniler (--dry-run)
 *   php artisan kodmob:upgrade --from=../../../kodmob    zip'siz, çatının kaynak deposundan (commit'lenmiş hal; --ref)
 * `--root`: deponun kökü (boşsa kodmob-core'nin bir üstü).
 */
final class PackCommand extends Command
{
    use FrameworkRoot;

    protected $signature = 'kodmob:pack {--out= : Paketin klasörü; boşsa <kök>/release} {--root= : Deponun kökü} {--allow-dirty : Commit\'lenmemiş çatı dosyası olsa da paketle}';

    protected $description = 'Çatı paketi: kodmob.json\'daki çatı dosyaları ve kilit (kodmob:upgrade bunu okur)';

    public function handle(): int
    {
        $root = $this->frameworkRoot();
        // Paket diskteki dosyaları alır: commit'lenmemiş (başka bir işin yarım kalmış) çatı dosyası projelere sızmasın.
        if (! $this->option('allow-dirty') && is_file($root.'/'.FrameworkFiles::MANIFEST)) {
            $dirty = FrameworkPackage::uncommitted(FrameworkFiles::load($root));
            if ($dirty !== []) {
                $this->error(count($dirty).' çatı dosyası commit\'lenmemiş; paket diskteki hallerini alırdı:');
                foreach (array_slice($dirty, 0, 20) as $path) {
                    $this->line('  '.$path);
                }
                if (count($dirty) > 20) {
                    $this->line('  … '.(count($dirty) - 20).' dosya daha');
                }
                $this->line('Commit\'leyin ya da kaldırın; temiz kopya için: git worktree add --detach <klasör> v<sürüm>, sonra --root=<klasör>. Bilerek: --allow-dirty.');

                return 1;
            }
        }
        try {
            $result = FrameworkPackage::build(FrameworkFiles::load($root), (string) $this->option('out') ?: $root.'/release');
        } catch (ValidationException $e) {
            $this->error($e->getMessage());

            return 1;
        }
        $this->info("Çatı paketi: {$result['file']} ({$result['count']} dosya, sürüm {$result['version']})");

        return 0;
    }
}
