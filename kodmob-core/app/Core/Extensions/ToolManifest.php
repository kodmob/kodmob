<?php

namespace App\Core\Extensions;

use App\Core\Exceptions\ValidationException;

/**
 * Modülün tanımı (`kodmob-tool.json`; docs/arac-paketi.md): resmî modül ve topluluk paketi aynı biçimde. Tek klasör:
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
 *   "account": [...]   (isteğe bağlı) üye paneli sayfaları (Hesabım; Site üyeliği modülü sunar): anahtar, parça
 *                      (`site/<page>.<dil>.html`), ad, ikon, koşul (`can`: ACCOUNT_CAN), sıra
 *   tests/             PHP testleri · README.md · LICENSE
 *
 * Anahtar klasörün adıdır; çatının modül anahtarlarıyla çakışamaz. Uyum: `"kodmob": ">=4.0 <5"` (boşlukla
 * ayrılmış koşullar: >=, >, <=, <, =, ^). İsteğe bağlı `"requires": ["commerce"]`: paket o modüle takılır,
 * o açık değilken kapalıdır.
 */
final class ToolManifest
{
    public const FILE = 'kodmob-tool.json';

    public const KEY = '/^[a-z][a-z0-9-]{1,30}$/';

    /** Modülün kaynağı: çatıyla gelen resmî modül (`modules/`) ya da kurulan topluluk paketi (`extensions/`). */
    public const OFFICIAL = 'official';

    public const COMMUNITY = 'extension';

    /** Resmî modüllerin ad alanı öneki. */
    public const OFFICIAL_NAMESPACE = 'Kodmob';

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
     * Denetim her zaman sunucuda yapılır (PortalRegistry + Kodmob\Members\AccountPages).
     */
    public const ACCOUNT_CAN = ['member', 'verified', 'org', 'org.manager', 'org.owner'];

    /** Portal sayfasının yerleşim kipleri (`default`, `wide`, `full`, `custom`). */
    public const PORTAL_LAYOUTS = ['default', 'wide', 'full', 'custom'];

    /**
     * @param  array{key:string,label:string,description:string,version:string,kodmob:string,author:string,license:string,namespace:string,module:string,homepage:string,icon:string,kind:string,table_prefix:string}  $data
     * @param  list<string>  $requires  takıldığı modüller (`"requires": ["commerce"]`; çatının ya da başka paketin anahtarı)
     * @param  array<string,string>  $publicRoutes  herkese açık uçlar ("POST v1/yol" → gerekçe; ör. ödeme sağlayıcısının
     *                                              imzalı bildirimi). Mimari testi bu listeyi çatınınkine ekler.
     * @param  list<array<string,mixed>>  $panelPages  derlemesiz panel sayfaları (`panel`; dosya yolları paketin köküne göre)
     * @param  string  $source  OFFICIAL (çatının `modules/`'ü) ya da COMMUNITY (`extensions/`)
     * @param  list<array<string,mixed>>  $sitePages  site sayfaları (`site.routes`; denetlenmiş)
     * @param  array<string,string>  $siteSlots  yuva → parça (`site.slots`)
     * @param  list<array{key:string,path:string,page:string,label:array<string,string>,icon:string,group:string,layout:string,can:string,order:int}>  $accountPages
     *                                                                                                                                                                üye paneli / portal sayfaları (`account` / `portal`; denetlenmiş)
     * @param  array{script?:string,topbar?:string,style?:string}  $panelShell  panelin her sayfasındaki parça (`panel_shell`)
     */
    public function __construct(public readonly string $dir, public readonly array $data, public readonly array $requires = [], public readonly array $publicRoutes = [], public readonly array $panelPages = [], public readonly string $source = self::COMMUNITY, public readonly array $sitePages = [], public readonly array $siteSlots = [], public readonly array $accountPages = [], public readonly array $panelShell = []) {}

