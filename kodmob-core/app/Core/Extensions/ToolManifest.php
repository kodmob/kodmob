<?php

namespace App\Core\Extensions;

use App\Core\Exceptions\ValidationException;
use App\Core\Http\MessageCatalog;
use App\Core\ModuleDescriptor;

/**
 * Modülün tanımı (`kodmob-tool.json`; docs/arac-paketi.md): Kodmob'un ve topluluğun paketleri aynı biçimde; çatının
 * modülleri de (`app/Modules/<Klasör>/`; farkı `framework()`'te, kaydı Core\ModuleDescriptor). Paketin klasörü:
 *
 *   kodmob-tool.json   key, label, description, version, kodmob (uyumlu çatı), author, license, namespace, module
 *   php/               ad alanının kökü (PSR-4): Module sınıfı, controller'lar; php/routes.php (isteğe bağlı)
 *   database/migrations/   (isteğe bağlı) tablolar
 *   "panel": [...]     (isteğe bağlı) panel sayfaları: hazır ES modülü (`script`; panel SDK'sını içe aktarır) ve düz
 *                      HTML + Alpine şablon (`template`) `panel/` altında; panel açılırken öğrenir (GET /v1/extensions).
 *                      Kaynak `panel/src/`'de olabilir (kodmob-frontend `npm run module:build`)
 *   "site": {"routes": [...]}  (isteğe bağlı) site sayfaları: ad, dil başına adres, başlık, açıklama, bölgeler; dil
 *                      başına HTML parçası `site/<sayfa>.<dil>.html` (kaynak `site/src/<sayfa>.njk`, module:build),
 *                      isteğe bağlı `site/<sayfa>.js` ve `.css` (Site\Render\ModulePages)
 *   "panel_shell": {"script", "topbar"?, "style"?}  (isteğe bağlı) panelin her sayfasında: girişten sonra bir kez
 *                      yüklenen ES modülü (dışa açtığı işlevler Alpine bileşeni olur) ve üst bardaki yuvaya giren HTML
 *                      parçası (`topbar`); ör. Birlikte çalışma'nın avatarları. Dosyalar `panel/` altında
 *   "types": {...}     (isteğe bağlı) içerik türlerinin panel tanımı: modül sınıfının `contentTypes()`'ındaki türün adı →
 *                      profilin panel.js `TYPES` biçimi (label, singular, newLabel, icon, slug, record, can, orderable,
 *                      guide); panel menüsü, adresleri ve düzenleyicisi (GET /v1/extensions). Sitedeki sayfası
 *                      `site.routes`'ta `"dynamic": "<kayıt adı>"`
 *   "account": [...]   (isteğe bağlı) üye paneli sayfaları (Hesabım; Site üyeliği modülü sunar): anahtar, parça
 *                      (`site/<page>.<dil>.html`), ad, ikon, koşul (`can`: ACCOUNT_CAN), sıra
 *   "app": [...]       (isteğe bağlı; 6.0, K63) app'in sayfaları: anahtar, adres ve ad (Türkçe ve İngilizce), ikon, bölüm
 *                      (`section`: app'in bölümü ya da paketin kendi bölümü), koşul (`can`: APP_CAN ya da yetki), hazır ES
 *                      modülü (`script`; SDK'yı içe aktarır) ve şablon (`template`; `{lang}` ile dil başına) `app/`
 *                      altında; app açılırken öğrenir (GET /v1/extensions), sayfa ilk açıldığında yükler
 *   tests/             PHP testleri · README.md · LICENSE
 *
 * Anahtar klasörün adıdır; çatının modül anahtarlarıyla çakışamaz. Uyum: `"kodmob": ">=6.0 <7"` (boşlukla
 * ayrılmış koşullar: >=, >, <=, <, =, ^). İsteğe bağlı `"requires": ["commerce"]`: paket o modüle takılır,
 * o açık değilken kapalıdır.
 */
final class ToolManifest
{
    public const FILE = 'kodmob-tool.json';

    public const KEY = '/^[a-z][a-z0-9-]{1,30}$/';

    /** Modülün kaynağı: kurulan paket (`extensions/`). Bütün paketler aynı kurallarla yüklenir; yayımcıya göre ayrıcalık yok. */
    public const COMMUNITY = 'extension';

    /** Panel sayfasının isteyebileceği çatı bileşenleri (yalnızca isteyene yüklenir). */
    public const PAGE_USES = ['richtext'];

    /** `kind`: temel yapı (projede açık tutulur, profilden kapanır) ya da araç (Araç Pazarı'nda açılıp kapanır). */
    public const KINDS = ['base', 'tool'];

    private const NAMESPACE_PATTERN = '/^[A-Z][A-Za-z0-9]*(\\\\[A-Z][A-Za-z0-9]*)+$/';

    /** Paketin kullanamayacağı ad alanları (çatı, Laravel, testler). */
    private const RESERVED = ['App', 'Tests', 'Database', 'Illuminate', 'Laravel', 'Symfony'];

    /** Derlemesiz panel sayfasının bölümleri (yan menü; kodmob-frontend/src/panel/meta.js SECTIONS). */
    public const SECTIONS = ['content', 'work', 'inbox', 'growth', 'settings'];

    /**
     * Üye paneli / portal sayfasının temel koşulları (`account[].can` / `portal[].can`): oturumu olan her üye,
     * e-postası/telefonu doğrulanmış üye, seçili kurumun üyesi, yöneticisi, sahibi. Buna ek olarak `role:<rol>`,
     * `perm:<yetki>` veya `|` ile ayrılmış bileşik ifadeler (ör. `role:chamber_admin|org.owner`) kabul edilir.
     * 6.0'dan (K66) okunur ama kullanılmaz: Hesabım ve portal Site üyeliğiyle kalktı, kişinin sayfaları app'te
     * (`app`). Paketlerin hesap sayfaları (Kayıtlarım, Siparişlerim) 4. aşamada app'e taşınır; alanlar 7.0'da kalkar.
     */
    public const ACCOUNT_CAN = ['member', 'verified', 'org', 'org.manager', 'org.owner'];

    /**
     * App sayfasının temel koşulları (`app[].can`): boş (oturumu olan herkes) ya da e-postası / telefonu doğrulanmış kişi;
     * bunun dışında bir yetki adı (`km_…`). Koşul menüyü süzer; verinin korunması paketin uçlarında.
     */
    public const APP_CAN = ['', 'verified'];

    /** App'in kendi sayfaları (kodmob-frontend src/app/routes.js): paket aynı anahtarı ya da adresi kullanamaz. */
    public const APP_RESERVED = ['overview', 'accountProfile', 'accountSignIn', 'accountPrivacy', 'accountContact', 'notifications', 'notFound'];

    /** Portal sayfasının yerleşim kipleri (`default`, `wide`, `full`, `custom`). */
    public const PORTAL_LAYOUTS = ['default', 'wide', 'full', 'custom'];

