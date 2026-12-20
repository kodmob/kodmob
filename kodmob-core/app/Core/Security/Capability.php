<?php

namespace App\Core\Security;

use App\Core\Content\Types;
use App\Core\Http\MessageCatalog;
use App\Core\Module;
use App\Core\Modules;
use App\Core\Sites\Sites;

/**
 * Bütün `km_*` yetkileri tek yerde. Uçlar (`cap:` ara katmanı), panel menüsü
 * ve ekrandaki düğmeler bu adları kullanır; metin olarak dağınık yetki adı yazılmaz.
 *
 * Yeni yetki: sabiti ve etiketini buraya, hazır rollerdeki yerini
 * `Roles::DEFAULTS` içine ekleyin. Değiştirilmemiş hazır roller yeni yetkiyi
 * hemen alır; panelden değiştirilmiş rol almaz (Yönetici her yetkiye sahiptir).
 */
final class Capability
{
    // Genel
    public const ACCESS_PANEL = 'km_access_panel';

    public const VIEW_OVERVIEW = 'km_view_overview';

    // İçerik (projenin türlerinin yetkileri kayıttan: ContentType::capability(), km_manage_<ad>)
    public const MANAGE_POSTS = 'km_manage_posts';

    /** Yayınlama ve yayından kaldırma; yoksa kayıt taslak kalır. */
    public const PUBLISH_CONTENT = 'km_publish_content';

    public const DELETE_CONTENT = 'km_delete_content';

    /** Herkesin içeriği (6.0, K6, K45): yoksa kişi yalnızca kendi kayıtlarını görür ve değiştirir (Core\Content\ContentScope). */
    public const ALL_CONTENT = 'km_all_content';

    public const MANAGE_MEDIA = 'km_manage_media';

    /**
     * Kendi kaydını girme (6.0, K69): üye girişli türde (`ContentType::memberEntry()`) kişi kendi kayıtlarını ekler,
     * düzenler ve siler; kısa form, sınır ve onay (Modules\Content\MemberEntry). Hazır rol Üye'de.
     */
    public const SUBMIT_CONTENT = 'km_submit_content';

    // Site
    public const MANAGE_SETTINGS = 'km_manage_settings';

    public const MANAGE_SEO = 'km_manage_seo';

    public const MANAGE_LANGUAGES = 'km_manage_languages';

    /** Sayfa düzenleyici: sayfa bölümlerini (bloklar) ekleme, düzenleme, yayınlama; Keşfet'te blok kitaplığı. */
    public const EDIT_LAYOUT = 'km_edit_layout';

    public const MANAGE_LEGAL = 'km_manage_legal';

    /** Duyurular (6.0, K39): app'te herkese açılır pencereyle çıkan duyuruları yazma. */
    public const MANAGE_ANNOUNCEMENTS = 'km_manage_announcements';

    /** Adresler (1.7): sitenin mahalle ve cadde / sokak eklemesi, CSV ile içe / dışa aktarma. */
    public const MANAGE_ADDRESSES = 'km_manage_addresses';

    // Jarvis
    public const USE_JARVIS = 'km_use_jarvis';

    public const MANAGE_AI = 'km_manage_ai';

    // Yönetim
    /** İşlem Geçmişi › Tüm İşlemler'de herkesin bütün işlemleri (yoksa kendi bölümü). */
    public const VIEW_ALL_HISTORY = 'km_view_all_history';

    public const VIEW_USERS = 'km_view_users';

    public const MANAGE_USERS = 'km_manage_users';

    /** Kullanıcılara SMS ve e-posta gönderme (Kullanıcılar sayfası). */
    public const MESSAGE_USERS = 'km_message_users';

    public const MANAGE_ROLES = 'km_manage_roles';

    public const MANAGE_SECURITY = 'km_manage_security';

    public const MANAGE_BACKUPS = 'km_manage_backups';

    /** Tablolarda "Silinenler": silinen kayıtları görme ve geri yükleme. */
    public const RESTORE_RECORDS = 'km_restore_records';

    /** Alt siteler (çok site; Core\Sites): yalnızca ana sitede vardır. */
    public const MANAGE_SITES = 'km_manage_sites';

    /** SMS (isteğe bağlı modül `sms`): NetGSM ayarları, onaylı başlıklar, deneme. */
    public const MANAGE_SMS = 'km_manage_sms';

    /** Sistem Sağlığı: sunucu, güvenlik, veritabanı, depolama, arka plan özeti ve hata kodları. */
    public const VIEW_HEALTH = 'km_view_health';

    /** Çekirdek (sistem): Sistem Ayarları, Araç Pazarı, e-posta sunucusu, arka plan işleri, panel dili, geliştirici belgesi. */
    public const MANAGE_SYSTEM = 'km_manage_system';

