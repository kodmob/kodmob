<?php

use App\Core\Content\ContentIndex;
use App\Core\Content\ContentLinks;
use App\Core\Content\Languages;
use App\Core\Contracts\Contracts;
use App\Core\Database\DatabaseMover;
use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\ValidationException;
use App\Core\Extensions\Extensions;
use App\Core\Extensions\ToolInstaller;
use App\Core\Extensions\ToolLint;
use App\Core\Extensions\ToolManifest;
use App\Core\Extensions\ToolScaffold;
use App\Core\Health\Health;
use App\Core\Http\MessageCatalog;
use App\Core\Http\UiLanguage;
use App\Core\ModuleState;
use App\Core\Security\Csp;
use App\Core\Settings\SettingsService;
use App\Core\Setup\Deploy;
use App\Core\Setup\DeployCheck;
use App\Core\Setup\FrameworkFiles;
use App\Core\Setup\FrameworkPackage;
use App\Core\Setup\Installer;
use App\Core\Setup\LocalDefaults;
use App\Core\Setup\ModuleGenerator;
use App\Core\Setup\ModuleIntent;
use App\Core\Setup\Recipes;
use App\Core\Setup\SetupController;
use App\Core\Setup\Upgrader;
use App\Core\Sites\BootCache;
use App\Core\Sites\SiteContext;
use App\Core\Sites\SiteExporter;
use App\Core\Sites\SiteRegistry;
use App\Core\Support\Clock;
use App\Core\Support\PanelUrl;
use App\Core\Support\Paths;
use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\Handoff;
use App\Modules\Auth\Services\PasswordPolicy;
use App\Modules\Content\Backup;
use App\Modules\Content\Transfer\Transfer;
use App\Modules\I18n\I18nConfig;
use App\Modules\I18n\LanguageReport;
use App\Modules\I18n\LanguageService;
use App\Modules\Media\MediaLibrary;
use App\Modules\Seo\Services\LinkChecker;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/*
 * Komutlar (SSH varsa; yoksa aynı işler /api/v1/setup ve panelden yapılır).
 * Zamanlanmış görevler modüllerdedir (Core\Hooks\Schedules); cron:
 *   * * * * * php /home/kullanici/kodmob-core/artisan schedule:run >> /dev/null 2>&1
 */

/*
 * İçerik Güvenliği Politikası (Core\Security\Csp): modüllerin dış kaynaklarıyla dosyayı (render.php) ve site kökündeki
 * .htaccess satırını eşitler, politikayı yazar.
 */
Artisan::command('kodmob:csp', function () {
    $result = Csp::sync();
    $this->line($result['policy']);
    $this->info('csp.json: '.($result['file'] ? 'güncel' : 'yazılamadı').' · .htaccess: '.match ($result['htaccess']) {
        true => 'güncel',
        false => 'yazılamadı',
        null => 'yok (yerel sunucu ya da CSP satırı bulunamadı)',
    });
})->purpose('İçerik Güvenliği Politikasını modüllerin dış kaynaklarıyla eşitler');

/*
 * Rota ve ayar önbelleği (Core\Sites\BootCache): bu sitenin (KODMOB_SITE) önbelleklerini kurar ya da siler. Canlıda
 * önbellek kendiliğinden kurulur ve dosyalar değişince silinir; komut kurulumdan hemen sonra ya da geliştirmede elle.
 */
Artisan::command('kodmob:optimize {--clear : Önbellekleri sil}', function () {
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
})->purpose('Rota ve ayar önbelleğini kurar (--clear: siler); site KODMOB_SITE ile seçilir');

Artisan::command('kodmob:admin {username} {email} {--password=} {--name=} {--manager : Müşterinin Yönetici hesabı (çekirdek ayarları görmez); varsayılan Sistem Yöneticisi} {--weak : Zayıf şifreye izin (çevrim dışı kurulum): en az '.PasswordPolicy::WEAK_MIN.' karakter yeter}', function (string $username, string $email) {
    $min = $this->option('weak') ? PasswordPolicy::WEAK_MIN : 10;
    $password = (string) $this->option('password');
    if ($password === '') {
        $password = (string) $this->secret("Şifre (en az {$min} karakter)");
        // Windows'ta gizli giriş (hiddeninput.exe) konsol kod sayfasıyla okur: ş, ı, ğ gibi
        // harfler tarayıcının gönderdiğinden farklı kaydolur ve giriş "şifre hatalı" döner.
        if (DIRECTORY_SEPARATOR === '\\' && preg_match('/[^\x20-\x7E]/', $password)) {
            $this->error('Windows konsolunda Türkçe ya da özel harfler bozuluyor. Şifreyi yalnızca İngilizce harf, rakam ve işaretlerle yazın; isterseniz sonra panelde Profilim\'den değiştirin.');

            return 1;
        }
        if ($password !== (string) $this->secret('Şifre (tekrar)')) {
            $this->error('İki şifre aynı değil; hiçbir şey değişmedi.');

            return 1;
        }
    }
    if (mb_strlen($password) < $min) {
        $this->error("Şifre en az {$min} karakter olmalı.".($min > PasswordPolicy::WEAK_MIN ? ' Çevrim dışı kurulumda kısa şifre için --weak.' : ''));

        return 1;
    }
    $user = User::query()->where('username', $username)->first() ?? new User(['username' => $username]);
    $user->fill([
        'email' => mb_strtolower($email),
        'display_name' => (string) ($this->option('name') ?: $user->display_name ?: $username),
        'password' => $password,
        'role' => $this->option('manager') ? User::ADMIN : User::DEVELOPER,
        'status' => User::ACTIVE,
        'password_changed_at' => Clock::now(),
    ])->save();
    $rol = $this->option('manager') ? 'Yönetici' : 'Sistem Yöneticisi';
    $this->info($rol.($user->wasRecentlyCreated ? ' oluşturuldu: ' : ' güncellendi: ').$user->username);

    return 0;
})->purpose('Sistem Yöneticisi (varsayılan) ya da --manager ile müşterinin Yönetici hesabını oluşturur, şifresini / e-postasını günceller');

/*
 * Şifresiz giriş (yerel ve masaüstü kurulum): tek kullanımlık, kısa süreli geçiş anahtarıyla paneli tarayıcıda açar
 * (Auth\Services\Handoff; panel `?gecis=` ile oturum açar). Canlıda (APP_ENV=production) çalışmaz.
 *   php artisan kodmob:login              ilk etkin Sistem Yöneticisi (yoksa Yönetici), varsayılan tarayıcıda
 *   php artisan kodmob:login ayse --print    bağlantıyı yazar (tarayıcı açmaz)
 */