    /**
     * @param  array{key:string,label:string,description:string,version:string,kodmob:string,author:string,license:string,namespace:string,module:string,homepage:string,icon:string,kind:string,table_prefix:string,shell:bool}  $data
     * @param  list<string>  $requires  takıldığı modüller (`"requires": ["commerce"]`; çatının ya da başka paketin anahtarı)
     * @param  array<string,string>  $publicRoutes  herkese açık uçlar ("POST v1/yol" → gerekçe; ör. ödeme sağlayıcısının
     *                                              imzalı bildirimi). Mimari testi bu listeyi çatınınkine ekler.
     * @param  list<array<string,mixed>>  $panelPages  derlemesiz panel sayfaları (`panel`; dosya yolları paketin köküne göre)
     * @param  string  $source  COMMUNITY (`extensions/`) ya da ModuleDescriptor::FRAMEWORK (`app/Modules/`)
     * @param  list<array<string,mixed>>  $sitePages  site sayfaları (`site.routes`; denetlenmiş)
     * @param  array<string,string>  $siteSlots  yuva → parça (`site.slots`)
     * @param  list<array{key:string,path:string,page:string,label:array<string,string>,icon:string,group:string,layout:string,can:string,order:int}>  $accountPages
     *                                                                                                                                                                üye paneli / portal sayfaları (`account` / `portal`; denetlenmiş)
     * @param  array{script?:string,topbar?:string,style?:string}  $panelShell  panelin her sayfasındaki parça (`panel_shell`)
     * @param  array<string,array<string,mixed>>  $panelTypes  içerik türlerinin panel tanımı (`types`; denetlenmiş)
     * @param  list<array{key:string,path:array{tr:string,en:string},label:array<string,string>,icon:string,section:string,can:string,menu:bool,order:int,script:string,template:string,style:?string}>  $appPages
     *                                                                                                                                                                                                              app'in sayfaları (`app`; denetlenmiş)
     * @param  list<array{key:string,surface:string,title:array<string,string>,summary:array<string,string>,audience:?array<string,string>,icon:string,tone:string,minutes:int,can:string,file:string}>  $guides
     */
    public function __construct(public readonly string $dir, public readonly array $data, public readonly array $requires = [], public readonly array $publicRoutes = [], public readonly array $panelPages = [], public readonly string $source = self::COMMUNITY, public readonly array $sitePages = [], public readonly array $siteSlots = [], public readonly array $accountPages = [], public readonly array $panelShell = [], public readonly array $panelTypes = [], public readonly array $appPages = [], public readonly array $guides = []) {}

