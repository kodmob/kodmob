<?php

namespace App\Modules\System\Console;

use App\Core\Sites\BootCache;
use App\Core\Sites\SiteContext;
use App\Core\Support\Paths;
use Illuminate\Console\Command;

/**
 * Rota ve ayar önbelleği (Core\Sites\BootCache): bu sitenin (KODMOB_SITE) önbelleklerini kurar ya da siler. Canlıda
 * önbellek kendiliğinden kurulur ve dosyalar değişince silinir; komut kurulumdan hemen sonra ya da geliştirmede elle.
 */
final class OptimizeCommand extends Command
{
    protected $signature = 'kodmob:optimize {--clear : Önbellekleri sil}';

    protected $description = 'Rota ve ayar önbelleğini kurar (--clear: siler); site KODMOB_SITE ile seçilir';

    public function handle(): int
    {
        $site = SiteContext::current() ?? SiteContext::boot(base_path());
        if ($this->option('clear')) {
            BootCache::clear($site);
            $this->info('Rota ve ayar önbelleği silindi ('.$site['key'].').');

            return 0;
        }
        $failed = false;
        foreach (BootCache::warm(base_path(), $site, Paths::manifest(), true) as $cache => $result) {
            $failed = $failed || $result !== 'kuruldu';
            $this->line(($cache === 'config' ? 'Ayar' : 'Rota').' önbelleği: '.$result);
        }

        return $failed ? 1 : 0;
    }
}
