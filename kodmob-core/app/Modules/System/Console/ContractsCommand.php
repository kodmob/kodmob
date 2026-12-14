<?php

namespace App\Modules\System\Console;

use App\Core\Contracts\Contracts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Çatının sözleşmesi (App\Core\Contracts; docs/done-sozlesme-raporu.md §4.1): modüller, uçlar, yetkiler, ayarlar, olaylar,
 * zamanlanmış görevler ve OpenAPI → docs/contracts/. Uç ya da yetki değişince yeniden üretilip commit edilir;
 * ContractsTest depodakiyle karşılaştırır. `--check`: farklıysa hata (CI).
 */
final class ContractsCommand extends Command
{
    use FrameworkRoot;

    protected $signature = 'kodmob:contracts {--check : Depodakiyle aynı değilse hata} {--root= : Deponun kökü}';

    protected $description = 'Çatının sözleşmesi ve OpenAPI belgesi (docs/contracts)';

    public function handle(): int
    {
        $dir = $this->frameworkRoot().'/docs/contracts';
        $stale = [];
        foreach (Contracts::files() as $name => $content) {
            $file = $dir.'/'.$name;
            $same = is_file($file) && str_replace("\r\n", "\n", (string) file_get_contents($file)) === $content;
            if ($this->option('check')) {
                $same || $stale[] = $name;

                continue;
            }
            File::ensureDirectoryExists($dir);
            file_put_contents($file, $content);
            $this->line(($same ? 'Aynı' : 'Yazıldı').": docs/contracts/{$name}");
        }
        if ($stale) {
            $this->error('Sözleşme güncel değil: '.implode(', ', $stale).'. `php artisan kodmob:contracts` ile üretip commit edin.');

            return 1;
        }

        return 0;
    }
}