    /**
     * Klasördeki tanımı okur ve denetler; hata: alan → Türkçe ileti. `$folder`: klasörün adı anahtarla aynı
     * olmalı (kurulu paket; kurulmadan önce açılan zip'te değil).
     */
    public static function read(string $dir, bool $folder = true): self
    {
        $dir = rtrim($dir, '/\\');
        $file = $dir.'/'.self::FILE;
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($data)) {
            throw ValidationException::field('manifest', MessageCatalog::format('Araç tanımı yok ya da bozuk: {file}', ['file' => self::FILE]));
        }
        $requires = $data['requires'] ?? [];
        $public = $data['public'] ?? [];
        $panel = $data['panel'] ?? [];
        $site = $data['site'] ?? [];
        $account = $data['account'] ?? [];
        $portal = $data['portal'] ?? [];
        $shell = $data['panel_shell'] ?? [];
        $types = $data['types'] ?? [];
        $app = $data['app'] ?? [];
        $guideList = $data['guides'] ?? [];
        // Ücretli paketin Keşfet'teki vitrin kopyası (tanım ve belgeler; kod lisansla gelir): kurulmaz, yüklenmez.
        $vitrine = ($data['shell'] ?? false) === true;
        $data = array_map(static fn ($v) => is_scalar($v) ? trim((string) $v) : '', array_intersect_key($data, array_flip(['key', 'label', 'description', 'version', 'kodmob', 'author', 'license', 'namespace', 'module', 'homepage', 'icon', 'kind', 'table_prefix'])))
            + ['key' => '', 'label' => '', 'description' => '', 'version' => '', 'kodmob' => '', 'author' => '', 'license' => '', 'namespace' => '', 'module' => '', 'homepage' => '', 'icon' => '', 'kind' => '', 'table_prefix' => ''];
        $data['shell'] = $vitrine;
        $errors = [];
        // Tabloların kısa öneki (isteğe bağlı, ör. "apt_"): yoksa tablo adı anahtarla başlar (ToolLint).
        if ($data['table_prefix'] !== '' && ! preg_match('/^[a-z][a-z0-9]{1,15}_$/', $data['table_prefix'])) {
            $errors['table_prefix'] = 'table_prefix küçük harf ve rakamla, alt çizgiyle biter (ör. "apt_").';
        }
        if (! is_array($requires) || ! array_is_list($requires) || array_filter($requires, static fn ($r) => ! is_string($r) || ! preg_match(self::KEY, $r) || $r === $data['key'])) {
            $errors['requires'] = 'requires, takıldığı modüllerin anahtar listesi olmalı, ör. ["commerce"].';
            $requires = [];
        }
        if (! is_array($public) || array_is_list($public) && $public !== []
            || array_filter($public, static fn ($reason, $route) => ! is_string($reason) || trim($reason) === '' || ! preg_match('#^(GET|POST|PUT|PATCH|DELETE) v1/[a-z0-9/{}_-]+$#', (string) $route), ARRAY_FILTER_USE_BOTH)) {
            $errors['public'] = 'public, herkese açık uçların gerekçeli listesi olmalı, ör. {"POST v1/shop/payments/x": "imzalı bildirim"}.';
            $public = [];
        }
        $pages = [];
        if (! is_array($panel) || ! array_is_list($panel)) {
            $errors['panel'] = 'panel, sayfa listesi olmalı.';
        } else {
            foreach ($panel as $i => $page) {
                $page = is_array($page) ? $page : [];
                $problem = self::pageProblem($dir, $data['key'], $page);
                if ($problem !== null) {
                    $errors['panel'] = "panel[{$i}]: {$problem}";
                    break;
                }
                $pages[] = array_intersect_key($page, array_flip(['key', 'path', 'en', 'label', 'icon', 'section', 'can', 'guide', 'hint', 'menu', 'script', 'template', 'style', 'uses', 'tabs', 'surface']));
            }
        }
        $sitePages = [];
        $routes = is_array($site) ? ($site['routes'] ?? []) : null;
        if (! is_array($routes) || ! array_is_list($routes)) {
            $errors['site'] = 'site.routes, sayfa listesi olmalı.';
        } else {
            $names = [];
            foreach ($routes as $i => $route) {
                $route = is_array($route) ? $route : [];
                $problem = self::siteProblem($dir, $route) ?? (isset($names[$route['name']]) ? "{$route['name']} iki kez." : null);
                if ($problem !== null) {
                    $errors['site'] = "site.routes[{$i}]: {$problem}";
                    break;
                }
                $names[$route['name']] = true;
                $sitePages[] = array_intersect_key($route, array_flip(['name', 'paths', 'page', 'title', 'description', 'noindex', 'sitemap', 'dynamic', 'fallback', 'zones', 'needs']));
            }
        }
        // İçerik türlerinin panel tanımı: tür adı → menü adı, tekil ad, adres parçası, kayıt adı, yetki…
        $panelTypes = [];
        if (! is_array($types) || ($types !== [] && array_is_list($types))) {
            $errors['types'] = 'types, tür adı → panel tanımı olmalı, ör. {"products": {"label": "Ürünler", …}}.';
        } else {
            foreach ($types as $name => $type) {
                $problem = self::typeProblem((string) $name, is_array($type) ? $type : []);
                if ($problem !== null) {
                    $errors['types'] = "types.{$name}: {$problem}";
                    break;
                }
                $panelTypes[(string) $name] = array_intersect_key($type, array_flip(['label', 'singular', 'newLabel', 'icon', 'slug', 'record', 'can', 'orderable', 'featured', 'guide', 'menu']));
            }
        }
        // Yuvalar: başka sayfanın `<!--km:slot ad-->` yerine modülün parçası (site/<parça>.<dil>.html).
        $siteSlots = is_array($site) ? ($site['slots'] ?? []) : [];
        if (! is_array($siteSlots) || ($siteSlots !== [] && array_is_list($siteSlots))
            || array_filter($siteSlots, static fn ($page, $slot) => ! preg_match('/^[a-z][a-zA-Z0-9-]*(\.[a-zA-Z0-9-]+)+$/', (string) $slot)
                || ! is_string($page) || ! preg_match('/^[a-z][a-z0-9-]{0,40}$/', $page) || ! glob($dir.'/site/'.$page.'.*.html'), ARRAY_FILTER_USE_BOTH)) {
            $errors['site'] = 'site.slots, yuva → parça olmalı, ör. {"account.sections": "mesajlar"} (site/mesajlar.<dil>.html).';
            $siteSlots = [];
        }
        // Üye paneli / portal sayfaları (`account` ve `portal` birleşir; 6.0'dan kullanılmaz, ACCOUNT_CAN): parça
        // site/<page>.<dil>.html, koşul `can`.
        $accountPages = [];
        $accountKeys = [];
        foreach (['account' => $account, 'portal' => $portal] as $sectionName => $entries) {
            if (! is_array($entries) || ! array_is_list($entries)) {
                $errors[$sectionName] = "{$sectionName}, üye / portal sayfalarının listesi olmalı.";

                continue;
            }
            foreach ($entries as $i => $entry) {
                $entry = is_array($entry) ? $entry : [];
                $problem = self::accountProblem($dir, $entry)
                    ?? (isset($accountKeys[$entry['key']]) ? "{$entry['key']} iki kez." : null);
                if ($problem !== null) {
                    $errors[$sectionName] = "{$sectionName}[{$i}]: {$problem}";
                    break;
                }
                $accountKeys[$entry['key']] = true;
                $label = $entry['label'];
                $accountPages[] = [
                    'key' => (string) $entry['key'],
                    'path' => trim((string) ($entry['path'] ?? $entry['key']), '/'),
                    'page' => (string) $entry['page'],
                    'label' => is_string($label) ? ['tr' => $label] : $label,
                    'icon' => (string) ($entry['icon'] ?? ''),
                    'group' => (string) ($entry['group'] ?? ''),
                    'layout' => (string) ($entry['layout'] ?? 'default'),
                    'can' => (string) ($entry['can'] ?? 'member'),
                    'order' => (int) ($entry['order'] ?? 50),
                ];
            }
        }
        // App'in sayfaları (6.0, K63): betik ve şablon `app/` altında; adres ve ad Türkçe ve İngilizce.
        $appPages = [];
        if (! is_array($app) || ! array_is_list($app)) {
            $errors['app'] = 'app, sayfa listesi olmalı.';
        } else {
            $appKeys = [];
            $appPaths = [];
            foreach ($app as $i => $entry) {
                $entry = is_array($entry) ? $entry : [];
                $problem = self::appProblem($dir, $entry);
                $page = $problem === null ? self::appPage($entry) : null;
                if ($page !== null && (isset($appKeys[$page['key']]) || array_intersect($page['path'], $appPaths) !== [])) {
                    $problem = "{$page['key']}: anahtar ya da adres iki kez.";
                }
                if ($problem !== null || $page === null) {
                    $errors['app'] = "app[{$i}]: {$problem}";
                    break;
                }
                $appKeys[$page['key']] = true;
                $appPaths = [...$appPaths, ...array_values($page['path'])];
                $appPages[] = $page;
            }
        }
        // Panelin her sayfasındaki parça: betik zorunlu, üst bar parçası ve stil isteğe bağlı; hepsi panel/ altında.
        $panelShell = [];
        if ($shell !== []) {
            $files = ['script' => 'js', 'topbar' => 'html', 'style' => 'css'];
            $bad = ! is_array($shell) || array_is_list($shell) || ! isset($shell['script']) || array_diff_key($shell, $files) !== [];
            foreach (is_array($shell) && ! $bad ? $shell : [] as $field => $file) {
                if (! is_string($file) || ! preg_match('#^panel/[a-z0-9_./-]+\.'.$files[$field].'$#', $file) || str_contains($file, '..') || ! is_file($dir.'/'.$file)) {
                    $bad = true;
                }
            }
            if ($bad) {
                $errors['panel_shell'] = 'panel_shell, {"script": "panel/x.js", "topbar": "panel/x.html", "style": "panel/x.css"} olmalı (script zorunlu, dosyalar var).';
            } else {
                $panelShell = $shell;
            }
        }
        // Kılavuz'un rehberleri (6.0, K20, K91): kendi yüzeyinin (manage | app) Kılavuz'una düşer; metin `guides/` altında,
        // dil başına (`guides/x.{lang}.html`; İngilizcesi yoksa Türkçesi).
        $guides = [];
        if (! is_array($guideList) || ($guideList !== [] && ! array_is_list($guideList))) {
            $errors['guides'] = 'guides, rehber listesi olmalı.';
        } else {
            $guideKeys = [];
            foreach ($guideList as $i => $entry) {
                $entry = is_array($entry) ? $entry : [];
                $problem = self::guideProblem($dir, $entry) ?? (isset($guideKeys[$entry['key']]) ? "{$entry['key']}: anahtar iki kez." : null);
                if ($problem !== null) {
                    $errors['guides'] = "guides[{$i}]: {$problem}";
                    break;
                }
                $guideKeys[$entry['key']] = true;
                $guides[] = self::guide($entry);
            }
        }
        if ($data['kind'] !== '' && ! in_array($data['kind'], self::KINDS, true)) {
            $errors['kind'] = 'kind, "base" (temel yapı) ya da "tool" (araç) olmalı.';
        }
        if (! preg_match(self::KEY, $data['key'])) {
            $errors['key'] = 'Anahtar küçük harf, rakam ve tire olmalı (2–31 karakter), ör. "stok-takibi".';
        }
        foreach (['label' => 'Ad', 'description' => 'Açıklama', 'author' => 'Yazar', 'license' => 'Lisans'] as $field => $name) {
            if ($data[$field] === '') {
                $errors[$field] = "{$name} boş olamaz.";
            }
        }
        if (! preg_match('/^\d+\.\d+\.\d+([-+][0-9A-Za-z.-]+)?$/', $data['version'])) {
            $errors['version'] = 'Sürüm x.y.z biçiminde olmalı (ör. 0.1.0).';
        }
        if (self::constraint($data['kodmob']) === null) {
            $errors['kodmob'] = 'Uyumlu çatı sürümü yazılmalı, ör. ">=6.0 <7".';
        }
        if (! preg_match(self::NAMESPACE_PATTERN, $data['namespace']) || in_array(explode('\\', $data['namespace'])[0], self::RESERVED, true)) {
            $errors['namespace'] = 'Ad alanı kendi adınızla başlamalı, ör. "KodmobTools\\StokTakibi" (App, Tests, Illuminate… olamaz).';
        }
        if (! preg_match('/^[A-Z][A-Za-z0-9]*$/', $data['module'])) {
            $errors['module'] = 'Modül sınıfının adı yazılmalı, ör. "StokTakibiModule".';
        } elseif (! is_file($dir.'/php/'.$data['module'].'.php')) {
            $errors['module'] = "Modül sınıfı yok: php/{$data['module']}.php";
        }
        if ($folder && $data['key'] !== '' && basename($dir) !== $data['key']) {
            $errors['key'] = "Klasörün adı anahtarla aynı olmalı: {$data['key']}";
        }
        if (($legal = self::legalProblem($dir)) !== null) {
            $errors['legal'] = $legal;
        }
        if ($errors) {
            throw ValidationException::fields($errors, 'Araç tanımı geçersiz ('.self::FILE.'): '.implode(' ', $errors));
        }

