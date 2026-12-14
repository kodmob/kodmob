<?php

namespace App\Modules\System\Console;

use App\Modules\I18n\LanguageReport;
use App\Modules\Seo\Services\LinkChecker;
use Illuminate\Console\Command;
use Throwable;

/**
 * Çoklu dil ve bağlantı denetimi (Çoklu Dil > Sağlık; build.mjs paketten önce çalıştırır). İçerikteki
 * bağlantılar yeniden denetlenir. Çıkış: 0 sorun yok ya da yalnızca uyarı/bilgi, 1 hata var (paket durur),
 * 2 denetlenemedi (veritabanı yok).
 */
final class LinksCommand extends Command
{
    protected $signature = 'kodmob:links';

    protected $description = 'Çoklu dil ve bağlantı denetimi (hata varsa 1 döner; paketten önce)';

    public function handle(): int
    {
        try {
            LinkChecker::run(false);
            $items = (new LanguageReport)->health();
        } catch (Throwable $e) {
            $this->warn('Sağlık denetlenemedi: '.$e->getMessage());

            return 2;
        }
        $marks = ['error' => 'HATA ', 'warning' => 'uyarı', 'info' => 'bilgi'];
        foreach ($items as $item) {
            $this->line(sprintf('  %s  %s%s — %s', $marks[$item['level']], $item['title'], $item['count'] > 1 ? ' ('.$item['count'].')' : '', $item['detail']));
        }
        $errors = count(array_filter($items, static fn ($i) => $i['level'] === 'error'));
        $this->info($items ? sprintf('%d sorun (%d hata).', count($items), $errors) : 'Sorun yok.');

        return $errors > 0 ? 1 : 0;
    }
}