    /**
     * Klasördeki tanımı okur ve denetler; hata: alan → Türkçe ileti. `$folder`: klasörün adı anahtarla aynı
     * olmalı (kurulu paket; kurulmadan önce açılan zip'te değil).
     */
    public static function read(string $dir, bool $folder = true, string $source = self::COMMUNITY): self
    {
        $dir = rtrim($dir, '/\\');
        $file = $dir.'/'.self::FILE;
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($data)) {
            throw ValidationException::field('manifest', 'Araç tanımı yok ya da bozuk: '.self::FILE);
        }
        $requires = $data['requires'] ?? [];
        $public = $data['public'] ?? [];
        $panel = $data['panel'] ?? [];
        $site = $data['site'] ?? [];
        $account = $data['account'] ?? [];
        $portal = $data['portal'] ?? [];
        $shell = $data['panel_shell'] ?? [];
        $data = array_map(static fn ($v) => is_scalar($v) ? trim((string) $v) : '', array_intersect_key($data, array_flip(['key', 'label', 'description', 'version', 'kodmob', 'author', 'license', 'namespace', 'module', 'homepage', 'icon', 'kind', 'table_prefix'])))
            + ['key' => '', 'label' => '', 'description' => '', 'version' => '', 'kodmob' => '', 'author' => '', 'license' => '', 'namespace' => '', 'module' => '', 'homepage' => '', 'icon' => '', 'kind' => '', 'table_prefix' => ''];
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
                $pages[] = array_intersect_key($page, array_flip(['key', 'path', 'label', 'icon', 'section', 'can', 'guide', 'hint', 'menu', 'script', 'template', 'style', 'uses', 'tabs']));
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
                $sitePages[] = array_intersect_key($route, array_flip(['name', 'paths', 'page', 'title', 'description', 'noindex', 'sitemap', 'dynamic', 'zones', 'needs']));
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
        // Üye paneli / portal sayfaları (`account` ve `portal` birleşir): parça site/<page>.<dil>.html, koşul `can`.
        $accountPages = [];
        $accountKeys = [];
        foreach (['account' => $account, 'portal' => $portal] as $sectionName => $entries) {
            if (! is_array($entries) || ! array_is_list($entries)) {
                $errors[$sectionName] = "{$sectionName}, üye / portal sayfalarının listesi olmalı.";

                continue;
            }
            foreach ($entries as $i => $entry) {
                $entry = is_array($entry) ? $entry : [];
                $problem = self::accountProblem($dir, $data['key'], $entry, $source)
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
        if ($data['kind'] !== '' && ! in_array($data['kind'], self::KINDS, true)) {
            $errors['kind'] = 'kind, "base" (temel yapı) ya da "tool" (araç) olmalı.';
        }
        if ($data['kind'] === 'base' && $source !== self::OFFICIAL) {
            $errors['kind'] = 'Temel yapı ("base") yalnızca çatının resmî modülü olabilir.';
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
            $errors['kodmob'] = 'Uyumlu çatı sürümü yazılmalı, ör. ">=4.0 <5".';
        }
        if (! preg_match(self::NAMESPACE_PATTERN, $data['namespace']) || in_array(explode('\\', $data['namespace'])[0], self::RESERVED, true)) {
            $errors['namespace'] = 'Ad alanı kendi adınızla başlamalı, ör. "KodmobTools\\StokTakibi" (App, Tests, Illuminate… olamaz).';
        } elseif (($source === self::OFFICIAL) !== str_starts_with($data['namespace'], self::OFFICIAL_NAMESPACE.'\\')) {
            // Resmî modülün ad alanı Kodmob\…; topluluk paketi bu öneki alamaz (çatının sınıfıyla karışmasın).
            $errors['namespace'] = $source === self::OFFICIAL
                ? 'Resmî modülün ad alanı "Kodmob\\" ile başlamalı, ör. "Kodmob\\Newsletter".'
                : 'Ad alanı "Kodmob\\" ile başlayamaz (resmî modüllerin); kendi adınızı kullanın, ör. "KodmobTools\\StokTakibi".';
        }
        if (! preg_match('/^[A-Z][A-Za-z0-9]*$/', $data['module'])) {
            $errors['module'] = 'Modül sınıfının adı yazılmalı, ör. "StokTakibiModule".';
        } elseif (! is_file($dir.'/php/'.$data['module'].'.php')) {
            $errors['module'] = "Modül sınıfı yok: php/{$data['module']}.php";
        }
        if ($folder && $data['key'] !== '' && basename($dir) !== $data['key']) {
            $errors['key'] = "Klasörün adı anahtarla aynı olmalı: {$data['key']}";
        }
        if ($errors) {
            throw ValidationException::fields($errors, 'Araç tanımı geçersiz ('.self::FILE.'): '.implode(' ', $errors));
        }

        return new self($dir, $data, array_values(array_unique($requires)), $public, $pages, $source, $sitePages, $siteSlots, $accountPages, $panelShell);
    }

    /**
     * Üye paneli sayfasının sorunu (yoksa null). Topluluk paketinin anahtarı paketin anahtarıyla başlar (resmî
     * modüller çatının ortak sayfalarını da verir: profil, güvenlik…).
     */
    private static function accountProblem(string $dir, string $tool, array $entry, string $source): ?string
    {
        $key = (string) ($entry['key'] ?? '');
        if (! preg_match('/^[a-z][a-z0-9-]{1,40}$/', $key)) {
            return "anahtar (key) küçük harf, rakam ve tire olmalı ({$key}).";
        }
        if ($source !== self::OFFICIAL && $key !== $tool && ! str_starts_with($key, $tool.'-')) {
            return "{$key}: anahtar aracın anahtarıyla başlamalı ({$tool} ya da {$tool}-…).";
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