Artisan::command('kodmob:login {username? : Yöneticinin kullanıcı adı (boşsa ilk etkin yönetici)} {--print : Bağlantıyı yaz, tarayıcıyı açma} {--ttl=120 : Bağlantının geçerlilik süresi (saniye)}', function () {
    // Masaüstü kurulum (KODMOB_MASAUSTU=1, desktop/main.mjs) canlı ayarlarla çalışır ama bilgisayarın başındakinindir: açık.
    // Bayrak .env'de değil, masaüstünün süreç ortamında: ayar önbelleği olsa da env() okur (config'e yazılırsa önbellekte donardı).
    if (app()->environment('production') && (string) env('KODMOB_MASAUSTU') !== '1') { // @phpstan-ignore larastan.noEnvCallsOutsideOfConfig
        $this->error('Şifresiz giriş canlı kurulumda kapalı (APP_ENV=production).');

        return 1;
    }
    $username = (string) $this->argument('username');
    // Önce Sistem Yöneticisi (çekirdek ayarları onda), sonra Yönetici.
    $user = User::query()->whereIn('role', [User::DEVELOPER, User::ADMIN])->where('status', User::ACTIVE)
        ->when($username !== '', static fn ($q) => $q->where('username', $username))
        ->orderByRaw('case when role = ? then 0 else 1 end', [User::DEVELOPER])->orderBy('id')->first();
    if (! $user) {
        $this->error($username !== '' ? "Etkin yönetici bulunamadı: {$username}" : 'Etkin yönetici yok: php artisan kodmob:admin <kullanıcı> <e-posta>');

        return 1;
    }
    $ttl = max(10, min(900, (int) $this->option('ttl')));
    // 127.0.0.1 yerine localhost: aynı bilgisayar, ama geçiş anahtarı (passkey) yalnızca alan adında çalışır.
    $base = (string) preg_replace('#^(https?://)127\.0\.0\.1(?=[:/]|$)#', '${1}localhost', rtrim((string) config('app.url'), '/'));
    $url = $base.PanelUrl::base().'/?gecis='.Handoff::forUser($user, 'komut satırı', $ttl);
    if ($this->option('print')) {
        $this->line($url);

        return 0;
    }
    $open = match (PHP_OS_FAMILY) {
        'Windows' => ['cmd', '/c', 'start', '""', $url],
        'Darwin' => ['open', $url],
        default => ['xdg-open', $url],
    };
    $ok = Process::run($open)->successful();
    $this->info($ok
        ? "Panel tarayıcıda açılıyor: {$user->username} (bağlantı tek kullanımlık, {$ttl} sn geçerli)."
        : 'Tarayıcı açılamadı; bağlantı için: php artisan kodmob:login --print');

    return $ok ? 0 : 1;
})->purpose('Panele şifresiz giriş: tek kullanımlık bağlantıyla tarayıcıyı açar (yerel kurulum)');

/*
 * Ayar yazma (kurulum betikleri, masaüstü kurulum sihirbazı): paneldeki ayarla aynı doğrulama (SettingDefinition).
 *   php artisan kodmob:setting site.name "Örnek Ltd."
 */
Artisan::command('kodmob:setting {key : Ayarın anahtarı (ör. site.name)} {value : Yeni değer}', function (string $key, string $value) {
    try {
        SettingsService::instance()->set($key, $value);
    } catch (Throwable $e) {
        $this->error("{$key}: ".$e->getMessage());

        return 1;
    }
    $this->info("{$key} kaydedildi.");

    return 0;
})->purpose('Bir ayarı komut satırından yazar (paneldeki doğrulamayla)');

/*
 * Yeni içerik türü iskeleti (App\Core\Setup\ModuleGenerator): tür sınıfı, yapılandırma kaydı,
 * panel menüsü/adresi (kodmob-frontend yanındaysa), test. Panel listesi, formu, yetkisi ve yedeği hemen çalışır.
 *   php artisan kodmob:module courses --label=Kurslar --singular=Kurs --icon=book
 *   php artisan kodmob:module courses --label=Kurslar --singular=Kurs --dry-run
 *   php artisan kodmob:module cars --label=Araçlar --singular=Araç --bookable=day   (rezervasyonlu: person | day | fixed | night)
 *   php artisan kodmob:module --intent=kurslar.intent.json   niyet dosyasından: amaç ve alanlar (docs/sablonlar/modul-niyeti.json)
 */
Artisan::command('kodmob:module {name? : API adı, İngilizce çoğul (products); niyet dosyası verildiyse ondan} {--label= : Çoğul etiket (Ürünler)} {--singular= : Tekil etiket (Ürün)} {--slug= : Panel adresi (urunler); boşsa etiketten} {--record= : Kayıt adı (product); boşsa addan} {--icon=layers : Panel ikonu} {--no-order : Listede sürükle-bırak sıralama olmasın} {--bookable= : Rezervasyonlu tür: person (kişi başı) | day (gün başı) | fixed (sabit fiyat) | night (gece başı oda)} {--frontend= : Ön yüz klasörü; boşsa ../kodmob-frontend} {--intent= : Niyet dosyası (JSON): amaç, etiketler, alanlar} {--dry-run : Yazmadan göster}', function (?string $name = null) {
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
})->purpose('Yeni içerik türü iskeleti: tür sınıfı, kayıt, panel menüsü, test');

/*
 * Araç paketleri (kodmob-core/extensions/<anahtar>/; App\Core\Extensions, docs/arac-paketi.md):
 *   php artisan kodmob:tool new stok-takibi --label="Stok takibi"   iskelet (modül, uç, panel sayfası, test)
 *   php artisan kodmob:tool new stok-takibi --ticari                 ücretli modül: ticari LICENSE + sözleşme şablonu
 *   php artisan kodmob:tool check stok-takibi                        tanım, uyum ve kural denetimi (klasör yolu da olur; --strict uyarıyı hata sayar)
 *   php artisan kodmob:tool list                                     kurulu ve yüklenemeyen paketler
 *   php artisan kodmob:tool pack ../explore/kodmob-stripe-integration --out=../explore/dist   paketin zip'i ve özeti
 *   php artisan kodmob:add <klasör | zip | katalogdaki anahtar>      paketi kurar (--update: üstüne yazar; ücretli
 *                                                                   paket --license=<KML1 anahtarı> ile)
 */