    /**
     * Çekirdek yetkileri: yalnızca Sistem Yöneticisi'nde (Roles::DEVELOPER). Müşteriye verilen Yönetici bunlar dışında her
     * şeyi yapar; çatının ayarları ve bakım işleri ondan gizlidir (docs/gelistirici-rolu-raporu.md).
     */
    public const CORE = [self::MANAGE_SYSTEM, self::MANAGE_AI, self::MANAGE_BACKUPS, self::MANAGE_SMS, self::VIEW_HEALTH, self::MANAGE_SITES, self::MANAGE_ROLES, self::MANAGE_SECURITY];

    /** @var array<string,array{label:string,group:string}> modüllerin yetkileri (ProvidesCapabilities; açılışta) */
    private static array $defined = [];

    /** @var array<string,list<string>> hazır rol → modüllerin o role verdiği yetkiler (`roles`) */
    private static array $roleGrants = [];

    /** @var array<string,array{module:?string,main:bool}> yetki → tanımlayan modül sınıfı ve "yalnızca ana sitede" */
    private static array $owners = [];

    /**
     * Modüllerin yetkileri (AppServiceProvider her açılışta açık modüllerinkini, sınıfıyla verir). İsteğe bağlı `roles`:
     * yetkinin hazır rollerdeki yeri (ör. `['editor', 'sales']`; Roles::defaults birleştirir, rolün özelleştirilmişi
     * değişmez); `main`: yalnızca ana sitede (alt sitede yetki yok; ör. Çok proje). Modül sonradan kapanırsa (Araç
     * Pazarı) yetkisi de düşer (all()).
     *
     * @param  class-string<Module>|null  $module
     */
    public static function define(array $caps, ?string $module = null): void
    {
        foreach ($caps as $key => $cap) {
            if (! preg_match('/^km_[a-z0-9_]{2,60}$/', (string) $key)) {
                throw new \InvalidArgumentException("Yetki anahtarı km_ ile başlamalı: {$key}");
            }
            self::$defined[$key] = ['label' => (string) $cap['label'], 'group' => (string) ($cap['group'] ?? 'Proje')];
            self::$owners[$key] = ['module' => $module, 'main' => (bool) ($cap['main'] ?? false)];
            foreach ((array) ($cap['roles'] ?? []) as $role) {
                self::$roleGrants[(string) $role][] = (string) $key;
            }
        }
    }

    /** @return list<string> modüllerin bu hazır role verdiği yetkiler */
    public static function grantedTo(string $role): array
    {
        return array_values(array_unique(self::$roleGrants[$role] ?? []));
    }

    public static function reset(): void
    {
        self::$defined = [];
        self::$owners = [];
        self::$roleGrants = [];
    }

    /**
     * Verilen yetkiler okunur adlarıyla, gruplu (Hesabım › Yetkilerim): kayıttaki sırayla, isteğin dilinde.
     *
     * @param  list<string>  $caps
     * @return list<array{label:string,items:list<string>}>
     */
    public static function grouped(array $caps): array
    {
        $out = [];
        foreach (self::all() as $key => $cap) {
            if (in_array($key, $caps, true)) {
                $out[MessageCatalog::text($cap['group'])][] = MessageCatalog::text($cap['label']);
            }
        }

        return array_map(static fn ($label, $items) => ['label' => (string) $label, 'items' => $items], array_keys($out), array_values($out));
    }