        return new self($dir, $data, array_values(array_unique($requires)), $public, $pages, self::COMMUNITY, $sitePages, $siteSlots, $accountPages, $panelShell, $panelTypes, $appPages, $guides);
    }

    /** Çatının modülünün türü: çekirdek de olabilir (paketin değil). */
    public const FRAMEWORK_KINDS = ['core', 'base', 'tool'];

    /**
     * Çatının modülünün tanımında olmayan alanlar: sürüm, uyum, yazar ve lisans çatınındır; panel ve site sayfaları,
     * türler çatıda derlenir, uçlar routes/api.php'de yazılır.
     */
    private const PACKAGE_ONLY = ['version', 'kodmob', 'author', 'license', 'homepage', 'icon', 'table_prefix', 'shell', 'public', 'panel', 'panel_shell', 'site', 'types', 'account', 'portal'];

    /**
     * Çatının modülünün tanımı (`app/Modules/<Klasör>/kodmob-tool.json`): paketinkiyle aynı dosya ve alanlar; ikisinin
     * farkı yalnızca burada. Anahtar klasörün küçük harfli adı, ad alanı `App\Modules\<Klasör>`, modül sınıfı klasörün
     * kökünde (Composer yükler); çekirdek (`core`) başka modüle takılmaz. Geçersiz tanım çatının hatasıdır
     * (LogicException; ArchitectureTest her klasörü denetler).
     */
    public static function framework(string $dir): self
    {
        $dir = rtrim($dir, '/\\');
        $folder = basename($dir);
        $file = $dir.'/'.self::FILE;
        $raw = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($raw)) {
            throw new \LogicException("Çatının modülünün tanımı yok ya da bozuk: app/Modules/{$folder}/".self::FILE);
        }
        $data = array_map(static fn ($v) => is_scalar($v) ? trim((string) $v) : '', array_intersect_key($raw, array_flip(['key', 'label', 'description', 'kind', 'namespace', 'module'])))
            + ['key' => '', 'label' => '', 'description' => '', 'kind' => '', 'namespace' => '', 'module' => ''];
        $requires = $raw['requires'] ?? [];
        $errors = [];
        if ($extra = array_values(array_intersect(array_keys($raw), self::PACKAGE_ONLY))) {
            $errors[] = 'paketin alanları çatının modülünde olmaz: '.implode(', ', $extra).'.';
        }
        if ($data['key'] !== strtolower($folder)) {
            $errors[] = 'key klasörün küçük harfli adı olmalı: '.strtolower($folder).'.';
        }
        if ($data['label'] === '' || $data['description'] === '') {
            $errors[] = 'label ve description boş olamaz.';
        }
        if (! in_array($data['kind'], self::FRAMEWORK_KINDS, true)) {
            $errors[] = 'kind, "core", "base" ya da "tool" olmalı.';
        }
        if ($data['namespace'] !== 'App\\Modules\\'.$folder) {
            $errors[] = "namespace App\\Modules\\{$folder} olmalı.";
        }
        if (! preg_match('/^[A-Z][A-Za-z0-9]*$/', $data['module']) || ! is_file($dir.'/'.$data['module'].'.php')) {
            $errors[] = 'module, klasörün kökündeki modül sınıfının adı olmalı (ör. "'.$folder.'Module").';
        }
        if (! is_array($requires) || ! array_is_list($requires) || array_filter($requires, static fn ($r) => ! is_string($r) || ! preg_match(self::KEY, $r) || $r === $data['key'])
            || ($data['kind'] === 'core' && $requires !== [])) {
            $errors[] = 'requires, takıldığı isteğe bağlı modüllerin anahtar listesi olmalı (çekirdekte boş).';
        }
        if ($errors) {
            throw new \LogicException("Çatının modülünün tanımı geçersiz (app/Modules/{$folder}/".self::FILE.'): '.implode(' ', $errors));
        }

        return new self($dir, $data + ['version' => '', 'kodmob' => '', 'author' => '', 'license' => '', 'homepage' => '', 'icon' => '', 'table_prefix' => '', 'shell' => false], array_values(array_unique($requires)), source: ModuleDescriptor::FRAMEWORK);
    }

    /** İçerik türünün panel tanımının sorunu (yoksa null). */
    private static function typeProblem(string $name, array $type): ?string
    {
        if (! preg_match('/^[a-z][a-z0-9_]{1,30}$/', $name) || in_array($name, ['posts', 'pages'], true)) {
            return 'tür adı küçük harf, rakam ve alt çizgi olmalı (posts ve pages çatınındır).';
        }
        foreach (['label', 'singular'] as $field) {
            if (! is_string($type[$field] ?? null) || trim($type[$field]) === '') {
                return "{$field} (panelde görünen ad) gerekli.";
            }
        }
        if (! is_string($type['slug'] ?? null) || ! preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $type['slug'])) {
            return 'slug, paneldeki adres parçası olmalı (küçük harf, rakam, tire; ör. "urunler").';
        }
        if (! is_string($type['record'] ?? null) || ! preg_match('/^[a-z][a-z0-9_]{1,30}$/', $type['record'])) {
            return 'record, kayıt adı olmalı (ör. "product").';
        }
        if (! is_string($type['can'] ?? null) || ! preg_match('/^km_[a-z0-9_]+$/', $type['can'])) {
            return 'can, düzenleme yetkisi olmalı (ör. "km_manage_products").';
        }
        foreach (['newLabel', 'icon', 'guide'] as $field) {
            if (isset($type[$field]) && ! is_string($type[$field])) {
                return "{$field} metin olmalı.";
            }
        }
        foreach (['orderable', 'featured', 'menu'] as $field) {
            if (isset($type[$field]) && ! is_bool($type[$field])) {
                return "{$field} true ya da false olmalı.";
            }
        }

        return null;
    }

    /**
     * Yasal metinlerin sorunu (yoksa null; Site\Legal\LegalDocs okur). `legal/` isteğe bağlı:
     *
     *   legal/legal.json                     { "order": 10 }: parçaların sırası (öteki modüllerinkiyle)
     *   legal/<belge>/<yer>.<dil>.html       başka belgenin yerine parça (`{{{parts.<yer>}}}`; ör. kvkk/data.tr.html)
     *   legal/<ad>/doc.json + <dil>.html     paketin kendi belgesi: group, order, updated, paths, title (dil başına);
     *                                        isteğe bağlı description, lead
     *
     * Şablonlar blok şablon dilinde (bölümler kapanır), satır içi stil ve betik yok (CSP).
     */
    private static function legalProblem(string $dir): ?string
    {
        $root = $dir.'/legal';
        if (! is_dir($root)) {
            return null;
        }
        if (is_file($root.'/legal.json')) {
            $settings = json_decode((string) file_get_contents($root.'/legal.json'), true);
            if (! is_array($settings) || ! is_int($settings['order'] ?? null)) {
                return 'legal/legal.json: {"order": 10} olmalı (tam sayı).';
            }
            foreach ((array) ($settings['groups'] ?? []) as $group => $labels) {
                if (! is_string($group) || ! preg_match('/^[a-z][a-zA-Z0-9]*$/', $group) || ! is_array($labels) || $labels === []
                    || array_filter($labels, static fn ($v, $k) => ! is_string($k) || ! is_string($v) || $v === '', ARRAY_FILTER_USE_BOTH)) {
                    return 'legal/legal.json: groups, grup adı → dil → etiket olmalı (ör. {"groups": {"shop": {"tr": "Alışveriş"}}}).';
                }
            }
        }
        foreach (glob($root.'/*') ?: [] as $path) {
            $name = basename($path);
            if (! is_dir($path)) {
                if ($name !== 'legal.json') {
                    return "legal/{$name}: legal/ altında yalnızca legal.json ve belge klasörleri olur.";
                }

                continue;
            }
            if (! preg_match('/^[a-z][a-zA-Z0-9]{1,40}$/', $name)) {
                return "legal/{$name}: belge adı küçük harfle başlar, harf ve rakamdır (ör. contactNotice).";
            }
            $own = is_file($path.'/doc.json');
            foreach (glob($path.'/*') ?: [] as $file) {
                $base = basename($file);
                $html = str_ends_with($base, '.html') ? (string) file_get_contents($file) : '';
                if ($own && $base !== 'doc.json' && ! preg_match('/^[a-z]{2}(-[A-Z]{2})?\.html$/', $base)) {
                    return "legal/{$name}/{$base}: belgenin klasöründe doc.json ve <dil>.html olur (ör. tr.html).";
                }
                if (! $own && ! preg_match('/^[a-z][a-zA-Z0-9]{0,40}\.[a-z]{2}(-[A-Z]{2})?\.html$/', $base)) {
                    return "legal/{$name}/{$base}: parça <yer>.<dil>.html olmalı (ör. recipients.tr.html).";
                }
                if (preg_match('/\sstyle\s*=|<script\b/i', $html)) {
                    return "legal/{$name}/{$base}: satır içi stil ya da betik olamaz (CSP).";
                }
                if (! self::sectionsClosed($html)) {
                    return "legal/{$name}/{$base}: şablonun bölümleri ({{#…}}…{{/…}}) kapanmıyor.";
                }
            }
            if ($own && ($problem = self::legalDocProblem($path)) !== null) {
                return "legal/{$name}/doc.json: {$problem}";
            }
        }

        return null;
    }

    private static function legalDocProblem(string $path): ?string
    {
        $def = json_decode((string) file_get_contents($path.'/doc.json'), true);
        $words = static fn (mixed $map, string $pattern) => is_array($map) && $map !== [] && ! array_is_list($map)
            && ! array_filter($map, static fn ($v) => ! is_string($v) || ! preg_match($pattern, $v));

        return match (true) {
            ! is_array($def) => 'okunamadı.',
            ! is_string($def['group'] ?? null) || ! preg_match('/^[a-z][a-zA-Z0-9]*$/', $def['group']) => 'group yazılmalı (ör. "contact").',
            ! is_int($def['order'] ?? null) && ! is_float($def['order'] ?? null) => 'order bir sayı olmalı.',
            ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($def['updated'] ?? '')) => 'updated YYYY-AA-GG olmalı.',
            ! $words($def['paths'] ?? null, '/^[a-z0-9]+(-[a-z0-9]+)*$/') => 'paths, dil → adres parçası olmalı (küçük harf, rakam, tire; ör. {"tr": "iletisim-aydinlatma-metni"}).',
            ! $words($def['title'] ?? null, '/\S/') => 'title, dil → başlık olmalı.',
            ! glob($path.'/*.html') => 'şablon yok (<dil>.html).',
            default => null,
        };
    }

    /** Şablonun bölümleri sırayla kapanıyor mu (`{{#a}}…{{/a}}`, `{{^a}}…{{/a}}`). */
    private static function sectionsClosed(string $html): bool
    {
        preg_match_all('/\{\{([#^\/])\s*([^}]*?)\s*\}\}/', $html, $tags, PREG_SET_ORDER);
        $open = [];
        foreach ($tags as [, $sigil, $name]) {
            if ($sigil !== '/') {
                $open[] = $name;
            } elseif (array_pop($open) !== $name) {
                return false;
            }
        }

        return $open === [];
    }

    /**
     * Üye paneli sayfasının sorunu (yoksa null). Anahtarı paketin anahtarıyla başlatmak önerilir (`nobet-oda`); ortak
     * sayfaları veren paket (members: profil, güvenlik…) öneksiz anahtar kullanabilir. İki kurulu paket aynı anahtarı
     * isterse ikincisi yüklenmez (Extensions).
     */
    /** App sayfasının tanımındaki sorun (yoksa null). */
    private static function appProblem(string $dir, array $entry): ?string
    {
        $key = (string) ($entry['key'] ?? '');
        if (! preg_match('/^[a-z][a-zA-Z0-9-]{1,40}$/', $key) || in_array($key, self::APP_RESERVED, true)) {
            return "anahtar (key) küçük harfle başlamalı, app'in kendi sayfalarından biri olmamalı ({$key}).";
        }
        $segment = '#^[a-z0-9][a-z0-9-]*(/[a-z0-9][a-z0-9-]*){0,3}$#';
        $path = $entry['path'] ?? null;
        $paths = is_string($path) ? [$path] : (is_array($path) && ! array_is_list($path) && isset($path['tr']) ? array_values($path) : null);
        // Hesabım'ın altı (hesabim/…, account/…) yalnızca o bölüme giren sayfaya (section: account), bölümün kökü değil.
        $account = ($entry['section'] ?? '') === 'account';
        if ($paths === null || array_filter($paths, static fn ($p) => ! is_string($p) || ! preg_match($segment, $p)
            || in_array(explode('/', $p)[0], ['bildirimler', 'notifications'], true)
            || (in_array(explode('/', $p)[0], ['hesabim', 'account'], true) && (! $account || ! str_contains($p, '/'))))) {
            return "{$key}: path, app'teki adres olmalı (\"kurumlarim\" ya da {\"tr\": \"kurumlarim\", \"en\": \"organizations\"}); bildirimler app'in, hesabim/… yalnızca section: account ile.";
        }
        $label = $entry['label'] ?? null;
        if (! (is_string($label) && trim($label) !== '') && ! (is_array($label) && isset($label['tr'])
            && ! array_filter($label, static fn ($v, $k) => ! is_string($v) || trim($v) === '' || ! preg_match('/^[a-z]{2}$/', (string) $k), ARRAY_FILTER_USE_BOTH))) {
            return "{$key}: label, metin ya da dil → metin olmalı (Türkçesi zorunlu), ör. {\"tr\": \"Kurumlarım\", \"en\": \"Organizations\"}.";
        }
        $can = $entry['can'] ?? '';
        if (! is_string($can) || ! (in_array($can, self::APP_CAN, true) || preg_match('/^km_[a-z0-9_]{2,60}$/', $can))) {
            return "{$key}: can boş, \"verified\" ya da bir yetki adı (km_…) olmalı.";
        }
        foreach ([['icon', '/^[a-z][a-z0-9-]{0,30}$/'], ['section', '/^[a-z][a-zA-Z0-9-]{1,40}$/']] as [$field, $pattern]) {
            if (isset($entry[$field]) && (! is_string($entry[$field]) || ! preg_match($pattern, $entry[$field]))) {
                return "{$key}: {$field} geçersiz.";
            }
        }
        if (isset($entry['order']) && ! is_int($entry['order'])) {
            return "{$key}: order bir sayı olmalı (menüde küçük önce).";
        }
        if (isset($entry['menu']) && ! is_bool($entry['menu'])) {
            return "{$key}: menu true ya da false olmalı.";
        }
        foreach (['script' => 'js', 'template' => 'html', 'style' => 'css'] as $field => $ext) {
            $file = $entry[$field] ?? null;
            if ($file === null && $field === 'style') {
                continue;
            }
            $first = is_string($file) ? str_replace('{lang}', 'tr', $file) : '';
            if (! is_string($file) || ! preg_match('#^app/[a-zA-Z0-9_./{}-]+\.'.$ext.'$#', $file) || str_contains($file, '..')
                || ($field !== 'template' && str_contains($file, '{lang}')) || ! is_file($dir.'/'.$first)) {
                return "{$key}: {$field}, app/ altında var olan .{$ext} dosyası olmalı".($field === 'template' ? ' (dil başına: app/x.{lang}.html, Türkçesi zorunlu)' : '').'.';
            }
        }

        return null;
    }

    /** Denetlenmiş app sayfası, düzgün biçimde (adres ve ad Türkçe ve İngilizce; İngilizcesi yoksa Türkçesi). */
    private static function guideProblem(string $dir, array $entry): ?string
    {
        $key = $entry['key'] ?? '';
        if (! is_string($key) || ! preg_match('/^[a-z][a-z0-9-]{1,40}$/', $key)) {
            return 'anahtar (key) küçük harf, rakam ve tire olmalı.';
        }
        if (! in_array($entry['surface'] ?? 'manage', ['manage', 'app'], true)) {
            return "{$key}: surface, \"manage\" ya da \"app\" olmalı.";
        }
        foreach (['title' => true, 'summary' => true, 'audience' => false] as $field => $required) {
            $value = $entry[$field] ?? null;
            if ($value === null && ! $required) {
                continue;
            }
            if (! (is_string($value) && trim($value) !== '') && ! (is_array($value) && isset($value['tr'])
                && ! array_filter($value, static fn ($v, $k) => ! is_string($v) || trim($v) === '' || ! preg_match('/^[a-z]{2}$/', (string) $k), ARRAY_FILTER_USE_BOTH))) {
                return "{$key}: {$field}, metin ya da dil → metin olmalı (Türkçesi zorunlu).";
            }
        }
        $file = $entry['file'] ?? '';
        if (! is_string($file) || ! preg_match('#^guides/[a-z0-9_-]+(\.\{lang\})?\.html$#', $file) || ! is_file($dir.'/'.str_replace('{lang}', 'tr', $file))) {
            return "{$key}: file, guides/ altındaki rehber olmalı (ör. guides/{$key}.{lang}.html; Türkçesi var).";
        }
        $can = $entry['can'] ?? '';
        if (! is_string($can) || ($can !== '' && ! preg_match('/^km_[a-z0-9_]{2,60}(\|km_[a-z0-9_]{2,60})*$/', $can))) {
            return "{$key}: can boş ya da yetki adı (km_…; \"km_a|km_b\") olmalı.";
        }
        if (isset($entry['icon']) && (! is_string($entry['icon']) || ! preg_match('/^[a-z][a-z0-9-]{0,30}$/', $entry['icon']))) {
            return "{$key}: icon geçersiz.";
        }
        if (isset($entry['tone']) && ! in_array($entry['tone'], ['primary', 'info', 'success', 'warning', 'danger'], true)) {
            return "{$key}: tone, primary, info, success, warning ya da danger olmalı.";
        }
        if (isset($entry['minutes']) && (! is_int($entry['minutes']) || $entry['minutes'] < 1 || $entry['minutes'] > 60)) {
            return "{$key}: minutes 1–60 arası tam sayı olmalı.";
        }

        return null;
    }

    /** Doğrulanmış rehber; metinler dil → metin. */
    private static function guide(array $entry): array
    {
        $text = static fn ($value) => is_string($value) ? ['tr' => $value] : $value;

        return [
            'key' => (string) $entry['key'],
            'surface' => (string) ($entry['surface'] ?? 'manage'),
            'title' => $text($entry['title']),
            'summary' => $text($entry['summary']),
            'audience' => isset($entry['audience']) ? $text($entry['audience']) : null,
            'icon' => (string) ($entry['icon'] ?? 'book'),
            'tone' => (string) ($entry['tone'] ?? 'info'),
            'minutes' => (int) ($entry['minutes'] ?? 5),
            'can' => (string) ($entry['can'] ?? ''),
            'file' => (string) $entry['file'],
        ];
    }

    private static function appPage(array $entry): array
    {
        $path = $entry['path'];
        $path = is_string($path) ? ['tr' => $path, 'en' => $path] : ['tr' => (string) $path['tr'], 'en' => (string) ($path['en'] ?? $path['tr'])];
        $label = is_string($entry['label']) ? ['tr' => $entry['label']] : $entry['label'];

        return [
            'key' => (string) $entry['key'],
            'path' => $path,
            'label' => $label,
            'icon' => (string) ($entry['icon'] ?? 'package'),
            'section' => (string) ($entry['section'] ?? $entry['key']),
            'can' => (string) ($entry['can'] ?? ''),
            'menu' => (bool) ($entry['menu'] ?? true),
            'order' => (int) ($entry['order'] ?? 50),
            'script' => (string) $entry['script'],
            'template' => (string) $entry['template'],
            'style' => isset($entry['style']) ? (string) $entry['style'] : null,
        ];
    }

    private static function accountProblem(string $dir, array $entry): ?string
    {
        $key = (string) ($entry['key'] ?? '');
        if (! preg_match('/^[a-z][a-z0-9-]{1,40}$/', $key)) {
            return "anahtar (key) küçük harf, rakam ve tire olmalı ({$key}).";
        }
        $page = (string) ($entry['page'] ?? '');
        if (! preg_match('/^[a-z][a-z0-9-]{0,40}$/', $page) || ! glob($dir.'/site/'.$page.'.*.html')) {
            return "{$key}: page, site/<page>.<dil>.html parçalarının adı olmalı ({$page}; npm run module:build).";
        }
        $label = $entry['label'] ?? null;
        if (! (is_string($label) && trim($label) !== '') && ! (is_array($label) && $label !== [] && ! array_is_list($label)
            && ! array_filter($label, static fn ($v, $k) => ! is_string($v) || trim($v) === '' || ! preg_match('/^[a-z]{2}(-[A-Za-z]{2,4})?$/', (string) $k), ARRAY_FILTER_USE_BOTH))) {
            return "{$key}: label, metin ya da dil → metin olmalı, ör. {\"tr\": \"Mesajlar\", \"en\": \"Messages\"}.";
        }
        if (isset($entry['can']) && (! is_string($entry['can']) || ! self::validAccountCan($entry['can']))) {
            return "{$key}: can geçersiz (ör. member, verified, org.manager, role:yetkili, perm:nobet.manage veya | ile bileşik).";
        }
        if (isset($entry['path']) && (! is_string($entry['path']) || ! preg_match('#^[a-z0-9][a-z0-9/:?-]{0,80}$#', trim($entry['path'], '/')))) {
            return "{$key}: path geçerli bir portal adresi olmalı (ör. \"nobetler\" ya da \"nobetler/:tab?\").";
        }
        if (isset($entry['group']) && (! is_string($entry['group']) || ! preg_match('/^[a-z][a-z0-9_-]{0,39}$/', $entry['group']))) {
            return "{$key}: group küçük harf, rakam, tire veya alt çizgi olmalı (ör. \"workspace\", \"org\", \"account\").";
        }
        if (isset($entry['layout']) && (! is_string($entry['layout']) || ! in_array($entry['layout'], self::PORTAL_LAYOUTS, true))) {
            return "{$key}: layout şunlardan biri olmalı: ".implode(', ', self::PORTAL_LAYOUTS).'.';
        }
        if (isset($entry['icon']) && ! preg_match('/^[a-z][a-z0-9-]{0,30}$/', (string) $entry['icon'])) {
            return "{$key}: icon, sitenin ikon adı olmalı (ör. \"chat\").";
        }
        if (isset($entry['order']) && ! is_int($entry['order'])) {
            return "{$key}: order bir sayı olmalı (menüde küçük önce).";
        }

        return null;
    }

    /** `account[].can` / `portal[].can` ifadesini doğrular (temel koşullar, `role:*`, `perm:*` ve `|` birleşimleri). */
    private static function validAccountCan(string $can): bool
    {
        $tokens = array_filter(array_map('trim', explode('|', $can)), static fn (string $t) => $t !== '');
        if ($tokens === []) {
            return false;
        }
        foreach ($tokens as $token) {
            if (in_array($token, self::ACCOUNT_CAN, true)) {
                continue;
            }
            if (preg_match('/^(role:[a-z][a-z0-9_-]{1,39}|perm:[a-z][a-z0-9_.-]{1,60}|[a-z][a-z0-9_.-]{1,60})$/', $token)) {
                continue;
            }

            return false;
        }

        return true;
    }

    /** Site sayfasının sorunu (yoksa null): ad, dil başına adres, parça dosyaları, başlık, bölgeler. */
    private static function siteProblem(string $dir, array $route): ?string
    {
        $name = (string) ($route['name'] ?? '');
        if (! preg_match('/^[a-z][a-zA-Z0-9]{1,40}$/', $name)) {
            return "ad (name) küçük harfle başlayan harf ve rakam olmalı ({$name}).";
        }
        $dynamic = ! empty($route['dynamic']);
        // Kayıt sayfası: `true` (kaydı modülün PHP'si verir) ya da paketin içerik türünün kayıt adı (`"product"`).
        if (isset($route['dynamic']) && ! is_bool($route['dynamic'])
            && (! is_string($route['dynamic']) || ! preg_match('/^[a-z][a-z0-9_]{1,30}$/', $route['dynamic']) || in_array($route['dynamic'], ['module', 'page', 'post'], true))) {
            return "{$name}: dynamic, true ya da paketin içerik türünün kayıt adı olmalı (ör. \"product\").";
        }
        if (isset($route['fallback']) && (! is_string($route['fallback']) || ! preg_match('/^[a-z][a-zA-Z0-9]{1,40}$/', $route['fallback']))) {
            return "{$name}: fallback, kayıt bulunmayınca dönülecek rotanın adı olmalı.";
        }
        $paths = $route['paths'] ?? null;
        if (! is_array($paths) || $paths === [] || array_is_list($paths)) {
            return "{$name}: paths, dil → adres olmalı, ör. {\"tr\": \"/bulten/\", \"en\": \"/newsletter/\"}.";
        }
        foreach ($paths as $locale => $path) {
            $segment = $dynamic ? '(?:[a-z0-9-]+|:slug)' : '[a-z0-9-]+';
            if (! preg_match('/^[a-z]{2}(-[A-Za-z]{2,4})?$/', (string) $locale) || ! is_string($path) || ! preg_match('#^(/'.$segment.')+/$#', $path)
                || ($dynamic && substr_count($path, ':slug') !== 1) || (! $dynamic && str_contains($path, ':slug'))) {
                return "{$name}: adres \"{$locale}\" geçersiz (küçük harf, rakam, tire; / ile başlayıp biter".($dynamic ? ', bir :slug' : '').').';
            }
        }
        $page = (string) ($route['page'] ?? '');
        if (! preg_match('/^[a-z][a-z0-9-]{0,40}$/', $page) || ! glob($dir.'/site/'.$page.'.*.html')) {
            return "{$name}: page, site/<page>.<dil>.html parçalarının adı olmalı ({$page}; npm run module:build).";
        }
        foreach (['title', 'description'] as $field) {
            if (isset($route[$field]) && (! is_array($route[$field]) || array_filter($route[$field], static fn ($v) => ! is_string($v)))) {
                return "{$name}: {$field}, dil → metin olmalı.";
            }
        }
        if (! is_array($route['title'] ?? null) || $route['title'] === []) {
            return "{$name}: title (dil → sayfa başlığı) gerekli.";
        }
        foreach ((array) ($route['zones'] ?? []) as $zone => $def) {
            if (! preg_match('/^[a-zA-Z][a-zA-Z0-9-]*(\.[a-zA-Z0-9-]+)+$/', (string) $zone) || ! is_array($def)
                || array_filter((array) ($def['blocks'] ?? []), static fn ($b) => ! is_array($b) || ! is_string($b['type'] ?? null))) {
                return "{$name}: bölge \"{$zone}\" geçersiz (ad x.y; blocks: [{\"type\": …}]).";
            }
        }

        return null;
    }

    /** Derlemesiz panel sayfasının sorunu (yoksa null): anahtar, adres, yetki, dosyalar. */
    private static function pageProblem(string $dir, string $tool, array $page): ?string
    {
        $key = (string) ($page['key'] ?? '');
        if (! preg_match('/^[a-z][a-z0-9-]{1,40}$/', $key) || ($key !== $tool && ! str_starts_with($key, $tool.'-'))) {
            return "sayfa anahtarı küçük harf ve tireyle, aracın anahtarıyla başlamalı ({$key}).";
        }
        if (! preg_match('#^[a-z0-9-]+(/[a-z0-9:?-]+)*$#', (string) ($page['path'] ?? ''))) {
            return "{$key}: path (adres) gerekli, ör. \"{$key}\" ya da \"{$key}/:tab?\".";
        }
        // İngilizce sitedeki adres (6.0, isteğe bağlı): verilmezse anahtar + path'in parametreleri (`briefs/:id?`).
        if (isset($page['en']) && ! preg_match('#^[a-z0-9-]+(/[a-z0-9:?-]+)*$#', (string) $page['en'])) {
            return "{$key}: en (İngilizce adres) path gibi yazılmalı, ör. \"{$key}/:tab?\".";
        }
        if (trim((string) ($page['label'] ?? '')) === '' || ! preg_match('/^km_[a-z0-9_]+$/', (string) ($page['can'] ?? ''))) {
            return "{$key}: label ve can (yetki, km_…) gerekli.";
        }
        if (isset($page['uses']) && (! is_array($page['uses']) || array_diff($page['uses'], self::PAGE_USES))) {
            return "{$key}: uses şunlardan oluşmalı: ".implode(', ', self::PAGE_USES).'.';
        }
        if (isset($page['tabs']) && (! is_array($page['tabs']) || array_is_list($page['tabs'])
            || array_filter($page['tabs'], static fn ($slug, $tab) => ! preg_match('/^[a-zA-Z][a-zA-Z0-9]*$/', (string) $tab) || ! is_string($slug) || ! preg_match('/^[a-z0-9-]+$/', $slug), ARRAY_FILTER_USE_BOTH))) {
            return "{$key}: tabs, sekme → adresteki parça olmalı, ör. {\"subscribers\": \"aboneler\"}.";
        }
        // İş sayfası app'te de açılır (6.0 aşama 4d, K81): aynı betik ve şablon; yönetimde 4e'ye dek durur.
        if (isset($page['surface']) && $page['surface'] !== 'app') {
            return "{$key}: surface yalnızca \"app\" olabilir (sayfa app'te açılır).";
        }
        if (isset($page['section']) && ! in_array($page['section'], self::SECTIONS, true)) {
            return "{$key}: section şunlardan biri olmalı: ".implode(', ', self::SECTIONS).'.';
        }
        foreach (['script' => 'js', 'template' => 'html', 'style' => 'css'] as $field => $ext) {
            $file = (string) ($page[$field] ?? '');
            if ($file === '' && $field === 'style') {
                continue;
            }
            if (! preg_match('#^panel/[a-z0-9_./-]+\.'.$ext.'$#', $file) || str_contains($file, '..') || ! is_file($dir.'/'.$file)) {
                return "{$key}: {$field} panel/ altında bir .{$ext} dosyası olmalı ({$file}).";
            }
        }

        return null;
    }

    public function key(): string
    {
        return $this->data['key'];
    }

    /** Modül sınıfının tam adı. */
    public function moduleClass(): string
    {
        return $this->data['namespace'].'\\'.$this->data['module'];
    }

    public function compatible(string $version): bool
    {
        return self::satisfies($this->data['kodmob'], $version);
    }

    /** `php/routes.php` (varsa). */
    public function routes(): ?string
    {
        return is_file($file = $this->dir.'/php/routes.php') ? $file : null;
    }

    public function migrations(): ?string
    {
        return is_dir($path = $this->dir.'/database/migrations') ? $path : null;
    }

    /** Sürüm koşulu sağlanıyor mu ("<sürüm>" koşulun bütün parçalarına uyar). */
    public static function satisfies(string $constraint, string $version): bool
    {
        $parts = self::constraint($constraint);
        if ($parts === null) {
            return false;
        }
        $version = self::normalize(preg_replace('/[-+].*$/', '', $version) ?? $version);
        foreach ($parts as [$op, $target]) {
            if (! version_compare($version, $target, $op)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Koşulun parçaları: [[işleç, x.y.z], …]; geçersizse null. `^2.5` → >=2.5.0 <3.0.0.
     *
     * @return list<array{0:string,1:string}>|null
     */
    private static function constraint(string $constraint): ?array
    {
        $tokens = preg_split('/[\s,]+/', trim($constraint), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (! $tokens) {
            return null;
        }
        $out = [];
        foreach ($tokens as $token) {
            if (! preg_match('/^(>=|<=|>|<|==|=|\^)?v?(\d+(?:\.\d+){0,2})$/', $token, $m)) {
                return null;
            }
            $version = self::normalize($m[2]);
            if ($m[1] === '^') {
                $out[] = ['>=', $version];
                $out[] = ['<', ((int) explode('.', $version)[0] + 1).'.0.0'];

                continue;
            }
            $out[] = [in_array($m[1], ['', '='], true) ? '==' : $m[1], $version];
        }

        return $out;
    }

    private static function normalize(string $version): string
    {
        return implode('.', array_slice([...explode('.', $version), '0', '0'], 0, 3));
    }
}
