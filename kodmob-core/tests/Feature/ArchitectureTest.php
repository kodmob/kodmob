<?php

namespace Tests\Feature;

use App\Core\Activity\LogActivity;
use App\Core\Events\EventCatalog;
use App\Core\Extensions\Extensions;
use App\Core\Module;
use App\Core\Modules;
use App\Core\Security\Capability;
use App\Core\Settings\SettingsRegistry;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/**
 * Mimari kurallar (CLAUDE.md; docs/done-sozlesme-raporu.md §4.3). Kod incelemesinde gözden kaçabilecek kurallar
 * burada otomatik denetlenir. Bir kural bilerek esnetilecekse izin listesine gerekçesiyle eklenir; listeler
 * küçülmeli, büyümemeli.
 */
class ArchitectureTest extends TestCase
{
    /** Kurulu araç paketlerinin uçları da aynı kurallara uyar (TestCase::$extensions). */
    protected bool $extensions = true;

    /** Kurallar bütün isteğe bağlı modüllerle denetlenir (yetkileri ve olayları yalnızca açıkken tanımlı). */
    protected function setUp(): void
    {
        // Uygulama açılmadan: çatının bütün isteğe bağlı modülleri (kurulu paketler zaten açık).
        $all = implode(',', array_keys(Modules::bundled()));
        putenv('KODMOB_MODULES='.$all);
        $_ENV['KODMOB_MODULES'] = $_SERVER['KODMOB_MODULES'] = $all;
        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        putenv('KODMOB_MODULES');
        unset($_ENV['KODMOB_MODULES'], $_SERVER['KODMOB_MODULES']);
    }

