<?php

namespace App\Modules\System\Console;

use App\Core\Content\ContentIndex;
use App\Core\Content\ContentLinks;
use Illuminate\Console\Command;

/**
 * İçerik türlerinin dil indeksi (content_locales) JSON'dan baştan. İndeks kendini onarır (boş tür / yeni dil ilk
 * okumada kurulur); veritabanına elle yazıldıysa ya da şüphe varsa. Alt site: KODMOB_SITE=<anahtar>.
 */
final class ReindexCommand extends Command
{
    protected $signature = 'kodmob:reindex';

    protected $description = 'İçerik türlerinin indeksini (adres, liste, süzme, arama) ve ilişkilerini kayıtlardan yeniden kurar';

    public function handle(): void
    {
        $this->info(sprintf('%d kayıt indekslendi.', ContentIndex::rebuild()));
        $this->info(sprintf('%d kaydın ilişkileri yazıldı.', ContentLinks::rebuild()));
    }
}