    /** @return array<string,array{label:string,group:string}> */
    public static function all(): array
    {
        $caps = self::core();
        // İçerik türlerinin düzenleme yetkileri kayıttan (Types): kodmob:module ile eklenen tür kendiliğinden
        // görünür, listeden çıkarılan türün yetkisi düşer; etiketi türden (EditableContent::capabilityLabel).
        $content = [];
        foreach (Types::editable() as $type) {
            $content[$type->capability()] = ['label' => $type->capabilityLabel(), 'group' => 'İçerik'];
        }
        // Modüllerin yetkileri: modülü açıkken (Araç Pazarı'nda kapatılan modülünki düşer; panelde, rol düzenleyicide
        // ve rotalarda görünmez), `main` olan yalnızca ana sitede.
        $open = array_flip(Modules::classes());
        $main = Sites::isMain();
        $modules = array_filter(self::$defined, static function (string $key) use ($open, $main) {
            $owner = self::$owners[$key] ?? ['module' => null, 'main' => false];

            return ($owner['module'] === null || isset($open[$owner['module']])) && (! $owner['main'] || $main);
        }, ARRAY_FILTER_USE_KEY);

        return array_slice($caps, 0, 2, true) + $content + array_slice($caps, 2, null, true) + $modules;
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    public static function exists(string $cap): bool
    {
        return isset(self::all()[$cap]);
    }

    /** Değiştirilemeyen yetkiler: panele giriş (her rolde) ve rol düzenleme (yalnız Yönetici). */
    /** Rol düzenleyicisinde değişmeyenler. Yönetime giriş 6.0'dan beri açılıp kapanır (4e, K88: yalnızca app'te çalışan rol). */
    public const LOCKED = [self::MANAGE_ROLES];

    /**
     * Sözleşme (Core\Contracts): çatının sabit yetkileri (çekirdeğin). İçerik türlerinin ve modül sınıflarının
     * yetkileri ayrıca toplanır.
     *
     * @return array<string,array{label:string,group:string,module:?string}>
     */
    public static function catalog(): array
    {
        return array_map(static fn (array $cap) => $cap + ['module' => null], self::core());
    }

    /** @return array<string,array{label:string,group:string}> çatının sabit yetkileri (etiket ve grup) */
    private static function core(): array
    {
        return [
            self::ACCESS_PANEL => ['label' => 'Yönetime giriş (kapalıysa kişi yalnızca app\'te çalışır)', 'group' => 'Genel'],
            self::VIEW_OVERVIEW => ['label' => 'Genel bakışı görme', 'group' => 'Genel'],

            self::PUBLISH_CONTENT => ['label' => 'Yayınlama ve yayından kaldırma (yoksa kayıt taslak kalır)', 'group' => 'İçerik'],
            self::DELETE_CONTENT => ['label' => 'İçerik silme', 'group' => 'İçerik'],
            self::ALL_CONTENT => ['label' => 'Herkesin içeriği (yoksa yalnızca kendi eklediği kayıtlar)', 'group' => 'İçerik'],
            self::MANAGE_MEDIA => ['label' => 'Görsel yükleme ve alt metin düzenleme', 'group' => 'İçerik'],
            self::SUBMIT_CONTENT => ['label' => 'Kendi kayıtlarını girme (üyenin girebildiği türler; onay ve sınırla)', 'group' => 'İçerik'],

            self::MANAGE_SETTINGS => ['label' => 'Site ayarlarını değiştirme', 'group' => 'Site'],
            self::MANAGE_SEO => ['label' => 'SEO: başlık ve açıklamalar, yönlendirmeler, 404, site haritası ve robots', 'group' => 'Site'],
            self::MANAGE_LANGUAGES => ['label' => 'Çoklu dil: sitenin dilleri, adres önekleri ve dil ayarları', 'group' => 'Site'],
            self::EDIT_LAYOUT => ['label' => 'Sayfa düzenleyici: sayfa bölümlerini (bloklar) düzenleme ve yayınlama', 'group' => 'Site'],
            self::MANAGE_LEGAL => ['label' => 'Yasal belgeler: aydınlatma metinlerini ve sözleşmeleri özelleştirme', 'group' => 'Site'],
            self::MANAGE_ANNOUNCEMENTS => ['label' => 'Duyurular: app\'te herkese çıkan duyuruları yazma, düzenleme ve silme', 'group' => 'Site'],
            self::MANAGE_ADDRESSES => ['label' => 'Adresler: mahalle ve cadde / sokak ekleme, silme, CSV ile içe ve dışa aktarma', 'group' => 'Site'],

            self::MANAGE_AI => ['label' => 'Yapay zekâ sağlayıcıları ve API anahtarları (Claude, OpenAI, Gemini)', 'group' => 'Site'],

            self::VIEW_ALL_HISTORY => ['label' => 'Herkesin bütün işlemlerini görme (İşlem Geçmişi)', 'group' => 'Yönetim'],
            self::VIEW_USERS => ['label' => 'Kullanıcıları görme', 'group' => 'Yönetim'],
            self::MANAGE_USERS => ['label' => 'Kullanıcı ekleme, düzenleme, pasife alma, oturum kapatma', 'group' => 'Yönetim'],
            self::MESSAGE_USERS => ['label' => 'Kullanıcılara SMS ve e-posta gönderme', 'group' => 'Yönetim'],
            self::MANAGE_ROLES => ['label' => 'Rolleri ve izinleri düzenleme', 'group' => 'Yönetim'],
            self::MANAGE_SECURITY => ['label' => 'Güvenlik: oturumlar, IP engelleri, güvenlik kayıtları ve ayarları', 'group' => 'Yönetim'],
            self::MANAGE_BACKUPS => ['label' => 'Yedek alma ve yedekten geri yükleme', 'group' => 'Yönetim'],
            self::VIEW_HEALTH => ['label' => 'Sistem sağlığını görme, hata kodlarını okuma, teknik servise bildirme', 'group' => 'Yönetim'],
            self::RESTORE_RECORDS => ['label' => 'Silinen kayıtları görme ve geri yükleme', 'group' => 'Yönetim'],
            self::MANAGE_SYSTEM => ['label' => 'Çekirdek (sistem): Sistem Ayarları, Araç Pazarı, e-posta sunucusu, arka plan işleri, geliştirici belgesi', 'group' => 'Yönetim'],
        ];
    }
}