    /** Yetki (cap:) istemeyen uçlar: yöntem + adres → gerekçe. */
    private const PUBLIC_ROUTES = [
        'GET v1' => 'API kökü (sürüm ve sağlık)',
        'GET v1/auth/methods' => 'giriş sayfasının yöntemleri (ad, simge; kişisel veri yok)',
        'POST v1/auth/token' => 'giriş',
        'POST v1/auth/two-factor' => 'girişin ikinci adımı: 5 dk, 5 denemelik bilet + kod, giriş kilidi (LoginChain; throttle)',
        'POST v1/auth/register' => 'kayıt: ayar kapalıysa 403; tuzak alan, süre denetimi, onay, şifre kuralı (Registration; throttle)',
        'GET v1/auth/verify' => 'e-postadaki doğrulama bağlantısı: 24 saatlik, tek kullanımlık (EmailVerification; throttle)',
        'GET v1/auth/me' => 'kişinin kendi özeti ve sonraki adımı; jeton yeterli (auth.jwt)',
        'POST v1/auth/verify' => 'e-posta doğrulama kodu; jeton yeterli (auth.jwt), 5 yanlış denemede kod düşer',
        'POST v1/auth/verify/resend' => 'doğrulama kodunu yeniden gönderir; jeton yeterli (auth.jwt), saatte 3',
        'POST v1/auth/token/refresh' => 'oturum yenileme (HttpOnly çerez)',
        'POST v1/auth/token/revoke' => 'çıkış; jeton yeterli (auth.jwt)',
        'POST v1/auth/handoff' => 'projeler arası geçiş: ana projenin verdiği tek kullanımlık, 60 sn anahtar (Handoff; throttle)',
        'POST v1/auth/forgot' => 'şifremi unuttum: yanıt kişiden bağımsız, kişi başına saatte 3 gönderim (PasswordReset; throttle)',
        'POST v1/auth/reset' => 'yeni şifre: tek kullanımlık bağlantı / kod, yanlış deneme sınırı (PasswordReset; throttle)',
        'POST v1/auth/passkey/options' => 'geçiş anahtarı girişinin sorgusu: 5 dk, tek kullanımlık (WebAuthn; throttle)',
        'POST v1/auth/passkey' => 'geçiş anahtarıyla giriş: imza, köken, alan adı, UV doğrulanır (Passkeys; throttle)',
        // Kişinin kendi hesabı (6.0, Hesabım app'te; K18, K55): jeton yeterli (auth.jwt), her uç yalnızca oturumdaki kişiye.
        'PUT v1/me' => 'kendi adı ve e-postası; e-posta yeni adres doğrulanınca geçer (EmailChange, K54; throttle)',
        'POST v1/me/email/confirm' => 'yeni adrese gelen kod: kişiye ve adrese bağlı, 5 yanlış denemede düşer (EmailChange; throttle)',
        'POST v1/me/email/resend' => 'e-posta değişikliğinin kodunu yeniden gönderir: saatte 3 (EmailChange; throttle)',
        'DELETE v1/me/email' => 'bekleyen e-posta değişikliğinden vazgeçer',
        'POST v1/me/avatar' => 'kendi fotoğrafı: Medya\'nın sınırları (JPG, PNG, WebP; 10 MB; yeniden kodlanır, EXIF silinir; throttle)',
        'DELETE v1/me/avatar' => 'kendi fotoğrafını kaldırır',
        'PUT v1/me/phone' => 'kendi telefonu; SMS varsa yeni numara kodla doğrulanınca geçer, doğrulanmış numara tekil (PhoneChange, K57; throttle)',
        'POST v1/me/phone/confirm' => 'numaraya gelen kod: kişiye ve numaraya bağlı, 5 yanlış denemede düşer (PhoneChange; throttle)',
        'POST v1/me/phone/resend' => 'telefon değişikliğinin kodunu yeniden gönderir: kişi ve numara başına saatte 3 (PhoneChange; throttle)',
        'DELETE v1/me/phone/pending' => 'bekleyen telefon değişikliğinden vazgeçer',
        'GET v1/me/privacy' => 'kendi gizlilik ayarları ve profil bilgileri (Privacy, K59)',
        'PUT v1/me/privacy' => 'kendi gizlilik ayarları ve profil bilgileri (Privacy, K59; throttle)',
        'GET v1/me/export' => 'kendi verisinin JSON dosyası, gizli değer yok (AccountExport, K59; throttle)',
        'GET v1/me/contact' => 'kendi iletişim tercihleri (ContactPreferences, K60)',
        'PUT v1/me/contact' => 'kendi iletişim tercihleri: duyuru iletileri için izin, iletilerin dili (ContactPreferences, K60; throttle)',
        'POST v1/auth/external' => 'dış hesapla girişin sonu: dönüşün tek kullanımlık, 2 dakikalık anahtarı; zincir (ExternalLogin, K61; throttle)',
        'GET v1/me/identities' => 'kendi bağlı hesapları (ExternalLogin, K61)',
        'POST v1/me/identities/{method}' => 'kendi hesabına bağlamanın başı: tek kullanımlık bağlama anahtarı, 10 dakika (ExternalLogin, K61; throttle)',
        'DELETE v1/me/identities/{method}' => 'kendi bağlı hesabını kaldırır; son giriş yöntemi kaldırılamaz (ExternalLogin, K61)',
        'DELETE v1/me' => 'kendi hesabını siler: yalnızca yönetime giremeyen kişi, şifre ve onay sözcüğüyle (AccountErasure, K58; throttle)',
        // Dosya ekleri kaynağın adresinde (K68): oturum; yetki kaydın kuralından (modülün Attachments::subject view / edit).
        'GET v1/attachments/{type}/{id}' => 'kaydın dosyaları: oturum, kaydın görme kuralı (Attachments::subject)',
        'POST v1/attachments/{type}/{id}' => 'kayda dosya: oturum, kaydın düzenleme kuralı, uzantı ve boyut sınırı (Attachments; throttle)',
        'GET v1/attachments/file/{aid}' => 'dosyayı indirir: oturum, bağlı kaydın görme kuralı; her zaman ek olarak (Attachments; throttle)',
        'DELETE v1/attachments/file/{aid}' => 'dosyayı siler: oturum, bağlı kaydın düzenleme kuralı (Attachments)',
        'PUT v1/me/password' => 'kendi şifresi: şu anki şifre gerekir, öbür oturumlar kapanır (throttle)',
        'GET v1/me/passkeys' => 'kendi geçiş anahtarları',
        'POST v1/me/passkeys/options' => 'geçiş anahtarı ekleme sorgusu: 5 dk, tek kullanımlık (WebAuthn; throttle)',
        'POST v1/me/passkeys' => 'geçiş anahtarı ekler: imza ve köken doğrulanır (Passkeys; throttle)',
        'DELETE v1/me/passkeys/{id}' => 'kendi geçiş anahtarını siler (başkasınınki 404)',
        'GET v1/me/sessions' => 'kendi açık oturumları',
        'DELETE v1/me/sessions/{id}' => 'kendi oturumunu kapatır (başkasınınki 404)',
        'POST v1/me/sessions/end-others' => 'bu cihaz dışındaki kendi oturumlarını kapatır',
        'POST v1/me/two-factor/setup' => 'iki adımlı doğrulama kurulumu: şifre onaylı (throttle)',
        'POST v1/me/two-factor/confirm' => 'iki adımlı doğrulamayı açar: uygulamadaki kod (throttle)',
        'POST v1/me/two-factor/disable' => 'iki adımlı doğrulamayı kapatır: şifre onaylı (throttle)',
        'POST v1/me/two-factor/recovery' => 'yeni yedek kodlar: şifre onaylı (throttle)',
        // Kişinin bildirimleri ve anlık bildirim cihazları (6.0, app'in zili; K56): her uç yalnızca oturumdaki kişininkine.
        'GET v1/notifications' => 'kendi bildirimleri (yüzeye göre)',
        'POST v1/notifications/read' => 'kendi bildirimlerini okundu sayar',
        'POST v1/notifications/unread' => 'kendi bildirimlerini okunmadı sayar',
        'POST v1/notifications/delete' => 'kendi bildirimlerini siler (başkasınınki sayılmaz)',
        'GET v1/addresses/provinces' => 'adres seçicisi: Türkiye illeri (çatının hazır verisi; yalnızca okuma, throttle)',
        'GET v1/addresses/provinces/{id}/districts' => 'adres seçicisi: ilin ilçeleri (hazır veri; throttle)',
        'GET v1/addresses/districts/{id}/neighborhoods' => 'adres seçicisi: ilçenin mahalleleri, sitenin ekledikleri dahil (kişisel veri yok; throttle)',
        'GET v1/addresses/districts/{id}/streets' => 'adres seçicisi: mahallenin cadde / sokakları (sitenin ekledikleri; kişisel veri yok; throttle)',
        'GET v1/announcements' => 'kendi duyuruları: yayındakiler ve kişinin okundu kaydı (K39)',
        'POST v1/announcements/read' => 'kendi okundu kaydı: yalnızca yayındaki duyurular (K39)',
        'GET v1/records/plan' => 'silme planı: türün silme yetkisi denetleyicide (app tabloları da; 4d K83)',
        'POST v1/records/hide' => 'silme: türün silme yetkisi denetleyicide (app tabloları da; 4d K83)',
        'GET v1/history' => 'İşlemlerim: kendi işlemleri; Tüm İşlemler yetkinin bölümleri (HistoryScope; app de, 4f1 K89)',
        'GET v1/history/stats' => 'İşlemlerim göstergeleri: aynı kapsam (HistoryScope)',
        'GET v1/history/options' => 'bölümler; kişi listesi yalnızca Tüm İşlemler sekmesini görene',
        'GET v1/history/{id}' => 'işlemin ayrıntısı: kapsam dışındaysa 403 (HistoryScope::assertAllows)',
        'GET v1/push' => 'kendi cihazlarının anlık bildirim durumu',
        'POST v1/push/subscribe' => 'bu cihazı kendi hesabına anlık bildirime yazar (throttle)',
        'POST v1/push/unsubscribe' => 'kendi cihazını anlık bildirimden çıkarır',
        'POST v1/push/test' => 'kendi cihazlarına deneme bildirimi (throttle)',
        'GET v1/page-data' => 'ziyaretçi sayfa verisi',
        'GET v1/search-index' => 'site içi arama dizini',
        'GET v1/site-search' => 'sunucu araması: yalnızca yayındaki kayıtlar, sözcük sayısı ve uzunluğu sınırlı (throttle)',
        'GET v1/setup' => 'kurulum adresi; SETUP_TOKEN ister',
        'POST v1/setup' => 'kurulum adresi (ilk yönetici); SETUP_TOKEN ister',
        'GET v1/site' => 'ziyaretçiye açık site bilgileri',
        'GET v1/suggest' => '404 sayfasındaki öneriler',
        'GET v1/theme.css' => 'panelde verilen site renkleri (ziyaretçinin tarayıcısı ister)',
        'GET v1/manifest.webmanifest' => 'web uygulaması bildirimi: site adı, renk, ikon adresleri (telefona ekleme)',
        'GET v1/extensions' => 'Derlemesiz paketlerin panel sayfaları: ad, adres, yetki adı ve dosya adresleri (sayfa yetkisiz görünmez); panel girişten önce okur',
        'GET v1/extensions/{key}/{path}' => 'Paketin panel/ ve public/ dosyaları (js, html, css, görsel): sabit uzantı listesi, klasör dışına çıkılamaz, kapalı paket 404',
        'GET v1/icon/{size}.png' => 'proje ikonu: sekme, telefona eklenen uygulama, anlık bildirim (yalnızca sabit boylar)',
        'POST v1/remote/handshake' => 'Kodmob Remote tek kullanımlık Ed25519 bilet değişimi (KRP v1; opt-in KODMOB_REMOTE_ENABLED, JWKS + jti replay koruması, throttle)',
    ];

