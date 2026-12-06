<?php

namespace App\Core;

use App\Core\AiNative\CapabilityHandler;
use App\Core\AiNative\OracleProbe;
use App\Core\Content\ContentType;
use App\Core\Database\BackupPart;
use App\Core\Search\SearchProvider;
use App\Core\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;

/**
 * Bir alanın (talepler, Jarvis, site…) uygulamaya katkısı. Rotalar
 * routes/api.php'de açıkça yazılır; modül yalnızca şunları verir:
 *
 * - `settings()`: panel > Ayarlar'da görünen tanımlar.
 * - `events()`: olay türlerinin okunur adları (EventCatalog).
 * - `boot()`: dinleyiciler ve kayıtlar (ör. Jarvis becerileri).
 * - `schedule()`: zamanlanmış görevler (cron yoksa panel istekleri tetikler).
 * - `health()`: Sistem Sağlığı'na kart (Core\Health\Health::section).
 * - `capabilities()`: modülün yetkileri (rol düzenleyici, `cap:` ara katmanı, panel sayfasının `can`'ı).
 * - `contentTypes()`: modülün içerik türleri (ör. Mağaza'nın ürünleri); modül kapalıyken yoktur.
 * - `legal()`: yasal belgelerin şablonuna veri (kargo ücreti, saklama süresi…); belgeler kodmob-frontend/src/legal'da.
 * - `backup()`: yedeğe giren tabloları (siparişler, talepler…); kişisel veri ayrıca seçilir.
 * - `steps()`: panelde Genel bakış'taki "Sıradaki adımlar"a adım (Core\Setup\Onboarding).
 * - `csp()`: İçerik Güvenliği Politikasına dış kaynak (harita altlığı, video; Core\Security\Csp).
 * - `aiCapabilities()`: AI-Native 5 katmanlı yetenekler (Core\AiNative\CapabilityRegistry; Remote, Jarvis ve MCP'de otomatik görünür).
 * - `oracles()`: AI-Native doğrulama orakılları (Core\AiNative\OracleRegistry; sağlık, sözleşme, iş kuralı).
 * - `portalRoles()` / `portalGroups()` / `portalPages()`: 3. Arayüz (Üye & Uygulama Portalı; Core\Portal\PortalRegistry).
 * - `panelNotices()`: panelin her sayfasında üst uyarı (ör. lisans kilidi paketi: deneme bitiyor).
 *
 * Modül listesi: App\Core\Modules (çekirdek + açık isteğe bağlılar + config/project.php 'modules').
 */
abstract class Module
{
    /**
     * Modülün yetkileri: anahtar `km_` ile başlar. Yönetici hepsine sahiptir; diğer rollere Roller ve
     * İzinler'den verilir. Modül kapalıysa (isteğe bağlı) yetkileri de yoktur.
     *
     * @return array<string,array{label:string,group?:string}> ör. ['km_view_reports' => ['label' => 'Raporları görme', 'group' => 'Site']]
     */
    public function capabilities(): array
    {
        return [];
    }

    /**
     * Modülün içerik türleri (App\Core\Content\ContentType sınıfları). Projenin türleri gibi panelde liste,
     * form, çeviri, yedek, arama ve yetki alır; profilin `contentTypes` listesine bağlı değildir, modülle
     * açılıp kapanır.
     *
     * @return list<class-string<ContentType>>
     */
    public function contentTypes(): array
    {
        return [];
    }

    /** @return list<SettingDefinition> */
    public function settings(): array
    {
        return [];
    }

    /** @return array<string,array{0:string,1?:string,2?:callable}> tür => [başlık, ton, metin] */
    public function events(): array
    {
        return [];
    }

    /** @return list<SearchProvider> panel aramasına katkı (üst çubuk; Core\Search) */
    public function search(): array
    {
        return [];
    }

    /** @return list<array<string,mixed>> Sistem Sağlığı kartları: Core\Health\Health::section(...) */
    public function health(): array
    {
        return [];
    }

    /**
     * Yasal belgelerin (kodmob-frontend/src/legal; Modules\Site\Legal) şablonuna veri: metinde geçen ayar değerleri, ör. Mağaza'nın
     * kargo ücreti, Talepler'in saklama süresi. Anahtarlar şablonda yol olur (`{{commerce.shippingFee}}`); modüllerin
     * verileri birleştirilir.
     *
     * @return array<string,mixed>
     */
    public function legal(string $locale): array
    {
        return [];
    }

    /**
     * Yedeğe giren tabloları (Modules\Content\Backup; içerik türleri ve ayarlar kendiliğinden girer). Kişisel veri
     * taşıyan parça (`personal: true`) indirilen yedeğe yalnızca istenince girer, geri yüklemede ayrıca seçilir.
     *
     * @return list<BackupPart>
     */
    public function backup(): array
    {
        return [];
    }

    /**
     * Genel bakış'taki "Sıradaki adımlar"a katkı (Core\Setup\Onboarding): siteyi yayına hazırlarken yapılacak iş.
     * `done` gerçek veriden hesaplanır (ayar dolu, sayfa yayında…); `route` / `params` / `tab` panelde açılacak ekran
     * (kodmob-frontend/src/panel/routes.js), `anchor` o ekranda gösterilecek ayar (`#ayar=`; sekmesi açılır, alan vurgulanır); `can`
     * adımı görecek yetki; `order` sıra (küçük önce).
     *
     * @return list<array{key:string,label:string,hint?:string,done:bool,route:string,params?:array<string,mixed>,tab?:?string,anchor?:?string,can?:?string,order?:int}>
     */
    public function steps(): array
    {
        return [];
    }