Artisan::command('kodmob:tool {action : new | check | list | pack} {key?} {--label= : Aracın adı} {--author= : Yazar (LICENSE ve tanım)} {--ticari : new: ücretli modül (MIT yerine ticari LICENSE + LISANS-SOZLESMESI.md şablonu)} {--path= : Paketlerin klasörü; boşsa kodmob-core/extensions} {--out= : pack: zip\'in yazılacağı klasör} {--json : pack: sonucu JSON olarak yaz} {--strict : check: kural uyarılarını (tablo öneki, yedek) hata say}', function (string $action, ?string $key = null) {
    $root = rtrim((string) $this->option('path') ?: Extensions::path(), '/\\');
    try {
        if ($action === 'list') {
            foreach (Extensions::loaded() as $name => $tool) {
                $this->line("  {$name}  {$tool->data['version']}  {$tool->data['label']} ({$tool->data['author']}, {$tool->data['license']})");
            }
            foreach (Extensions::problems() as $name => $problem) {
                $this->warn("  {$name}  yüklenmedi: {$problem}");
            }
            if (! Extensions::loaded() && ! Extensions::problems()) {
                $this->info("Kurulu araç paketi yok ({$root}).");
            }

            return 0;
        }
        if ((string) $key === '') {
            $this->error('Aracın anahtarı gerekli, ör. kodmob:tool new stok-takibi');

            return 1;
        }
        if ($action === 'new') {
            $files = ToolScaffold::create($root, $key, (string) $this->option('label'), (string) $this->option('author'), (bool) $this->option('ticari'));
            if (is_file(base_path('vendor/bin/pint'))) {
                Process::path(base_path())->run([PHP_BINARY, base_path('vendor/bin/pint'), $root.'/'.$key]);
            }
            Extensions::forget();
            $this->info("Araç iskeleti: {$root}/{$key} (".count($files).' dosya).');
            $this->line('Sıradakiler: kodmob-tool.json\'da açıklama ve yazar; `php artisan test --filter='.Str::studly($key).'`; derleme gerekmez (panel sayfası tanımın `panel`\'inde). Zip: `php artisan kodmob:tool pack '.$key.'`.');

            return 0;
        }
        if ($action === 'pack') {
            $result = ToolInstaller::pack(is_dir($key) ? $key : $root.'/'.$key, (string) $this->option('out') ?: storage_path('app/paketler'));
            if ($this->option('json')) {
                $this->line((string) json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            } else {
                $this->info("{$result['key']} {$result['version']}: {$result['file']}");
                $this->line("sha256: {$result['sha256']}");
            }

            return 0;
        }
        if ($action === 'check') {
            // Kurulu paketin klasörü anahtarla aynı olmalı; kaynak klasör (ör. explore/kodmob-stripe-integration) farklı olabilir.
            $tool = is_dir($key) ? ToolManifest::read($key, false) : ToolManifest::read($root.'/'.$key);
            $version = (string) config('kodmob.version');
            $this->info("{$tool->data['label']} {$tool->data['version']}: tanım geçerli.");
            if (! $tool->compatible($version)) {
                $this->error("Çatının {$version} sürümüyle uyumsuz ({$tool->data['kodmob']}).");

                return 1;
            }
            $this->line('Uyum: '.$tool->data['kodmob'].", çatı {$version}. Uçlar: ".($tool->routes() ? 'var' : 'yok').', tablolar: '.($tool->migrations() ? 'var' : 'yok').', panel: '.($tool->panelPages ? count($tool->panelPages).' sayfa' : 'yok').', testler: '.(is_dir($tool->dir.'/tests') ? 'var' : 'YOK').'.');

            $warnings = ToolLint::warnings($tool);
            foreach ($warnings as $warning) {
                $this->warn('Uyarı: '.$warning);
            }

            return is_dir($tool->dir.'/tests') && ! ($warnings && $this->option('strict')) ? 0 : 1;
        }
    } catch (ValidationException $e) {
        $this->error($e->getMessage());

        return 1;
    }
    $this->error("Bilinmeyen işlem: {$action} (new | check | list | pack)");

    return 1;
})->purpose('Araç paketi: iskelet, denetim, liste');

Artisan::command('kodmob:add {source : Paketin klasörü, zip\'i ya da katalogdaki anahtarı} {--update : Kurulu paketin üstüne yaz} {--path= : Paketlerin klasörü; boşsa kodmob-core/extensions} {--license= : Ücretli paketin lisans anahtarı (KML1…); bir kez verilir, kurulumda saklanır}', function (string $source) {
    try {
        $license = trim((string) $this->option('license'));
        $result = ToolInstaller::add($source, (string) $this->option('path') ?: Extensions::path(), (bool) $this->option('update'), null, false, $license !== '' ? $license : null);
    } catch (ValidationException $e) {
        $this->error($e->getMessage());

        return 1;
    }
    $this->info(($result['updated'] ? 'Güncellendi' : 'Kuruldu').": {$result['key']} {$result['version']} → {$result['dir']}");
    $this->line('Sıradakiler: `php artisan migrate` (tabloları varsa; canlıda kurulum adresi), `cd ../kodmob-frontend && npm run build` (panel sayfası), paketi yükleyin. Araç Pazarı\'nda her projede açılıp kapanır.');

    return 0;
})->purpose('Araç paketini kurar: klasör, zip ya da katalog (sha256 denetimli; ücretli paket lisans anahtarıyla)');

/*
 * Çatı paketi ve güncelleme (kökteki kodmob.json; App\Core\Setup\FrameworkFiles, docs/acik-kaynak-raporu.md §5c):
 *   php artisan kodmob:pack                              çatının dosyaları + kilit → release/kodmob-<sürüm>.zip
 *                                                        (commit'lenmemiş çatı dosyası varsa durur; --allow-dirty)
 *   php artisan kodmob:lock                              projede kurulu sürümü işaretler (kodmob.lock.json)
 *   php artisan kodmob:upgrade --from=kodmob-2.6.0.zip   projede değişmemiş çatı dosyalarını yeniler (--dry-run)
 *   php artisan kodmob:upgrade --from=../../../kodmob    zip'siz, çatının kaynak deposundan (commit'lenmiş hal; --ref)
 * `--root`: deponun kökü (boşsa kodmob-core'nin bir üstü).
 */
$frameworkRoot = static fn ($command) => rtrim((string) $command->option('root') ?: dirname(base_path()), '/\\');

Artisan::command('kodmob:pack {--out= : Paketin klasörü; boşsa <kök>/release} {--root= : Deponun kökü} {--allow-dirty : Commit\'lenmemiş çatı dosyası olsa da paketle}', function () use ($frameworkRoot) {
    $root = $frameworkRoot($this);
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
})->purpose('Çatı paketi: kodmob.json\'daki çatı dosyaları ve kilit (kodmob:upgrade bunu okur)');

Artisan::command('kodmob:lock {--force : Var olan kilidin üstüne yaz} {--root= : Deponun kökü}', function () use ($frameworkRoot) {
    try {
        $framework = FrameworkFiles::load($frameworkRoot($this));
    } catch (ValidationException $e) {
        $this->error($e->getMessage());

        return 1;
    }
    if ($framework->lock() !== null && ! $this->option('force')) {
        $this->error('kodmob.lock.json zaten var. Yeniden yazmak için --force (çatı dosyalarının şu anki hali "değişmemiş" sayılır).');

        return 1;
    }
    $files = $framework->scan();
    $framework->writeLock($files);
    $this->info('Kilit yazıldı: '.count($files)." çatı dosyası, sürüm {$framework->manifest['version']}. Değiştirilmemiş bir kurulumda çalıştırın.");

    return 0;
})->purpose('Projede kurulu çatı sürümünü işaretler (kodmob.lock.json)');

Artisan::command('kodmob:upgrade {--from= : Çatı paketi (zip, açılmış klasör ya da çatının kaynak deposu)} {--ref= : Kaynak depodan: etiket ya da commit (boşsa v<sürüm>, yoksa HEAD)} {--dry-run : Yazmadan göster} {--force : Git\'te kaydedilmemiş değişiklik varken de çalış} {--root= : Deponun kökü}', function () use ($frameworkRoot) {
    $root = $frameworkRoot($this);
    $from = (string) $this->option('from');
    if ($from === '') {
        $this->error('Paket gerekli: --from=<kodmob-x.y.z.zip ya da klasör>');

        return 1;
    }
    // Geri dönüş için: git'te kaydedilmemiş değişiklik varken güncelleme yapılmaz. Paket açılmadan önce bakılır
    // (açılan geçici klasör değişiklik sayılmasın).
    if (! $this->option('dry-run') && is_dir($root.'/.git') && ! $this->option('force')) {
        $dirty = trim(Process::path($root)->run(['git', 'status', '--porcelain'])->output());
        if ($dirty !== '') {
            $this->error('Kaydedilmemiş değişiklikler var: önce commit edin (güncellemeyi geri alabilmek için) ya da --force.');

            return 1;
        }
    }
    $temp = storage_path('framework');
    try {
        $project = FrameworkFiles::load($root);
        $package = FrameworkPackage::open($from, $temp, (string) $this->option('ref') ?: null);
        if ($package['lock']['name'] !== $project->manifest['name']) {
            throw ValidationException::field('from', "Paket başka bir çatının: {$package['lock']['name']}");
        }
        // Yükseltici önce kendini yeniler: planı yeni sürümün kuralı çıkarsın (ör. 4.11'de eski modüllerin taşınması).
        // Paketteki Upgrader projedekinden farklıysa yerine konur ve komut yeni süreçte yeniden çalışır; denemede
        // ya da hata olursa eski hali geri yazılır. (Ağaç yukarıda temiz bulundu: alt süreç --force ile.)
        $self = 'kodmob-core/app/Core/Setup/Upgrader.php';
        $fresh = $package['dir'].'/'.$self;
        $mine = $root.'/'.$self;
        if (getenv('KODMOB_UPGRADER_FRESH') !== '1' && is_file($fresh) && is_file($mine) && hash_file('sha256', $fresh) !== hash_file('sha256', $mine)) {
            $original = (string) file_get_contents($mine);
            copy($fresh, $mine);
            $this->line('Yükseltici paketteki sürümüyle yenilendi; plan onunla çıkar.');
            $argv = [PHP_BINARY, 'artisan', 'kodmob:upgrade', '--from='.(realpath($from) ?: $from), '--force', '--root='.$root];
            if ((string) $this->option('ref') !== '') {
                $argv[] = '--ref='.$this->option('ref');
            }
            if ($this->option('dry-run')) {
                $argv[] = '--dry-run';
            }
            $run = Process::path(base_path())->env(['KODMOB_UPGRADER_FRESH' => '1'])->forever()
                ->run($argv, fn (string $type, string $output) => $this->output->write($output));
            if ($this->option('dry-run') || ! $run->successful()) {
                file_put_contents($mine, $original);
            }
            if ($package['temp']) {
                File::deleteDirectory($package['dir']);
            }

            return $run->exitCode() ?? 1;
        }
        $upgrader = new Upgrader($project, $package);
        $plan = $upgrader->plan();
    } catch (ValidationException $e) {
        $this->error($e->getMessage());

        return 1;
    }
    $labels = [
        'update' => 'güncellenir', 'add' => 'eklenir', 'delete' => 'silinir',
        'conflict' => 'çakışma: projede değişmiş, yenisi yanına (.kodmob-new)',
        'keep' => 'projede değişmiş, çatıda aynı (dokunulmaz)',
        'merge' => 'birleştirilir: çatının yeni satırları sona eklenir (.gitignore; projenin satırları kalır)',
        'regenerate' => 'üretilen dosya, yenisi yazılır: sonra php artisan kodmob:messages',
        'orphan' => 'çatıdan kalktı ama projede değişmiş (elle silin)',
        'removed' => 'projede silinmiş (eklenmez)',
        'adopt' => 'eski resmî modülün dosyası: projede kullanıldığı için paket olarak extensions/\'a taşınır',
    ];
    $from = $project->lock()['version'] ?? '?';
    $this->line("Çatı {$from} → {$package['lock']['version']}".(isset($package['ref']) ? " (kaynak depo, {$package['ref']})" : ''));
    foreach ($plan as $step) {
        $this->line(sprintf('  %-10s %s', $step['action'], $step['path'].(isset($step['to']) ? ' → '.$step['to'] : '')));
    }
    // 4.11: çatıyla gelen modüller Keşfet paketi oldu. Taşınanlar ve silinenler (kullanılmıyordu) ayrıca söylenir.
    $legacy = static fn (string $action) => array_values(array_unique(array_filter(array_map(
        static fn ($step) => $step['action'] === $action && preg_match('#^'.preg_quote(Upgrader::LEGACY_MODULES, '#').'([a-z][a-z0-9-]*)/#', $step['path'], $m) ? $m[1] : null,
        $plan,
    ))));
    if ($adopted = $legacy('adopt')) {
        $this->line('  Paket olarak taşınan modüller (kodmob-core/extensions): '.implode(', ', $adopted).'. Güncellemeleri artık Keşfet\'ten: php artisan kodmob:add <anahtar> --update');
    }
    if ($dropped = $legacy('delete')) {
        $this->line('  Kullanılmadığı için kalkan modüller: '.implode(', ', $dropped).'. Panelden eklediyseniz: php artisan kodmob:add <anahtar> (tablolar ve veri yerinde kalır)');
    }
    $counts = array_count_values(array_column($plan, 'action'));
    foreach ($labels as $action => $label) {
        if (! empty($counts[$action])) {
            $this->line("  {$counts[$action]} dosya {$label}");
        }
    }
    $cleanup = static function () use ($package) {
        if ($package['temp']) {
            File::deleteDirectory($package['dir']);
        }
    };
    if ($this->option('dry-run')) {
        $cleanup();
        $this->info('Deneme: hiçbir dosya yazılmadı.');

        return 0;
    }
    $upgrader->apply($plan);
    $cleanup();
    $this->info("Çatı {$package['lock']['version']} sürümüne güncellendi.");
    $this->line('Sıradakiler (docs/rehber/guncelleme.md):');
    if (is_file($root.'/kodmob.project.json')) {
        $this->line('  0. projenin paketleri: node kodmob-frontend/scripts/project-deps.mjs apply (kodmob.project.json; bağımlılık dosyalarının .kodmob-new\'i burada çözülür)');
    }
    $this->line('  1. kodmob-core:     composer install && php artisan migrate');
    $this->line('  2. üretilenler:    php artisan kodmob:messages && php artisan kodmob:contracts');
    $this->line('  3. testler:        php artisan test · kodmob-frontend: npm ci && npm test');
    $this->line('  4. sürüm notları:  CHANGELOG.md "Yükseltme" başlıkları; araç paketlerinin "kodmob" uyum aralığı');
    if (! empty($counts['conflict'])) {
        $this->warn('Çakışmalar: *.kodmob-new dosyalarını kendi dosyanızla birleştirip silin.');
    }

    return 0;
})->purpose('Çatıyı yeni sürüme günceller; projenin dosyalarına ve projede değişmiş çatı dosyalarına dokunmaz');

/*
 * Canlıya yüklemeden sonra (docs/gelistirici/06-yayin.md; paket: node build.mjs → release/<profil>-<sürüm>-canli.zip):
 *   php artisan kodmob:deploy            tablolar (çatı, paketler, alt projeler), derlenen yapılandırmalar, sayfa
 *                                        önbelleği; sonra denetim (kurulum adresinin yaptığı, SSH'la)
 *   php artisan kodmob:deploy --check    yalnızca denetim: sunucu, .env, paket uyumu, tablolar, yazma izinleri, cron
 *   --json                               sonuç JSON (izleme için); hata varsa çıkış kodu 1
 */
Artisan::command('kodmob:deploy {--check : Yalnızca denetle, hiçbir şey yazma} {--json : Sonucu JSON olarak yaz}', function () {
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
})->purpose('Canlıya yüklemeden sonra: tablolar ve derlenenler, ardından denetim (--check: yalnızca denetim)');

/*
 * Yeni projenin yerel kurulumu (App\Core\Setup\Installer): .env, anahtarlar, SQLite, tablolar, ilk yönetici,
 * projenin profili ve kilit. Var olan .env'e ve anahtarlara dokunmaz (--local yerel değerleri yeniden yazar).
 *   php artisan kodmob:install --profile=benim-sitem
 *   php artisan kodmob:install --admin=ayse --email=ayse@ornek.com --password=… --no-interaction
 */
Artisan::command('kodmob:install {--profile= : Projenin profili (başlangıçtan kopyalanır), ör. benim-sitem} {--recipe= : Başlangıç tarifi (yeni profile): corporate, ecommerce, office, reservation, mini} {--target=web : web, desktop ya da both} {--mobile : Mobil uygulama da (Android + iOS; web hedefiyle)} {--name= : Uygulamanın görünen adı (masaüstü penceresi, mobil uygulama, kurulum)} {--admin= : İlk yöneticinin kullanıcı adı} {--email= : İlk yöneticinin e-postası} {--password= : İlk yöneticinin şifresi (boşsa rastgele)} {--url=http://127.0.0.1:8090 : Yerel adres} {--local : Var olan .env\'e de yerel değerleri yaz} {--no-database : Tabloları ve yöneticiyi kurma} {--root= : Deponun kökü}', function () use ($frameworkRoot) {
    $root = $frameworkRoot($this);
    $installer = new Installer($root);
    $step = fn (array $lines) => array_map(fn ($line) => $this->line("  ✓ {$line}"), $lines);
    try {
        $this->info('Kodmob kurulumu');
        $step($installer->env((string) $this->option('url'), (bool) $this->option('local')));
        if ($profile = (string) $this->option('profile')) {
            $step($installer->profile($profile, (string) $this->option('recipe') ?: null, (string) $this->option('target') ?: 'web', (string) $this->option('name') ?: null, (bool) $this->option('mobile')));
        } elseif ($this->option('recipe')) {
            throw ValidationException::field('tarif', 'Tarif yeni bir profile uygulanır: --profile=<ad> de verin.');
        }
    } catch (ValidationException $e) {
        $this->error($e->getMessage());

        return 1;
    }

    if (! $this->option('no-database')) {
        // Ayrı süreç: yeni .env (SQLite, anahtarlar) okunsun.
        $artisan = static fn (array $args) => Process::path($installer->api())->timeout(300)->run([PHP_BINARY, 'artisan', ...$args]);
        $migrate = $artisan(['migrate', '--force']);
        if (! $migrate->successful()) {
            $this->error('Tablolar kurulamadı: '.trim($migrate->errorOutput() ?: $migrate->output()));

            return 1;
        }
        $this->line('  ✓ tablolar kuruldu');
        // Kişisel yerel ayar (~/.kodmob/yerel.json): her projede aynı yönetici; komut satırı üstündedir.
        $local = LocalDefaults::read();
        if ($local) {
            $this->line('  ✓ kişisel yerel ayar: '.LocalDefaults::path());
        }
        $username = (string) $this->option('admin') ?: ($local['admin'] ?? '') ?: (string) $this->ask('İlk yöneticinin kullanıcı adı', 'yonetici');
        $email = (string) $this->option('email') ?: ($local['email'] ?? '') ?: (string) $this->ask('İlk yöneticinin e-postası', $username.'@example.com');
        // Kişisel yerel ayarın şifresi kısa olabilir (LocalDefaults::password); komut satırındaki kurala uyar.
        [$password, $weak] = LocalDefaults::password((string) $this->option('password'), $local);
        $generated = $password === '';
        if ($generated) {
            $password = Str::password(16, symbols: false);
        }
        $admin = $artisan(['kodmob:admin', $username, $email, '--password='.$password, ...($weak ? ['--weak'] : [])]);
        if (! $admin->successful()) {
            $this->error('Yönetici oluşturulamadı: '.trim($admin->errorOutput() ?: $admin->output()));

            return 1;
        }
        $this->line("  ✓ yönetici: {$username}");
        if ($generated) {
            // Şifre ekrana basılmaz (günlüğe, ekran kaydına düşmesin): panele şifresiz giriş komutla.
            $this->warn('    Şifre rastgele üretildi ve gösterilmedi. Panele giriş: php artisan kodmob:login');
            $this->line('    Her projede aynı yerel yönetici için bir kez: '.(LocalDefaults::path() ?? '~/.kodmob/yerel.json')
                .' → {"admin": "…", "email": "…", "password": "…"}');
        }
    }
    if ($lock = $installer->lock()) {
        $this->line("  ✓ {$lock}");
    }
    $this->newLine();
    $this->info('Sıradakiler: cd ../kodmob-frontend && npm ci && npm run start');
    if (in_array((string) $this->option('target'), ['desktop', 'both'], true)) {
        $this->line('Masaüstü: cd ../kodmob-frontend && npm run desktop (pencerede dene) · npm run desktop:pack (Kurulum.exe)');
    }
    if ($this->option('mobile')) {
        $this->line('Mobil: cd ../kodmob-frontend && npm run mobile (ilk kurulum) · npm run mobile:android (APK) · npm run mobile:android:pack (mağaza)');
    }
    $this->line('Panel: '.rtrim((string) $this->option('url'), '/').'/panel/ · Site: '.rtrim((string) $this->option('url'), '/').'/');

    return 0;
})->purpose('Yeni projenin yerel kurulumu: .env, anahtarlar, SQLite, tablolar, ilk yönetici, profil, kilit');

/*
 * Başlangıç tarifleri (App\Core\Setup\Recipes; resources/recipes/*.json): liste ve denetim. Sihirbaz (`npm run new`)
 * dosyaları kendisi okur; bu komut tariflerin çatının modülleriyle uyumunu denetler.
 *   php artisan kodmob:recipes            php artisan kodmob:recipes --json
 */
Artisan::command('kodmob:recipes {--json : Listeyi JSON olarak yaz} {--root= : Deponun kökü}', function () use ($frameworkRoot) {
    $recipes = new Recipes($frameworkRoot($this));
    $all = $recipes->all();
    if ($this->option('json')) {
        $this->line((string) json_encode($all, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

        return 0;
    }
    $bad = 0;
    foreach ($all as $r) {
        $problems = $recipes->problems($r);
        $bad += count($problems);
        $this->line(sprintf('  %-12s %-22s %s', $r['key'], $r['label'], implode(', ', $r['modules']) ?: '—'));
        foreach ($problems as $p) {
            $this->error('    '.$p);
        }
    }

    return $bad ? 1 : 0;
})->purpose('Başlangıç tarifleri: liste ve modül uyumu denetimi');

/*
 * Var olan projeye hedef eklemek (proje ortasında; sihirbaz `npm run new` var olan projede bunu çağırır): etkin
 * profile mobil uygulama ya da masaüstü programı. Var olan ayar ezilmez. `status`: hangi hedefler ekli.
 *   php artisan kodmob:target mobile --name="Mağazam"
 *   php artisan kodmob:target desktop
 *   php artisan kodmob:target status --json
 */
Artisan::command('kodmob:target {kind : mobile, desktop ya da status} {--name= : Uygulamanın görünen adı (boşsa profilin adından)} {--json : Durumu JSON olarak yaz} {--root= : Deponun kökü}', function () use ($frameworkRoot) {
    $root = $frameworkRoot($this);
    $profile = (new Installer($root))->activeProfile();
    if ($profile === null) {
        $this->error('Etkin profil yok (kodmob-frontend/profile.js). Yeni proje için: cd kodmob-frontend && npm run new');

        return 1;
    }
    $dir = $root.'/kodmob-frontend/src/profiles/'.$profile;
    $recipes = new Recipes($root);
    $kind = (string) $this->argument('kind');
    $name = trim((string) $this->option('name')) ?: ucwords(str_replace('-', ' ', $profile));
    try {
        $done = match ($kind) {
            'status' => null,
            'mobile' => [$recipes->addMobile($dir, $name)],
            'desktop' => $recipes->addDesktop($dir, $name),
            default => throw ValidationException::field('kind', 'Hedef mobile, desktop ya da status olmalı.'),
        };
    } catch (ValidationException $e) {
        $this->error($e->getMessage());

        return 1;
    }
    if ($done === null) {
        $state = ['profile' => $profile] + $recipes->targets($dir);
        $this->line($this->option('json') ? (string) json_encode($state) : sprintf('%s · masaüstü: %s · mobil: %s', $profile, $state['desktop'] ? 'var' : 'yok', $state['mobile'] ? 'var' : 'yok'));

        return 0;
    }
    foreach ($done as $line) {
        $this->info('✓ '.$line);
    }

    return 0;
})->purpose('Var olan projeye mobil uygulama ya da masaüstü programı ekler (status: hangileri ekli)');

/*
 * Uçtan uca test veritabanını sıfırlar (kodmob-frontend: `npm run e2e`). Yalnızca `.e2e` klasöründeki SQLite
 * dosyasında çalışır: ortam değişkenleri PHP'ye geçmemişse yerel MySQL'e asla dokunmaz. Boş şema,
 * derlemedeki bütün diller yayında, verilen şifreyle `e2e` yöneticisi.
 */
Artisan::command('kodmob:e2e-reset {--password=} {--off= : kapalı başlayan araçlar, virgülle}', function () {
    $database = (string) config('database.connections.sqlite.database');
    if (app()->environment('production') || config('database.default') !== 'sqlite' || ! preg_match('#[\\\\/]\.e2e[\\\\/][^\\\\/]+\.sqlite$#', $database)) {
        $this->error('Durduruldu: bu komut yalnızca .e2e klasöründeki SQLite test veritabanında çalışır (şu an: '.config('database.default').' '.$database.').');

        return 1;
    }
    $password = (string) $this->option('password');
    if (mb_strlen($password) < 10) {
        $this->error('--password en az 10 karakter olmalı.');

        return 1;
    }
    $this->callSilently('migrate:fresh', ['--force' => true]);
    // Araç Pazarı'nda kapatılmış araçlar (dosyada) da sıfırlanır: her koşu bütün araçlar açık başlar, `--off`'takiler
    // kapalı (e2e/run.mjs: profilin modül listesinde olmayan paketler; senaryosu kendisi açar).
    @unlink(storage_path('framework/modules.json'));
    ModuleState::forget();
    foreach (array_filter(array_map('trim', explode(',', (string) $this->option('off')))) as $key) {
        ModuleState::set($key, false);
    }
    I18nConfig::compile();
    foreach (Languages::all() as $language) {
        if (! $language['active']) {
            (new LanguageService)->update($language['code'], ['active' => true]);
        }
    }
    I18nConfig::compile();
    User::query()->create([
        'username' => 'e2e', 'email' => 'e2e@kodmob.test', 'display_name' => 'E2E Test',
        'password' => $password, 'role' => User::DEVELOPER, 'status' => User::ACTIVE, 'password_changed_at' => Clock::now(),
    ]);
    $this->info('E2E veritabanı hazır: '.implode(', ', array_column(Languages::all(), 'code')));

    return 0;
})->purpose('Uçtan uca test veritabanını sıfırlar (yalnızca .e2e SQLite)');

// Dil kaydını sitenin derlemesiyle eşitler ve render.php'nin kopyasını yazar (deploy:local sonunda çalışır).
Artisan::command('kodmob:i18n', function () {
    if (! I18nConfig::compile()) {
        $this->error('Dil yapılandırması yazılamadı (günlüğe bakın).');

        return 1;
    }
    foreach (Languages::all() as $l) {
        $this->line(sprintf('%s %-6s önek %-4s %s%s', $l['default'] ? '*' : ' ', $l['code'], $l['prefix'] === '' ? '—' : $l['prefix'], $l['active'] ? 'yayında' : 'pasif', $l['default'] ? ' (varsayılan)' : ''));
    }

    return 0;
})->purpose('Dil kaydını sitenin derlemesiyle eşitler (önek, varsayılan dil, yeni diller)');

/*
 * Sistem Sağlığı (paneldeki ekranın aynısı; Core\Health): kartlar ve bulgular. Çıkış: 0 kritik bulgu yok,
 * 1 kritik var. `--json` makine için (izleme, CI).
 */
Artisan::command('kodmob:health {--json : Raporu JSON olarak yazar}', function () {
    $report = Health::report();
    if ($this->option('json')) {
        $this->line((string) json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

        return $report['level'] === 'critical' ? 1 : 0;
    }
    $marks = ['critical' => 'KRİTİK', 'warn' => 'dikkat', 'info' => 'bilgi '];
    foreach ($report['sections'] as $s) {
        $this->line(sprintf('<options=bold>%s</> · %s', $s['title'], ['ok' => 'iyi', 'warn' => 'dikkat', 'critical' => 'KRİTİK'][$s['level']] ?? $s['level']));
        foreach ($s['rows'] as $r) {
            $this->line(sprintf('    %s: %s', $r['label'], $r['value']));
        }
        foreach ($s['flags'] as $f) {
            $this->line(sprintf('  %s  %s%s', $marks[$f['level']] ?? $f['level'], $f['text'], $f['fix'] !== '' ? ' → '.$f['fix'] : ''));
        }
    }
    $this->info(['ok' => 'Sistem iyi durumda.', 'warn' => 'Dikkat gerektiren bulgu var.', 'critical' => 'Kritik bulgu var.'][$report['level']] ?? '');

    return $report['level'] === 'critical' ? 1 : 0;
})->purpose('Sistem Sağlığı: sunucu, güvenlik, hız, veritabanı, depolama, arka plan, modüllerin kartları (kritikse 1 döner)');

/*
 * Çoklu dil ve bağlantı denetimi (Çoklu Dil > Sağlık; build.mjs paketten önce çalıştırır). İçerikteki
 * bağlantılar yeniden denetlenir. Çıkış: 0 sorun yok ya da yalnızca uyarı/bilgi, 1 hata var (paket durur),
 * 2 denetlenemedi (veritabanı yok).
 */
Artisan::command('kodmob:links', function () {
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
})->purpose('Çoklu dil ve bağlantı denetimi (hata varsa 1 döner; paketten önce)');

/*
 * İçerik türlerinin dil indeksi (content_locales) JSON'dan baştan. İndeks kendini onarır (boş tür / yeni dil ilk
 * okumada kurulur); veritabanına elle yazıldıysa ya da şüphe varsa. Alt site: KODMOB_SITE=<anahtar>.
 */
Artisan::command('kodmob:reindex', function () {
    $this->info(sprintf('%d kayıt indekslendi.', ContentIndex::rebuild()));
    $this->info(sprintf('%d kaydın ilişkileri yazıldı.', ContentLinks::rebuild()));
})->purpose('İçerik türlerinin indeksini (adres, liste, süzme, arama) ve ilişkilerini kayıtlardan yeniden kurar');

Artisan::command('kodmob:export {file} {--media=} {--personal : Kişisel veri taşıyan modül tabloları da (görevler, talepler, aboneler)}', function (string $file) {
    $backup = (new Backup)->export((bool) $this->option('personal'));
    @mkdir(dirname($file), 0755, true);
    file_put_contents($file, json_encode($backup, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    $copied = 0;
    if ($media = $this->option('media')) {
        // İçeriğin kullandığı görsellerin asılları (geri yükleme backups/media/ klasöründen alır).
        @mkdir($media, 0755, true);
        foreach ((array) $backup['media'] as $id => $item) {
            $row = MediaLibrary::find((int) $id);
            if ($row && is_file($source = MediaLibrary::filePath($row))) {
                copy($source, rtrim($media, '/\\').'/'.$row['file']);
                $copied++;
            }
        }
    }
    $this->info('Yedek: '.json_encode($backup['counts'], JSON_UNESCAPED_UNICODE).' · '.$copied.' görsel');

    return 0;
})->purpose('İçeriği Kodmob yedeği olarak dışa aktarır (isteğe bağlı görsel asıllarıyla)');

Artisan::command('kodmob:import {file?} {--media=} {--as=} {--personal : Yedekteki kişisel kayıtlar da yazılır (mevcutların yerine geçer)}', function (?string $file = null) {
    $file ??= Backup::dir().'/'.SetupController::SEED;
    if (! is_file($file)) {
        $this->error('Yedek dosyası yok: '.$file);

        return 1;
    }
    if ($media = $this->option('media')) {
        // Görsel asılları backups/media/ klasörüne kopyalanır (geri yükleme oradan alır).
        @mkdir(Backup::mediaDir(), 0755, true);
        foreach (glob(rtrim($media, '/\\').'/*') ?: [] as $source) {
            if (is_file($source)) {
                copy($source, Backup::mediaDir().'/'.basename($source));
            }
        }
    }
    $user = $this->option('as') ? User::query()->where('username', $this->option('as'))->first() : User::query()->where('role', User::ADMIN)->orderBy('id')->first();
    if ($user) {
        Auth::setUser($user);
    }
    $result = (new Backup)->import((array) json_decode((string) file_get_contents($file), true), (bool) $this->option('personal'));
    $this->info('İçerik: '.json_encode($result['counts'], JSON_UNESCAPED_UNICODE));
    $this->info(sprintf('Görseller: %d alındı, %d mevcut, %d bulunamadı', $result['media']['downloaded'], $result['media']['reused'], count($result['media']['failed'])));
    foreach ($result['media']['failed'] as $name) {
        $this->warn('  bulunamadı: '.$name);
    }
    $this->line('Önceki durumun yedeği: '.$result['snapshot']);

    return 0;
})->purpose('Kodmob yedeğini (JSON) içe aktarır; mevcut içerik çöpe taşınır');

/*
 * Aktarım (docs/aktarim-raporu.md): seçilen birimleri dışa aktarır ya da başka sitenin dosyasını birleştirerek içe
 * aktarır (aynı anahtar güncellenir, yeni eklenir, dosyada olmayana dokunulmaz). Birimler: `units`.
 *
 *   php artisan kodmob:transfer units
 *   php artisan kodmob:transfer export aktarim.json --only=content:projects,part:news
 *   php artisan kodmob:transfer plan aktarim.json            (yazmaz)
 *   php artisan kodmob:transfer import aktarim.json [--only=…] [--personal]
 */
Artisan::command('kodmob:transfer {action : units | export | plan | import} {file?} {--only= : Birim anahtarları, virgülle} {--personal : Kişisel veri taşıyan birimler de}', function (string $action, ?string $file = null) {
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
})->purpose('Aktarım: seçilen içerik / modül verisini dışa aktarır ya da birleştirerek içe aktarır');

/*
 * Siteyi başka veritabanına taşır (SQLite, MySQL/MariaDB, PostgreSQL arasında):
 *   php artisan kodmob:db-move --to="pgsql://kullanici:sifre@127.0.0.1:5432/kodmob"
 *   php artisan kodmob:db-move --to="sqlite:C:/yol/site.sqlite"
 * Şifre komut geçmişinde kalmasın diye hedef KODMOB_DB_MOVE_TO ortam değişkeniyle de verilebilir.
 * Bitince kodmob-core/.env'de DB_* hedefe çevrilir (komut değiştirmez).
 */
Artisan::command('kodmob:db-move {--to= : Hedef veritabanı adresi} {--force : Hedefteki tabloları silip baştan kur}', function () {
    $url = (string) ($this->option('to') ?: getenv('KODMOB_DB_MOVE_TO') ?: '');
    if ($url === '') {
        $this->error('Hedef gerekli: --to="pgsql://kullanici:sifre@sunucu:5432/veritabani" (ya da KODMOB_DB_MOVE_TO).');

        return 1;
    }
    try {
        $target = DatabaseMover::connectionFromUrl($url);
        $this->info(sprintf('Kaynak: %s (%s) → hedef: %s (%s)', config('database.default'), DB::connection()->getDatabaseName(), $target['driver'], $target['database']));
        $counts = (new DatabaseMover)->move((string) config('database.default'), $target, (bool) $this->option('force'), fn (string $table, int $rows) => $this->line(sprintf('  %-28s %8d satır', $table, $rows)));
    } catch (DomainException $e) {
        $this->error($e->getMessage());

        return 1;
    }
    $this->info(sprintf('Bitti: %d tablo, %d satır. Şimdi kodmob-core/.env\'de DB_CONNECTION ve DB_* değerlerini hedefe çevirin.', count($counts), array_sum($counts)));

    return 0;
})->purpose('Siteyi başka veritabanına taşır (SQLite, MySQL/MariaDB, PostgreSQL)');

/*
 * Alt siteler (çok site; App\Core\Sites\SiteRegistry). Panelde: Yönetim > Siteler (ana site).
 *   php artisan kodmob:site list
 *   php artisan kodmob:site create demo --name=Demo --domain=demo.kodmob.com --admin=yonetici --email=a@b.com
 *       [--domain=… (birden çok)] [--url=https://…] [--modules=blog,briefs] [--db="pgsql://k:s@sunucu:5432/vt"] [--schema=demo]
 *       (şifre sorulur; --password ile de verilir. --db yoksa SQLite: storage/sites/<anahtar>/database.sqlite)
 *   php artisan kodmob:site migrate [demo]     sürüm güncellemesinden sonra (anahtarsız: hepsi)
 *   php artisan kodmob:site remove demo        kayıttan çıkarır, veriler kalır
 *   php artisan kodmob:site export demo --to=C:/paket [--db="mysql://…"]   ayrı kuruluma dışa alma (OKUBENI.txt)
 * Bir alt sitede komut: KODMOB_SITE=demo php artisan …
 */
Artisan::command('kodmob:site {action : list | create | migrate | remove | export} {key?} {--to= : export: hedef klasör} {--name=} {--domain=*} {--url=} {--modules=} {--db=} {--schema=} {--admin=} {--email=} {--password=}', function (string $action, ?string $key = null) {
    try {
        if ($action === 'list') {
            $sites = SiteRegistry::list();
            if (! $sites) {
                $this->line('Alt site yok. Kayıt: '.SiteRegistry::file());

                return 0;
            }
            $this->table(['Anahtar', 'Ad', 'Alan adları', 'Veritabanı', 'Durum'], array_map(static fn ($s) => [
                $s['key'], $s['name'], implode(', ', $s['domains']), $s['db']['driver'].(isset($s['db']['database']) ? ' · '.$s['db']['database'] : ''),
                $s['status']['error'] ?: ($s['status']['pending'] ? $s['status']['pending'].' migration bekliyor' : ($s['status']['admins'] ? 'hazır' : 'yönetici yok')),
            ], $sites));

            return 0;
        }
        if ($action === 'migrate') {
            $failed = 0;
            foreach (SiteRegistry::migrate($key) as $result) {
                $result['ok'] ? $this->info("{$result['key']}: tamam") : $this->error("{$result['key']}: {$result['output']}");
                $failed += $result['ok'] ? 0 : 1;
            }

            return $failed ? 1 : 0;
        }
        if ($action === 'export') {
            $r = SiteExporter::export((string) $key, (string) $this->option('to'), $this->option('db') ?: null);
            $this->info("{$key} dışa alındı: {$r['dir']} (veritabanı: {$r['database']}, {$r['media']} görsel, {$r['storage']} depolama dosyası). Adımlar: OKUBENI.txt");

            return 0;
        }
        if ($action === 'remove') {
            $site = SiteRegistry::remove((string) $key);
            $this->info("{$site['key']} kayıttan çıkarıldı. Veriler yerinde: storage/sites/{$site['key']} (yeniden create ile geri gelir).");

            return 0;
        }
        if ($action !== 'create') {
            $this->error('Bilinmeyen işlem: list, create, migrate, remove ya da export.');

            return 1;
        }
        $db = ['driver' => 'sqlite'];
        if ($url = (string) $this->option('db')) {
            $c = DatabaseMover::connectionFromUrl($url);
            $db = array_filter(['driver' => $c['driver'], 'host' => $c['host'] ?? null, 'port' => $c['port'] ?? null, 'database' => $c['database'], 'username' => $c['username'] ?? null, 'password' => $c['password'] ?? null]);
        }
        if ($schema = (string) $this->option('schema')) {
            $db['schema'] = $schema;
        }
        $password = (string) $this->option('password') ?: (string) $this->secret('İlk yöneticinin şifresi (en az 10 karakter)');
        $site = SiteRegistry::create([
            'key' => (string) $key,
            'name' => (string) ($this->option('name') ?: $key),
            'domains' => (array) $this->option('domain'),
            'url' => (string) $this->option('url'),
            'modules' => $this->option('modules') !== null ? array_filter(array_map('trim', explode(',', (string) $this->option('modules')))) : null,
            'db' => $db,
            'admin' => ['username' => (string) $this->option('admin'), 'email' => (string) $this->option('email'), 'password' => $password],
        ]);
        $this->info("{$site['key']} kuruldu: ".implode(', ', $site['domains']).' ('.$site['db']['driver'].').');
        $this->line('Alan adını sunucuda ana siteyle aynı klasöre yönlendirin (Hostinger: alt alan adı ya da takma alan adı → public_html).');

        return 0;
    } catch (DomainException $e) {
        $this->error($e->getMessage());
        foreach ((array) ($e->details()['fields'] ?? []) as $field => $message) {
            $this->line("  {$field}: {$message}");
        }

        return 1;
    }
})->purpose('Alt siteler: list, create, migrate, remove, export');

/*
 * Çatının sözleşmesi (App\Core\Contracts; docs/done-sozlesme-raporu.md §4.1): modüller, uçlar, yetkiler, ayarlar, olaylar,
 * zamanlanmış görevler ve OpenAPI → docs/contracts/. Uç ya da yetki değişince yeniden üretilip commit edilir;
 * ContractsTest depodakiyle karşılaştırır. `--check`: farklıysa hata (CI).
 */
Artisan::command('kodmob:contracts {--check : Depodakiyle aynı değilse hata} {--root= : Deponun kökü}', function () use ($frameworkRoot) {
    $dir = $frameworkRoot($this).'/docs/contracts';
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
})->purpose('Çatının sözleşmesi ve OpenAPI belgesi (docs/contracts)');

/*
 * Sunucu mesajlarının kataloğu (App\Core\Http\MessageCatalog): her sabit mesaj ve kodu → resources/messages.json. Çok
 * dilli panelin çeviri dosyası (frontend-lang.json) bunu kullanır. Yeni mesaj eklenince yeniden üretilir; MessagesTest
 * depodakiyle karşılaştırır.
 */
Artisan::command('kodmob:messages {--check : Depodakiyle aynı değilse hata} {--packages : Kurulu paketlerin messages.en.json\'unu günceller (eksikler boş)}', function () {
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
})->purpose('Sunucu mesajlarının kodlu kataloğu (resources/messages.json; çok dilli panel)');