    /** Çekirdekten (app/Core) modüllere bugün var olan bağımlılıklar: dosya → modül sınıfları. Yenisi gerekçe ister. */
    private const CORE_TO_MODULES = [
        'Content/ContentType.php' => ['Live\PulseFile', 'Media\MediaLibrary'],
        'Content/ContentLinks.php' => ['Media\MediaLibrary'],
        'Content/Fields.php' => ['Media\MediaLibrary'],
        'Content/MediaPayload.php' => ['Media\ImageProcessor', 'Media\MediaLibrary'],
        'Content/Types.php' => ['Blog\BlogPosts'],
        'Search/SearchRegistry.php' => ['Auth\Models\User'],
        'Storage/Attachments.php' => ['Auth\Models\User'],
        'Setup/Deploy.php' => ['I18n\I18nConfig', 'Seo\Services\SeoConfig', 'Site\Render\ModulePages'],
        'Setup/DeployCheck.php' => ['Auth\Models\User'],
        'Setup/SetupController.php' => ['Auth\Models\User', 'Content\Backup'],
        'Sites/SiteRegistry.php' => ['Auth\Models\User'],
        'Sites/Sites.php' => ['Auth\Services\Jwt', 'Blog\BlogPosts', 'Media\MediaLibrary', 'Site\Legal\LegalDocs'],
        'Support/SiteManifest.php' => ['Site\Render\ModulePages', 'Site\Render\Router'],
    ];

