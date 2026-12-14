<?php

namespace App\Modules\System\Console;

use App\Core\Content\Languages;
use App\Modules\I18n\I18nConfig;
use Illuminate\Console\Command;

/**
 * Dil kaydını sitenin derlemesiyle eşitler ve render.php'nin kopyasını yazar (deploy:local sonunda çalışır).
 */
final class I18nCommand extends Command
{
    protected $signature = 'kodmob:i18n';

    protected $description = 'Dil kaydını sitenin derlemesiyle eşitler (önek, varsayılan dil, yeni diller)';

    public function handle(): int
    {
        if (! I18nConfig::compile()) {
            $this->error('Dil yapılandırması yazılamadı (günlüğe bakın).');

            return 1;
        }
        foreach (Languages::all() as $l) {
            $this->line(sprintf('%s %-6s önek %-4s %s%s', $l['default'] ? '*' : ' ', $l['code'], $l['prefix'] === '' ? '—' : $l['prefix'], $l['active'] ? 'yayında' : 'pasif', $l['default'] ? ' (varsayılan)' : ''));
        }

        return 0;
    }
}
