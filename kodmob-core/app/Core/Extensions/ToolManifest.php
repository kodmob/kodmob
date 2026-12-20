<?php

namespace App\Core\Extensions;

use App\Core\Exceptions\ValidationException;
use App\Core\Extensions\Manifest\AppSection;
use App\Core\Extensions\Manifest\GuideSection;
use App\Core\Extensions\Manifest\LegalSection;
use App\Core\Extensions\Manifest\PanelSection;
use App\Core\Extensions\Manifest\SiteSection;
use App\Core\Extensions\Manifest\VersionConstraint;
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
 *   "app": [...]       (isteğe bağlı; 6.0, K63) app'in sayfaları: anahtar, adres ve ad (Türkçe ve İngilizce), ikon, bölüm
 *                      (`section`: app'in bölümü ya da paketin kendi bölümü), menüdeki başlık (`group`, isteğe bağlı: sol
 *                      menüde paketin bölümleri bu başlık altında toplanır, ör. "Tanımlar"), koşul (`can`: APP_CAN ya da
 *                      yetki), hazır ES modülü (`script`; SDK'yı içe aktarır) ve şablon (`template`; `{lang}` ile dil
 *                      başına) `app/` altında; app açılırken öğrenir (GET /v1/extensions), sayfa ilk açıldığında yükler
 *   tests/             PHP testleri · README.md · LICENSE
 *
 * 5.x'in `account` / `portal` bölümleri (Hesabım, portal) 6.0'dan beri okunmaz; `kodmob:tool check` uyarır (ToolLint).
 *
 * Anahtar klasörün adıdır; çatının modül anahtarlarıyla çakışamaz. Uyum: `"kodmob": ">=1.0 <2"` (boşlukla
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
     * App sayfasının temel koşulları (`app[].can`): boş (oturumu olan herkes) ya da e-postası / telefonu doğrulanmış kişi;
     * bunun dışında bir yetki adı (`km_…`). Koşul menüyü süzer; verinin korunması paketin uçlarında.
     */
    public const APP_CAN = ['', 'verified'];

    /** App'in kendi sayfaları (kodmob-frontend src/app/routes.js): paket aynı anahtarı ya da adresi kullanamaz. */
    public const APP_RESERVED = ['overview', 'accountProfile', 'accountSignIn', 'accountPrivacy', 'accountContact', 'notifications', 'notFound'];

    /**
     * @param  array{key:string,label:string,description:string,version:string,kodmob:string,author:string,license:string,namespace:string,module:string,homepage:string,icon:string,kind:string,table_prefix:string,shell:bool}  $data
     * @param  list<string>  $requires  takıldığı modüller (`"requires": ["commerce"]`; çatının ya da başka paketin anahtarı)
     * @param  array<string,string>  $publicRoutes  herkese açık uçlar ("POST v1/yol" → gerekçe; ör. ödeme sağlayıcısının
     *                                              imzalı bildirimi). Mimari testi bu listeyi çatınınkine ekler.
     * @param  list<array<string,mixed>>  $panelPages  derlemesiz panel sayfaları (`panel`; dosya yolları paketin köküne göre)
     * @param  string  $source  COMMUNITY (`extensions/`) ya da ModuleDescriptor::FRAMEWORK (`app/Modules/`)
     * @param  list<array<string,mixed>>  $sitePages  site sayfaları (`site.routes`; denetlenmiş)
     * @param  array<string,string>  $siteSlots  yuva → parça (`site.slots`)
     * @param  array{script?:string,topbar?:string,style?:string}  $panelShell  panelin her sayfasındaki parça (`panel_shell`)
     * @param  array<string,array<string,mixed>>  $panelTypes  içerik türlerinin panel tanımı (`types`; denetlenmiş)
     * @param  list<array{key:string,path:array{tr:string,en:string},label:array<string,string>,icon:string,section:string,can:string,menu:bool,order:int,script:string,template:string,style:?string,group?:array<string,string>}>  $appPages
     *                                                                                                                                                                                                                                          app'in sayfaları (`app`; denetlenmiş)
     * @param  list<array{key:string,surface:string,title:array<string,string>,summary:array<string,string>,audience:?array<string,string>,icon:string,tone:string,minutes:int,can:string,file:string}>  $guides
     */
    public function __construct(public readonly string $dir, public readonly array $data, public readonly array $requires = [], public readonly array $publicRoutes = [], public readonly array $panelPages = [], public readonly string $source = self::COMMUNITY, public readonly array $sitePages = [], public readonly array $siteSlots = [], public readonly array $panelShell = [], public readonly array $panelTypes = [], public readonly array $appPages = [], public readonly array $guides = []) {}

    /**
     * Klasördeki tanımı okur ve denetler; hata: alan → Türkçe ileti. `$folder`: klasörün adı anahtarla aynı
     * olmalı (kurulu paket; kurulmadan önce açılan zip'te değil). Bölümlerin denetimi `Manifest\*Section`'larda.
     */
    public static function read(string $dir, bool $folder = true): self
    {
        $dir = rtrim($dir, '/\\');
        $file = $dir.'/'.self::FILE;
        $raw = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($raw)) {
            throw ValidationException::field('manifest', MessageCatalog::format('Araç tanımı yok ya da bozuk: {file}', ['file' => self::FILE]));
        }
        $data = array_map(static fn ($v) => is_scalar($v) ? trim((string) $v) : '', array_intersect_key($raw, array_flip(self::HEADER)))
            + array_fill_keys(self::HEADER, '');
        // Ücretli paketin Keşfet'teki vitrin kopyası (tanım ve belgeler; kod lisansla gelir): kurulmaz, yüklenmez.
        $data['shell'] = ($raw['shell'] ?? false) === true;
        $errors = [];
        // Tabloların kısa öneki (isteğe bağlı, ör. "apt_"): yoksa tablo adı anahtarla başlar (ToolLint).
        if ($data['table_prefix'] !== '' && ! preg_match('/^[a-z][a-z0-9]{1,15}_$/', $data['table_prefix'])) {
            $errors['table_prefix'] = 'table_prefix küçük harf ve rakamla, alt çizgiyle biter (ör. "apt_").';
        }
        $requires = $raw['requires'] ?? [];
        if (! is_array($requires) || ! array_is_list($requires) || array_filter($requires, static fn ($r) => ! is_string($r) || ! preg_match(self::KEY, $r) || $r === $data['key'])) {
            $errors['requires'] = 'requires, takıldığı modüllerin anahtar listesi olmalı, ör. ["commerce"].';
            $requires = [];
        }
        $public = $raw['public'] ?? [];
        if (! is_array($public) || array_is_list($public) && $public !== []
            || array_filter($public, static fn ($reason, $route) => ! is_string($reason) || trim($reason) === '' || ! preg_match('#^(GET|POST|PUT|PATCH|DELETE) v1/[a-z0-9/{}_-]+$#', (string) $route), ARRAY_FILTER_USE_BOTH)) {
            $errors['public'] = 'public, herkese açık uçların gerekçeli listesi olmalı, ör. {"POST v1/shop/payments/x": "imzalı bildirim"}.';
            $public = [];
        }
        [$pages, $errors['panel']] = PanelSection::pages($dir, $data['key'], $raw['panel'] ?? []);
        [$sitePages, $errors['site']] = SiteSection::routes($dir, $raw['site'] ?? []);
        [$panelTypes, $errors['types']] = PanelSection::types($raw['types'] ?? []);
        [$siteSlots, $slots] = SiteSection::slots($dir, $raw['site'] ?? []);
        $errors['site'] = $slots ?? $errors['site'];
        [$appPages, $errors['app']] = AppSection::pages($dir, $raw['app'] ?? []);
        [$panelShell, $errors['panel_shell']] = PanelSection::shell($dir, $raw['panel_shell'] ?? []);
        [$guides, $errors['guides']] = GuideSection::guides($dir, $raw['guides'] ?? []);
        $errors += self::headerErrors($dir, $data, $folder);
        $errors['legal'] = LegalSection::problem($dir);
        $errors = array_filter($errors, static fn ($error) => $error !== null);
        if ($errors) {
            throw ValidationException::fields($errors, 'Araç tanımı geçersiz ('.self::FILE.'): '.implode(' ', $errors));
        }

        return new self($dir, $data, array_values(array_unique($requires)), $public, $pages, self::COMMUNITY, $sitePages, $siteSlots, $panelShell, $panelTypes, $appPages, $guides);
    }

    /** Tanımın düz alanları. */
    private const HEADER = ['key', 'label', 'description', 'version', 'kodmob', 'author', 'license', 'namespace', 'module', 'homepage', 'icon', 'kind', 'table_prefix'];

    /** @return array<string,string> düz alanların sorunları */
    private static function headerErrors(string $dir, array $data, bool $folder): array
    {
        $errors = [];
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
        if (VersionConstraint::parse($data['kodmob']) === null) {
            $errors['kodmob'] = 'Uyumlu çatı sürümü yazılmalı, ör. ">=1.0 <2".';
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

        return $errors;
    }

    /**
     * Denetimin kodunun damgası: tanım önbelleği (Extensions) bu dosyalardan biri değişince baştan denetlenir.
     */
    public static function codeStamp(): string
    {
        $files = [__FILE__, ...(glob(__DIR__.'/Manifest/*.php') ?: [])];

        return md5(implode('|', array_map(static fn (string $file) => basename($file).'@'.@filemtime($file), $files)));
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

    /** Sürüm koşulu sağlanıyor mu ("<sürüm>" koşulun bütün parçalarına uyar; Manifest\VersionConstraint). */
    public static function satisfies(string $constraint, string $version): bool
    {
        return VersionConstraint::satisfies($constraint, $version);
    }
}