    /** @var array<string,list<string>> çekirdeğin bugün bildiği isteğe bağlı modüller (dosya → modül klasörü ya da anahtarı) */
    private const OPTIONAL_KNOWN = [
        'app/Core/Content/Types.php' => ['Blog', 'blog'],
        'app/Core/Sites/Sites.php' => ['Blog'],
        'app/Modules/Content/Backup.php' => ['Blog'],
        'app/Modules/Content/Http/AdminContentController.php' => ['Blog'],
        'app/Modules/Content/PageData.php' => ['Blog'],
        'app/Modules/I18n/LanguageReport.php' => ['Blog'],
        'app/Modules/Records/RecordsController.php' => ['Blog'],
        'app/Modules/Seo/Services/LinkChecker.php' => ['Blog'],
        'app/Modules/Site/Http/LayoutsController.php' => ['Blog', 'blog'],
        'app/Modules/Site/Render/SiteFeeds.php' => ['Blog'],
        'app/Modules/Site/Render/Suggestions.php' => ['Blog'],
        'app/Modules/Users/UsersController.php' => ['sms'],
    ];

    /** Statik dizi tutan ama site değişiminde sıfırlanması gerekmeyen sınıflar → gerekçe. */
    private const STATIC_NOT_SITE_DATA = [
        'Activity' => 'istek içi işlem kaydı durumu; LogActivity her istekte sıfırlar',
        'Addresses' => 'çatının hazır adres verisi (il, ilçe, mahalle; dosyadan): her sitede aynı, sitenin ekledikleri her seferinde veritabanından',
        'Capability' => 'modüllerin yetkileri kodla tanımlanır (açılışta ProvidesCapabilities)',
        'CapabilityRegistry' => 'AI-Native yetenek sözleşmeleri kodla tanımlanır (açılışta Boots)',
        'CausalContext' => 'istek içi nedensellik iz bağlamı; PropagateCausalContext her istekte sıfırlar',
        'MessageCatalog' => 'mesajların İngilizcesi dosyalardan (çatı, proje, kurulu paketler); site verisi değil',
        'OracleRegistry' => 'AI-Native doğrulama orakılları kodla tanımlanır (açılışta Boots)',
        'EventCatalog' => 'olay türleri kodla tanımlanır',
        'Attachments' => 'dosya bağlanabilen kayıtlar kodla kaydedilir (açılışta Boots)',
        'Csp' => 'dış kaynaklar kodla kaydedilir (açılışta Boots / Csp::allow); politika dosyası sitenin depolamasında',
        'Extensions' => 'araç paketleri kurulumun tamamının (klasör), siteden bağımsız',
        'BlockLibrary' => 'km-blocks.json dosya yoluyla anahtarlı; alt sitenin kökü (dolayısıyla yolu) ayrı',
        'BlockRenderer' => 'ayrıştırılmış blok şablonları şablonun içeriğiyle anahtarlı',
        'Payments' => 'mağazanın ödeme yöntemleri kodla tanımlanır (modüllerin boot()\'u)',
        'CartLines' => 'mağazanın satır türleri kodla tanımlanır (modüllerin boot()\'u)',
        'IndexNow' => 'istek sonunda gönderilen kuyruk',
        'JobRunner' => 'iş türleri kodla tanımlanır',
        'Transfer' => 'aktarım birimleri kodla kaydedilir (modüllerin boot()\'u)',
        'ModuleBlocks' => 'modül bloklarının okunmuş dosyaları klasör, sürüm ve değişme zamanıyla anahtarlı; siteye bağlı değil',
        'ModulePages' => 'modül rotaları sitenin derleme dosyasının yolu ve açık modüllerle anahtarlı (site değişince anahtar da değişir)',
        'RecordKinds' => 'modüllerin kayıt türleri kodla tanımlanır (boot())',
        'EventGroups' => 'modüllerin olay grupları kodla tanımlanır (boot())',
        'MediaUsage' => 'görselin kullanıldığı yerler kodla tanımlanır (modüllerin boot()\'u)',
        'MemberReports' => 'şikâyet edilebilen konular kodla tanımlanır (modüllerin boot()\'u)',
        'Owners' => 'kayıt sahiplerinin ad çözücüleri kodla tanımlanır (modüllerin boot()\'u)',
        'AppPageGates' => 'app sayfalarının kişiye göre koşulları kodla tanımlanır (modüllerin boot()\'u)',
        'AccountPages' => 'üye paneli sayfalarının koşulları kodla tanımlanır (modüllerin boot()\'u)',
        'Organizations' => 'kurum silinirken çalışan işlevler kodla tanımlanır (modüllerin boot()\'u)',
        'Reports' => 'şikâyet edilebilen konular kodla tanımlanır (modüllerin boot()\'u; Engelleme ve şikâyet paketi)',
        'Orgs' => 'kurum silinirken çalışan işlevler kodla tanımlanır (modüllerin boot()\'u; Kurumlar paketi)',
        'PageData' => 'modüllerin sayfa verisi sağlayıcıları kodla tanımlanır (boot())',
        'PublicProfile' => 'herkese açık profilin bölümleri kodla tanımlanır (modüllerin boot()\'u)',
        'Modules' => 'çatının modüllerinin tanımları kod klasörlerinden (app/Modules); siteye bağlı değil',
        'RequestGates' => 'paketlerin istek kapıları kodla eklenir (modüllerin boot()\'u)',
        'MemberProfile' => 'profilin bölümleri kodla tanımlanır (modüllerin boot()\'u)',
        'PulseFile' => 'istek sonunda yazılan canlı şerit kuyruğu',
        'RdapBootstrap' => 'IANA RDAP listesi, siteden bağımsız',
        'SearchRegistry' => 'arama sağlayıcıları kodla tanımlanır',
        'SettingsRegistry' => 'ayar tanımları kodla tanımlanır',
        'SiteContext' => 'site seçiminin kendisi',
        'SkillRegistry' => 'Jarvis araçları kodla tanımlanır',
        'SmsProviders' => 'SMS sağlayıcıları kodla tanımlanır (çatı ve paketlerin modül boot kancası)',
    ];

