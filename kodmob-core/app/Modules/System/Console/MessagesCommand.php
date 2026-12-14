<?php

namespace App\Modules\System\Console;

use App\Core\Extensions\Extensions;
use App\Core\Http\MessageCatalog;
use Illuminate\Console\Command;

/**
 * Sunucu mesajlarının kataloğu (App\Core\Http\MessageCatalog): her sabit mesaj ve kodu → resources/messages.json. Çok
 * dilli panelin çeviri dosyası (frontend-lang.json) bunu kullanır. Yeni mesaj eklenince yeniden üretilir; MessagesTest
 * depodakiyle karşılaştırır.
 */
final class MessagesCommand extends Command
{
    protected $signature = 'kodmob:messages {--check : Depodakiyle aynı değilse hata} {--packages : Kurulu paketlerin messages.en.json\'unu günceller (eksikler boş)}';

    protected $description = 'Sunucu mesajlarının kodlu kataloğu (resources/messages.json; çok dilli panel)';

    public function handle(): int
    {
        // Paket sözlüğü (6.0, K96): her paketin metinleri kendi messages.en.json'unda; var olan İngilizce kalır, kalkan metin
        // düşer, yeni metin boş yazılır (doldurulana dek Türkçe görünür).
        if ($this->option('packages')) {
            foreach (Extensions::loaded() as $key => $tool) {
                $path = $tool->dir.'/messages.en.json';
                $old = is_file($path) ? (array) json_decode((string) file_get_contents($path), true) : [];
                $new = array_map(static fn (string $code) => is_string($old[$code] ?? null) ? $old[$code] : '', array_combine(array_keys(MessageCatalog::package($tool)), array_keys(MessageCatalog::package($tool))));
                file_put_contents($path, json_encode((object) $new, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
                $empty = count(array_filter($new, static fn (string $v) => $v === ''));
                $this->line(sprintf('  %-14s %d metin%s', $key, count($new), $empty ? ", {$empty} İngilizcesi eksik" : ''));
            }

            return 0;
        }
        $file = resource_path('messages.json');
        $content = json_encode(MessageCatalog::framework(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
        $same = is_file($file) && str_replace("\r\n", "\n", (string) file_get_contents($file)) === $content;
        if ($this->option('check')) {
            if (! $same) {
                $this->error('Mesaj kataloğu güncel değil: `php artisan kodmob:messages` ile üretip commit edin.');

                return 1;
            }

            return 0;
        }
        file_put_contents($file, $content);
        $this->line(($same ? 'Aynı' : 'Yazıldı').': resources/messages.json ('.count(json_decode($content, true)).' mesaj)');

        return 0;
    }
}