    /**
     * Genel bakış kartları (Core\Dashboard\Widgets): kişi sıralar, boyutlandırır, gizler. `type`: `stats` (sayılar:
     * `data()` → `['items' => [['label', 'value', 'sub'?, 'route'?, 'params'?]]]`), `list` (satırlar: `['items' =>
     * [['title', 'meta'?, 'badge'?, 'route'?, 'params'?]], 'empty' => 'metin', 'note' => 'metin']`) ya da `custom` (panelde
     * anahtarına özel şablon). `size`: sm | md | lg (varsayılan); `can`: kartı görecek yetki ('a|b'); `link`: başlıktaki
     * "Tümü" (`['route' => …, 'label' => …]`); `order`: katalog sırası. `data(array $ctx)`: `$ctx['user']` kişinin
     * kimliği, `$ctx['can']` yetki → bool. Panel kodu gerekmez (custom hariç).
     *
     * @return list<array{key:string,label:string,icon?:string,type:string,size?:string,can?:?string,order?:int,link?:array,description?:string,data?:callable}>
     */
    public function widgets(): array
    {
        return [];
    }

    /**
     * Bildirimsel istek şemaları (Core\Http\Schema): "YÖNTEM /yol" → şemayı veren statik yöntem (`[Sınıf::class, 'ad']`).
     * OpenAPI istek gövdesini buradan alır (Core\Contracts\RequestSchemas; çatınınkilerle birleşir).
     *
     * @return array<string,callable>
     */
    public function schemas(): array
    {
        return [];
    }

    /**
     * Genel bakış ucuna (GET /admin/overview; Jarvis'in site özeti de okur) modülün bölümü: anahtar → veri. `$can`:
     * kişinin yetkisi (`$can('km_view_x')`); kişisel veri yalnızca yetkisi olana.
     *
     * @param  \Closure(string):bool  $can
     * @return array<string,mixed>
     */
    public function overview(\Closure $can): array
    {
        return [];
    }

    /**
     * Jarvis'in site özetine (site_overview aracı) modülün bölümü: anahtar → veri. Yapay zekâ sağlayıcısına gider:
     * kişisel veri (ad, e-posta, telefon, mesaj) konmaz. Zamanlanmış işte kullanıcı yoktur, `$can` hep false döner.
     *
     * @param  \Closure(string):bool  $can
     * @return array<string,mixed>
     */
    public function aiOverview(\Closure $can): array
    {
        return [];
    }

    /**
     * Panel menüsündeki rozet (GET /me/badges): sayfa anahtarı → `['can' => yetki, 'count' => fn (): int, 'pulse' =>
     * canlı şerit türü]` (tür değişince panel rozeti tazeler; Core\Live).
     *
     * @return array<string,array{can:string,count:\Closure():int,pulse?:string}>
     */
    public function badges(): array
    {
        return [];
    }

    /**
     * İçerik Güvenliği Politikasına (Core\Security\Csp) dış kaynak: yönerge → kaynaklar. Yalnızca `img-src`,
     * `connect-src`, `font-src`, `media-src`, `frame-src`, `worker-src`; kaynak `https://alan.adı` (ya da
     * `https://*.alan.adı`, uygun yönergede `blob:` / `data:`). Ayara bağlı kaynak burada okunabilir (ayar
     * kaydedilince politika yeniden yazılır).
     *
     * @return array<string,list<string>> ör. ['img-src' => ['https://tile.openstreetmap.org']]
     */
    public function csp(): array
    {
        return [];
    }

    /**
     * Modülün AI-Native yetenekleri (Core\AiNative\CapabilityHandler): açılışta CapabilityRegistry'ye
     * eklenir; Kodmob Remote manifesti, Jarvis sohbet araçları ve MCP sunucusu buradan beslenir.
     * Modül Araç Pazarı'ndan kapatıldığında yetenekleri de otomatik kalkar.
     *
     * @return list<CapabilityHandler>
     */
    public function aiCapabilities(): array
    {
        return [];
    }

    /**
     * Modülün makine-doğrulanabilir orakılları (Core\AiNative\OracleProbe): pre/post doğrulama ve
     * otomatik geri alma (auto-rollback) döngüsüne katılır.
     *
     * @return list<OracleProbe>
     */
    public function oracles(): array
    {
        return [];
    }

    /**
     * 3. Arayüz (Üye & Uygulama Portalı) için modülün üye rolleri (`Core\Portal\PortalRegistry`).
     *
     * @return array<string,array{label:string,permissions?:list<string>,landing?:?string,order?:int}>
     */
    public function portalRoles(): array
    {
        return [];
    }

    /**
     * 3. Arayüz menü grupları (`Core\Portal\PortalRegistry`).
     *
     * @return list<array{key:string,label:array<string,string>|string,icon?:?string,order?:int}>
     */
    public function portalGroups(): array
    {
        return [];
    }

    /**
     * 3. Arayüz sayfaları (`Core\Portal\PortalRegistry`): modül veya proje custom sayfalarını buradan kaydeder.
     *
     * @return list<array<string,mixed>>
     */
    public function portalPages(): array
    {
        return [];
    }

    /**
     * Panelin her sayfasında üst uyarı (oturumun `/me`'si `notices`; ör. lisans kilidi paketi: deneme bitiyor, salt
     * okunur). `tone`: neutral | warning | danger; `link`: panel sayfası (`route`, `label`, isteğe bağlı `can`).
     * Her istekte hesaplanır: ucuz tutun.
     *
     * @return list<array{key:string,tone:string,icon?:string,title:string,text:string,link?:array{route:string,label:string,can?:string}}>
     */
    public function panelNotices(): array
    {
        return [];
    }

    public function boot(): void {}

    public function schedule(Schedule $schedule): void {}
}