    /** Veritabanına özgü SQL kalıpları; yalnızca app/Core/Database içinde. */
    private const DRIVER_SQL = '/\b(ILIKE|GROUP_CONCAT|STRING_AGG|DATE_FORMAT|JSON_EXTRACT|IFNULL)\b|\bPRAGMA\s+[a-z_]+|strftime\(|pg_[a-z_]+\(|getDriverName\(\)/i';

    /** @return list<Route> */
    private function routes(): array
    {
        return array_values(Router::getRoutes()->getRoutes());
    }

    /** @return list<string> rotanın cap: ara katmanındaki yetkiler */
    private function caps(Route $route): array
    {
        $caps = [];
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'cap:')) {
                array_push($caps, ...preg_split('/[|,]/', substr($middleware, 4)));
            }
        }

        return array_values(array_filter(array_map('trim', $caps)));
    }

    /** Denetleyici yöntemi işlem türünü kendisi veriyor mu (Activity::type(...)); o zaman rota adı kullanılmaz. */
    private function setsOwnType(Route $route): bool
    {
        $action = $route->getAction('uses');
        if (! is_string($action) || ! str_contains($action, '@')) {
            return false;
        }
        $method = new \ReflectionMethod(...explode('@', $action, 2));
        $lines = array_slice(file((string) $method->getFileName()), $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1);

        return str_contains(implode('', $lines), 'Activity::type(');
    }

    /** @return array<string,string> denetlenen PHP dosyaları (app/ ve kurulu paketler extensions/): kod kökünden yol → içerik */
    private function frameworkFiles(): array
    {
        $out = [];
        foreach ($this->phpFiles(app_path()) as $file => $code) {
            $out["app/{$file}"] = $code;
        }
        if (is_dir(base_path('extensions'))) {
            foreach ($this->phpFiles(base_path('extensions')) as $file => $code) {
                $out["extensions/{$file}"] = $code;
            }
        }

        return $out;
    }

    /** @return iterable<string,string> göreli yol → içerik */
    private function phpFiles(string $dir): iterable
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->getExtension() === 'php') {
                yield str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1)) => (string) file_get_contents($file->getPathname());
            }
        }
    }

    public function test_every_route_requires_a_capability_or_is_listed_as_public(): void
    {
        $public = [];
        foreach ($this->routes() as $route) {
            if ($this->caps($route)) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $public[] = $method.' '.$route->uri();
            }
        }
        sort($public);
        // Paketler herkese açık uçlarını tanımlarında gerekçesiyle verir (kodmob-tool.json `public`).
        $allowed = array_keys(self::PUBLIC_ROUTES);
        foreach (Extensions::loaded() as $tool) {
            array_push($allowed, ...array_keys($tool->publicRoutes));
        }
        sort($allowed);
        $this->assertSame([], array_values(array_diff($public, $allowed)), 'Yetkisiz uç: cap: ekleyin ya da PUBLIC_ROUTES\'a gerekçesiyle yazın.');
        $this->assertSame([], array_values(array_diff($allowed, $public)), 'PUBLIC_ROUTES\'ta artık var olmayan ya da yetkiye bağlanmış uç: listeden silin.');
    }

    public function test_capabilities_used_by_routes_exist(): void
    {
        $known = Capability::keys();
        $unknown = [];
        foreach ($this->routes() as $route) {
            foreach ($this->caps($route) as $cap) {
                if (! in_array($cap, $known, true)) {
                    $unknown[] = $route->uri().' → '.$cap;
                }
            }
        }
        $this->assertSame([], $unknown, 'Capability\'de tanımsız yetki.');
    }

    public function test_named_write_routes_are_in_the_activity_catalog(): void
    {
        $missing = [];
        foreach ($this->routes() as $route) {
            $name = (string) LogActivity::eventOf($route);
            $logged = in_array('activity', $route->gatherMiddleware(), true) && ($route->defaults['activity'] ?? null) !== false;
            if ($name !== '' && $logged && array_diff($route->methods(), ['GET', 'HEAD', 'OPTIONS']) && ! EventCatalog::has($name) && ! $this->setsOwnType($route)) {
                $missing[] = $name.' ('.$route->uri().')';
            }
        }
        $this->assertSame([], $missing, 'İşlem geçmişinde başlığı olmayan rota adı: ActivityCatalog ya da modülün events()\'ine ekleyin.');
    }

    public function test_route_names_are_unique_for_the_route_cache(): void
    {
        // Laravel `route:cache` aynı adı iki rotada kabul etmez (canlıda önbellek kurulamaz, BootCache). Aynı işi yapan
        // ikinci uç adsız kalır, olay türü `->defaults('event', …)` ile. Burada çünkü kurulu paketler de yüklü: projenin
        // kendi paketindeki çakışma da yükseltmede testte durur.
        $seen = [];
        foreach ($this->routes() as $route) {
            $name = (string) $route->getName();
            if ($name !== '' && ! str_ends_with($name, '.')) {
                $seen[$name][] = implode('|', $route->methods()).' '.$route->uri();
            }
        }
        $this->assertSame([], array_filter($seen, static fn ($uris) => count($uris) > 1), 'Aynı rota adı iki uçta: ikincisi ->defaults(\'event\', …) ile.');
    }

    public function test_settings_are_well_formed(): void
    {
        $bad = [];
        foreach (SettingsRegistry::all() as $key => $definition) {
            if (! preg_match('/^[a-z0-9_]+(\.[a-z0-9_]+)+$/', (string) $key) || trim($definition->label) === '' || trim($definition->group) === '') {
                $bad[] = (string) $key;
            }
        }
        $this->assertSame([], $bad, 'Ayar anahtarı grup.ad biçiminde olmalı; etiket ve grup boş olmamalı.');
    }

    public function test_core_does_not_gain_new_module_dependencies(): void
    {
        $found = [];
        foreach ($this->phpFiles(app_path('Core')) as $file => $code) {
            foreach (token_get_all($code) as $token) {
                if (is_array($token) && in_array($token[0], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true) && str_starts_with(ltrim($token[1], '\\'), 'App\Modules\\')) {
                    $found[$file][] = substr(ltrim($token[1], '\\'), strlen('App\Modules\\'));
                }
            }
        }
        $new = [];
        foreach ($found as $file => $classes) {
            foreach (array_unique($classes) as $class) {
                if (! in_array($class, self::CORE_TO_MODULES[$file] ?? [], true)) {
                    $new[] = "app/Core/{$file} → App\\Modules\\{$class}";
                }
            }
        }
        $this->assertSame([], $new, 'Çekirdekten modüle yeni bağımlılık: kanca ya da kayıt kullanın; kaçınılmazsa CORE_TO_MODULES\'a gerekçeyle ekleyin.');
        foreach (self::CORE_TO_MODULES as $file => $classes) {
            $this->assertSame([], array_values(array_diff($classes, $found[$file] ?? [])), "CORE_TO_MODULES güncel değil ({$file}): kalkan bağımlılığı listeden silin.");
        }
    }

    /**
     * Her `app/Modules/<Klasör>` bir modüldür (5.0): paketle aynı tanım dosyası (`kodmob-tool.json`; geçersizse
     * ToolManifest::framework hata verir), anahtarı klasörün küçük harfli adı, sınıfı Core\Module. Modül olmayan kod
     * çekirdekte (app/Core) durur.
     */
    public function test_every_module_folder_is_a_module_with_a_definition(): void
    {
        // İçi boş klasör (eski sürümden kalan) modül sayılmaz: Modules::moduleDirs.
        $folders = array_map(static fn (string $dir) => strtolower(basename($dir)), Modules::moduleDirs(app_path('Modules')));
        $modules = Modules::framework();
        sort($folders);
        $keys = array_keys($modules);
        sort($keys);
        $this->assertSame($folders, $keys, 'Her klasörün tanımı olmalı.');
        foreach ($modules as $key => $module) {
            $this->assertTrue(is_subclass_of($module->class, Module::class), "{$key}: {$module->class} bir App\\Core\\Module olmalı.");
            $this->assertTrue($module->framework(), $key);
        }
        $this->assertNotEmpty(Modules::core());
        $this->assertSame(['blog', 'jarvis', 'sites', 'sms'], array_keys(Modules::bundled()));
    }

    /** Eski sürümden içi boş kalan klasör (git izlemez) modül sayılmaz, açılışı durdurmaz; dosyası olan sayılır. */
    public function test_empty_leftover_module_folder_is_skipped(): void
    {
        $base = storage_path('framework/testing/modules-'.bin2hex(random_bytes(4)));
        foreach (['Bos', 'BosAlti/Alt', 'Dolu/php'] as $dir) {
            mkdir($base.'/'.$dir, 0755, true);
        }
        file_put_contents($base.'/Dolu/php/X.php', '<?php');
        try {
            $this->assertSame([$base.'/Dolu'], Modules::moduleDirs($base));
        } finally {
            unlink($base.'/Dolu/php/X.php');
            foreach (['Dolu/php', 'Dolu', 'BosAlti/Alt', 'BosAlti', 'Bos', ''] as $dir) {
                rmdir(rtrim($base.'/'.$dir, '/'));
            }
        }
    }

    /**
     * Taban sınıf boş; her kanca bir arayüz (App\Core\Hooks). Yöntemi yazılıp arayüzü unutulan kanca sessizce
     * çağrılmazdı: çatının ve projenin modüllerinde olmaz (paketi yükleyici reddeder).
     */
    public function test_modules_declare_hooks_with_interfaces(): void
    {
        $methods = array_filter((new \ReflectionClass(Module::class))->getMethods(), static fn (\ReflectionMethod $m) => ! $m->isStatic());
        $this->assertSame([], array_map(static fn (\ReflectionMethod $m) => $m->getName(), $methods), 'Module boş kalır: kanca App\Core\Hooks arayüzüdür.');
        $this->assertCount(count(glob(app_path('Core/Hooks/*.php')) ?: []), Module::HOOKS, 'Her arayüz Module::HOOKS\'ta.');
        foreach (Module::HOOKS as $method => $interface) {
            $this->assertTrue(interface_exists($interface) && method_exists($interface, $method), "{$interface}::{$method}()");
        }
        $classes = [...array_map(static fn ($m) => $m->class, array_values(Modules::framework())), ...array_values((array) config('project.modules', []))];
        foreach ($classes as $class) {
            $this->assertSame([], Module::missingHooks($class), "{$class}: kanca yöntemi var, arayüzü yok.");
        }
    }

    /**
     * Tek modül sözleşmesi (docs/modul-sozlesmesi-raporu.md): çekirdek (app/Core ve çekirdek modülleri) isteğe bağlı
     * modülün ne sınıfını ne anahtarını (`Modules::enabled('x')`) bilir; modül kendini kancalarla katar. Bugünkü
     * bağlar OPTIONAL_KNOWN'da; modüller pakete (`extensions/`) taşındıkça liste küçülür, yenisi eklenmez.
     */
    public function test_core_does_not_know_optional_modules(): void
    {
        $optional = [];
        foreach (Modules::bundled() as $module) {
            $optional[explode('\\', $module->class)[2]] = true;
        }
        $keys = array_keys(Modules::bundled());
        $found = [];
        $scan = function (string $root, string $prefix) use ($optional, $keys, &$found): void {
            foreach ($this->phpFiles($root) as $file => $code) {
                $dir = explode('/', $file)[0];
                if ($prefix === 'app/Modules' && isset($optional[$dir])) {
                    continue;
                }
                foreach (token_get_all($code) as $token) {
                    if (is_array($token) && in_array($token[0], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)
                        && preg_match('/^App\\\\Modules\\\\(\w+)\\\\/', ltrim($token[1], '\\'), $m) && isset($optional[$m[1]])) {
                        $found["{$prefix}/{$file}"][] = $m[1];
                    }
                }
                preg_match_all("/Modules::enabled\\('([a-z-]+)'\\)/", $code, $m);
                foreach (array_intersect($m[1], $keys) as $key) {
                    $found["{$prefix}/{$file}"][] = $key;
                }
            }
        };
        $scan(app_path('Core'), 'app/Core');
        $scan(app_path('Modules'), 'app/Modules');
        $found = array_map(static fn (array $names) => array_values(array_unique($names)), $found);

        $new = [];
        foreach ($found as $file => $names) {
            foreach (array_diff($names, self::OPTIONAL_KNOWN[$file] ?? []) as $name) {
                $new[] = "{$file} → {$name}";
            }
        }
        $this->assertSame([], $new, 'Çekirdek isteğe bağlı modülü biliyor: modülün kancasını (boot, kayıt) kullanın.');
        foreach (self::OPTIONAL_KNOWN as $file => $names) {
            $this->assertSame([], array_values(array_diff($names, $found[$file] ?? [])), "OPTIONAL_KNOWN güncel değil ({$file}): kalkan bağı listeden silin.");
        }
    }

    /** Çatı (app/Core, app/Modules) projenin koduna (App\Project) bağlanmaz: proje yalnızca kayıtlarla katılır. */
    public function test_framework_does_not_depend_on_project_code(): void
    {
        $found = [];
        foreach ($this->frameworkFiles() as $file => $code) {
            if (! str_starts_with($file, 'app/Core/') && ! str_starts_with($file, 'app/Modules/') && ! str_starts_with($file, 'extensions/')) {
                continue;
            }
            foreach (token_get_all($code) as $token) {
                if (is_array($token) && in_array($token[0], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true) && str_starts_with(ltrim($token[1], '\\'), 'App\Project\\')) {
                    $found[] = "{$file} → ".ltrim($token[1], '\\');
                }
            }
        }
        $this->assertSame([], array_values(array_unique($found)), 'Çatı projenin sınıfını kullanıyor: türün kancasını (ContentType) ya da config/project.php kaydını kullanın.');
    }

    public function test_static_caches_are_reset_when_the_site_changes(): void
    {
        $sites = (string) file_get_contents(app_path('Core/Sites/Sites.php'));
        preg_match('/function forgetMemory\(\): void\s*\{(.*?)\n    \}/s', $sites, $m);
        $reset = $m[1] ?? '';
        $this->assertNotSame('', $reset, 'Sites::forgetMemory bulunamadı.');
        $missing = [];
        $files = [];
        foreach ($this->phpFiles(app_path()) as $file => $code) {
            $files["app/{$file}"] = $code;
        }
        // Paketler: sıfırlama paketin boot()'unda (Sites::onForget; çekirdek paketin sınıfını bilmez).
        $modules = [];
        foreach (glob(base_path('extensions/*'), GLOB_ONLYDIR) ?: [] as $dir) {
            foreach ($this->phpFiles($dir) as $file => $code) {
                $files['extensions/'.basename($dir)."/{$file}"] = $code;
                $modules[basename($dir)] = ($modules[basename($dir)] ?? '').$code;
            }
        }
        foreach ($files as $file => $code) {
            if (preg_match('/private static \??array \$\w+/', $code) && preg_match('/^(?:final |abstract )?class (\w+)/m', $code, $class) && $class[1] !== 'Sites') {
                $module = str_starts_with($file, 'extensions/') ? explode('/', $file)[1] : null;
                $own = $module !== null && preg_match('/Sites::onForget\([^;]*'.$class[1].'::/s', $modules[$module]);
                if (! isset(self::STATIC_NOT_SITE_DATA[$class[1]]) && ! str_contains($reset, $class[1].'::') && ! $own) {
                    $missing[] = "{$class[1]} ({$file})";
                }
            }
        }
        $this->assertSame([], $missing, 'İstek içi statik önbellek site değişiminde sıfırlanmıyor: Sites::forgetMemory()\'ye ekleyin (ya da site verisi değilse STATIC_NOT_SITE_DATA\'ya gerekçeyle).');
    }

    public function test_database_specific_sql_stays_in_core_database(): void
    {
        $found = [];
        foreach ($this->frameworkFiles() as $file => $code) {
            if (! str_starts_with($file, 'app/Core/Database/') && preg_match_all(self::DRIVER_SQL, $code, $m)) {
                $found[] = "{$file}: ".implode(', ', array_unique($m[0]));
            }
        }
        $this->assertSame([], $found, 'Veritabanına özgü SQL yalnızca app/Core/Database\'de (ör. Sql::like()); üç veritabanında da çalışmalı.');
    }
}
