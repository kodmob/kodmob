<?php

namespace App\Modules\System\Console;

use App\Core\Exceptions\ValidationException;
use App\Core\Setup\ModuleGenerator;
use App\Core\Setup\ModuleIntent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/**
 * Yeni içerik türü iskeleti (App\Core\Setup\ModuleGenerator): tür sınıfı, yapılandırma kaydı,
 * panel menüsü/adresi (kodmob-frontend yanındaysa), test. Panel listesi, formu, yetkisi ve yedeği hemen çalışır.
 *   php artisan kodmob:module courses --label=Kurslar --singular=Kurs --icon=book
 *   php artisan kodmob:module courses --label=Kurslar --singular=Kurs --dry-run
 *   php artisan kodmob:module cars --label=Araçlar --singular=Araç --bookable=day   (rezervasyonlu: person | day | fixed | night)
 *   php artisan kodmob:module --intent=kurslar.intent.json   niyet dosyasından: amaç ve alanlar (docs/sablonlar/modul-niyeti.json)
 */
final class ModuleCommand extends Command
{
    protected $signature = 'kodmob:module {name? : API adı, İngilizce çoğul (products); niyet dosyası verildiyse ondan} {--label= : Çoğul etiket (Ürünler)} {--singular= : Tekil etiket (Ürün)} {--slug= : Panel adresi (urunler); boşsa etiketten} {--record= : Kayıt adı (product); boşsa addan} {--icon=layers : Panel ikonu} {--no-order : Listede sürükle-bırak sıralama olmasın} {--bookable= : Rezervasyonlu tür: person (kişi başı) | day (gün başı) | fixed (sabit fiyat) | night (gece başı oda)} {--frontend= : Ön yüz klasörü; boşsa ../kodmob-frontend} {--intent= : Niyet dosyası (JSON): amaç, etiketler, alanlar} {--dry-run : Yazmadan göster}';

    protected $description = 'Yeni içerik türü iskeleti: tür sınıfı, kayıt, panel menüsü, test';

    public function handle(): int
    {
        $name = $this->argument('name');
        $frontend = (string) $this->option('frontend') ?: dirname(base_path()).DIRECTORY_SEPARATOR.'kodmob-frontend';
        $generator = new ModuleGenerator;
        try {
            // Niyet dosyası temeldir; komut satırında verilen seçenek onu ezer.
            $intent = $this->option('intent') ? ModuleIntent::read((string) $this->option('intent')) : [];
            $cli = array_filter([
                'name' => (string) $name, 'label' => (string) $this->option('label'), 'singular' => (string) $this->option('singular'),
                'slug' => (string) $this->option('slug'), 'record' => (string) $this->option('record'), 'bookable' => (string) $this->option('bookable'),
            ], static fn ($v) => $v !== '');
            $options = $cli + $intent + ['name' => '', 'label' => '', 'singular' => '', 'icon' => (string) $this->option('icon'), 'orderable' => ! $this->option('no-order')];
            $name = (string) $options['name'];
            $files = $generator->plan($options + ['frontend' => is_dir($frontend) ? $frontend : null]);
        } catch (ValidationException $e) {
            $this->error($e->getMessage());
            foreach ((array) ($e->details()['fields'] ?? []) as $message) {
                $this->line('  '.$message);
            }

            return 1;
        }
        $root = dirname(base_path()).DIRECTORY_SEPARATOR;
        foreach ($files as $file) {
            $this->line(sprintf('  %-12s %s', $file['action'], str_replace($root, '', $file['path'])));
        }
        if (! is_dir($frontend)) {
            $this->warn("kodmob-frontend klasörü yok ({$frontend}): panel kaydını profilin panel.js'ine (kodmob-frontend/src/profiles/<ad>/panel.js) elle ekleyin.");
        }
        if ($this->option('dry-run')) {
            $this->info('Deneme: hiçbir dosya yazılmadı.');

            return 0;
        }
        $generator->write($files);
        // Kod biçimi (CI'daki `pint --test` geçsin).
        $php = array_values(array_filter(array_column($files, 'path'), static fn ($p) => str_ends_with($p, '.php')));
        if (is_file(base_path('vendor/bin/pint'))) {
            Process::path(base_path())->run([PHP_BINARY, base_path('vendor/bin/pint'), ...$php]);
        }
        $this->info('Tür eklendi. Sıradakiler: kodmob-frontend\'de build (panel menüsü), `php artisan test --filter='.Str::studly($name).'ContentTest`; sitede göstermek için profilde sayfa şablonu ve rota (routes.config.js, `dynamic`: kayıt adı).');
        if ((string) $this->option('bookable') !== '') {
            $this->warn('Rezervasyonlu tür: Mağaza ve Rezervasyon paketleri kurulu olmalı (php artisan kodmob:add commerce, booking). Sayfa şablonunda rezervasyon kutusu ve bölümler paketin yuvalarıyla: <!--km:slot booking.box--> ve <!--km:slot booking.sections--> (örnek: Rezervasyon paketinin site/src/tour.njk).');
        }

        return 0;
    }
}
