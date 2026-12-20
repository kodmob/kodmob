<?php

use App\Core\Activity\LogActivity;
use App\Core\Content\Types;
use App\Core\Extensions\Extensions;
use App\Core\Security\Capability;
use App\Core\Setup\SetupController;
use App\Modules\Account\Http\AccountController;
use App\Modules\Account\Http\LoginController;
use App\Modules\Account\Http\MeController;
use App\Modules\Addresses\AddressesController;
use App\Modules\Announcements\AnnouncementsController;
use App\Modules\Auth\Http\AuthController;
use App\Modules\Auth\Http\PasskeysController;
use App\Modules\Auth\Http\PreferencesController;
use App\Modules\Auth\Http\ProfileController;
use App\Modules\Content\Http\AdminContentController;
use App\Modules\Content\Http\BackupController;
use App\Modules\Content\Http\DashboardController;
use App\Modules\Content\Http\PagesController;
use App\Modules\Content\Http\TransferController;
use App\Modules\Files\FilesController;
use App\Modules\History\HistoryController;
use App\Modules\I18n\Http\LanguagesController;
use App\Modules\Jarvis\Http\AssistantController;
use App\Modules\Jarvis\Http\JarvisController;
use App\Modules\Live\Http\ChangesController;
use App\Modules\Media\MediaController;
use App\Modules\Notifications\NotificationController;
use App\Modules\Notifications\PushController;
use App\Modules\Records\RecordsController;
use App\Modules\Remote\RemoteController;
use App\Modules\Security\SecurityController;
use App\Modules\Seo\Http\SeoController;
use App\Modules\Site\Http\AppController;
use App\Modules\Site\Http\LayoutsController;
use App\Modules\Site\Http\LegalController;
use App\Modules\Sites\SitesController;
use App\Modules\Sms\SmsController;
use App\Modules\System\AiController;
use App\Modules\System\BackgroundController;
use App\Modules\System\BadgesController;
use App\Modules\System\ContractsController;
use App\Modules\System\ExtensionAssetsController;
use App\Modules\System\HealthController;
use App\Modules\System\PanelLanguageController;
use App\Modules\System\SearchController;
use App\Modules\System\SystemController;
use App\Modules\System\ToolsController;
use App\Modules\Users\MessageController;
use App\Modules\Users\RolesController;
use App\Modules\Users\UsersController;
use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\Route;

/*
 * Bütün uçlar `/v1` altında; ön yüz `/api/v1/...` adresini kullanır
 * (kodmob-frontend/.env*: VITE_BASE_URL=/api, VITE_API_BASE_PATH=/v1, VITE_AUTH_BASE_PATH=/v1/auth).
 * Uç adları ve yanıt biçimleri WordPress sürümüyle (kodmob/v1, jwt-kodmob/v1) aynıdır.
 *
 * Panel uçları:
 * - `auth.jwt`: oturum (TokenService); pasif kullanıcı ve kapatılan oturum hemen düşer.
 * - `activity`: her başarılı yazma isteği İşlem Geçmişi'ne yazılır (LogActivity). Rota adı
 *   olay türüdür (`media.uploaded`); `->defaults('activity', false)` kaydı kapatır.
 * - `cap:km_x|km_y`: yetki (Core\Security\Capability); biri yeterlidir. Türe göre değişen
 *   yetkiler (içerik türü, Jarvis becerisi, ayar grubu) controller'da ayrıca denetlenir.
 * - `module:<ad>`: isteğe bağlı modül (Core\Modules; config/kodmob.php 'modules'); kapalıysa 404.
 *   Kapalı modülün yetkileri de yoktur, yani cap: ile korunan uçlar ayrıca kapanır.
 */
// İçerik uçları: türlerden birinin yetkisi yeterli (tür ayrıca controller'da denetlenir; Types).
$content = 'cap:'.Types::capabilities();

/*
 * İçerik, şema, görsel ve ek uçları (6.0, K37 / K68). Kaynağın adresinde (`v1/content/…`, `v1/media`…) oturumla: app ve
 * yönetim aynı uçları çağırır, yönetim yetkisi aranmaz; kapsam ContentScope'tan. 1.x boyunca eski `v1/admin/…`
 * adreslerinde de (yönetim yetkisiyle; paketlerin yönetim sayfaları, mobil uygulama, projelerin kodu), 2.0'da kalkar.
 * Rota adları iki yerde aynıdır: işlem geçmişinin olay türü.
 */
$contentRoutes = static function () use ($content): void {
    // İçerik türleri kayıttan (Types; config/kodmob.php content_types + blog). "Kendi kayıtlarını girme" (K69) üye girişli
    // türde şemayı, listeyi, kaydı, eklemeyi, düzenlemeyi ve silmeyi açar; öbür uçlar türün yetkisini ister (denetleyicide).
    $types = Types::pattern();
    $submit = Capability::SUBMIT_CONTENT;
    Route::middleware($content.'|'.$submit)->group(function () use ($types) {
        Route::get('schema/{type}', [AdminContentController::class, 'schema'])->where('type', $types);
        Route::get('content/{type}', [AdminContentController::class, 'index'])->where('type', $types)->middleware('paged');
        // Sırala kipi: türün bütün kayıtları başlıkla (sınırlı: en çok ContentList::ORDER_MAX).
        Route::get('content/{type}/order', [AdminContentController::class, 'orderList'])->where('type', $types)->middleware('bounded');
        Route::get('content/{type}/new', [AdminContentController::class, 'blank'])->where('type', $types);
        Route::post('content/{type}/order', [AdminContentController::class, 'order'])->where('type', $types)->name('content.reordered');
        Route::get('content/{type}/{id}', [AdminContentController::class, 'show'])->where('type', $types)->whereNumber('id');
        Route::post('content/{type}', [AdminContentController::class, 'create'])->where('type', $types);
        Route::put('content/{type}/{id}', [AdminContentController::class, 'update'])->where('type', $types)->whereNumber('id');
        Route::delete('content/{type}/{id}', [AdminContentController::class, 'delete'])->where('type', $types)->whereNumber('id');
        Route::post('content/{type}/{id}/review', [AdminContentController::class, 'review'])->where('type', $types)->whereNumber('id')->name('content.reviewed');
        // İlişki seçicisi: aramayla ilk 50 (sınırlı).
        Route::get('options/{type}', [AdminContentController::class, 'options'])->where('type', $types)->middleware('bounded');
        // Çeviriler (done-coklu-dil-raporu.md Faz 4)
        Route::post('translate/{type}', [AdminContentController::class, 'translate'])->where('type', $types)->defaults('activity', false);
        Route::post('content/posts/{id}/translations', [AdminContentController::class, 'createPostTranslation'])->whereNumber('id')->middleware('module:blog');
        Route::post('content/posts/{id}/link', [AdminContentController::class, 'linkPost'])->whereNumber('id')->middleware('module:blog');
        Route::post('content/posts/{id}/unlink', [AdminContentController::class, 'unlinkPost'])->whereNumber('id')->middleware('module:blog');
    });

    // Dosya ekleri (Core\Storage\Attachments): yetki kaydın kuralından (modül `Attachments::subject` ile kaydeder).
    Route::get('attachments/file/{aid}', [FilesController::class, 'download'])->whereNumber('aid')->middleware('throttle:240,1');
    Route::delete('attachments/file/{aid}', [FilesController::class, 'destroy'])->whereNumber('aid')->name('attachments.deleted');
    // Kaydın ekleri (sınırlı: kayıt başına).
    Route::get('attachments/{type}/{id}', [FilesController::class, 'index'])->where('type', '[a-z][a-z0-9_-]{0,39}')->whereNumber('id')->middleware('bounded');
    Route::post('attachments/{type}/{id}', [FilesController::class, 'store'])->where('type', '[a-z][a-z0-9_-]{0,39}')->whereNumber('id')->middleware('throttle:60,1')->name('attachments.uploaded');

    // Görseller: içerik formları görsel seçer (liste), yükleme ayrı yetki; kendi kayıtlarını giren kendi görsellerini
    // görür, kotayla yükler (K69), alt metnini yazar ve kullanılmayanı siler (app'in Medya'sı, 4c K79). Kullanılan
    // görseli zorla silmek, adresten indirmek ve toplu temizlik görsel yönetimi yetkisiyle.
    Route::get('media', [MediaController::class, 'index'])->middleware(['cap:km_manage_media|'.Types::capabilities().'|'.$submit, 'paged:'.MediaController::PER_PAGE]);
    Route::post('media', [MediaController::class, 'upload'])->middleware('cap:km_manage_media|'.$submit)->name('media.uploaded');
    Route::middleware('cap:km_manage_media|'.$submit)->group(function () {
        Route::put('media/{id}', [MediaController::class, 'update'])->whereNumber('id')->name('media.alts_updated');
        Route::get('media/{id}/usage', [MediaController::class, 'usage'])->whereNumber('id');
        Route::delete('media/{id}', [MediaController::class, 'destroy'])->whereNumber('id')->name('media.deleted');
    });
    Route::middleware('cap:km_manage_media')->group(function () {
        Route::post('media/url', [MediaController::class, 'fromUrl'])->name('media.imported');
        Route::post('media/purge', [MediaController::class, 'purge'])->name('media.purged');
    });
};

Route::prefix('v1')->group(function () use ($content, $contentRoutes) {
    Route::get('/', fn () => ['name' => 'kodmob', 'version' => 'v1']);

    // ---------------------------------------------------------------- kurulum
    // Sınırlayıcı yok: kurulumdan önce önbellek/veritabanı hazır olmayabilir. Uç
    // SETUP_TOKEN ile korunur ve yönetici varsa yalnızca tabloları günceller.
    Route::match(['get', 'post'], 'setup', SetupController::class);

    // ---------------------------------------------------------------- oturum
    Route::prefix('auth')->group(function () {
        // Giriş (Üyelik, 6.0): herkes aynı uçlardan girer; sonra zincir (Account\LoginChain) ve rolüne göre `next`.
        Route::get('methods', [LoginController::class, 'methods'])->middleware('throttle:120,1');
        Route::post('token', [LoginController::class, 'token']);
        Route::post('two-factor', [LoginController::class, 'twoFactor'])->middleware('throttle:10,1');
        // Kayıt ve e-posta doğrulama (Üyelik, K9, K49): oturumlu uçlar yalnızca jeton ister (Üye'nin rol yetkisi yok).
        Route::post('register', [AccountController::class, 'register'])->middleware('throttle:5,1');
        Route::get('verify', [AccountController::class, 'verifyLink'])->middleware('throttle:20,1');
        Route::middleware('auth.jwt')->group(function () {
            Route::get('me', [AccountController::class, 'me']);
            Route::post('verify', [AccountController::class, 'verify'])->middleware('throttle:10,1');
            Route::post('verify/resend', [AccountController::class, 'resend'])->middleware('throttle:5,1');
        });
        Route::post('token/refresh', [AuthController::class, 'refresh'])->middleware('throttle:60,1');
        Route::post('token/revoke', [AuthController::class, 'revoke'])->middleware('auth.jwt');
        // Projeler arası geçiş: ana projenin verdiği tek kullanımlık anahtar (Auth\Services\Handoff).
        Route::post('handoff', [AuthController::class, 'handoff'])->middleware('throttle:10,1');
        // Şifremi unuttum ve geçiş anahtarıyla giriş (docs/done-giris-kurtarma-raporu.md): IP başına sıkı sınır.
        Route::post('forgot', [AuthController::class, 'forgot'])->middleware('throttle:5,1');
        Route::post('reset', [AuthController::class, 'reset'])->middleware('throttle:10,1');
        Route::post('passkey/options', [LoginController::class, 'passkeyOptions'])->middleware('throttle:30,1');
        Route::post('passkey', [LoginController::class, 'passkey'])->middleware('throttle:20,1');
        // Dış hesapla girişin sonu (Google, Apple… paketlerin dönüşü giriş sayfasına anahtarla gelir; K61).
        Route::post('external', [LoginController::class, 'external'])->middleware('throttle:20,1');
    });

    // Kodmob Remote Protocol (KRP v1): opt-in Ed25519 tek kullanımlık bilet değişimi (KODMOB_REMOTE_ENABLED=true).
    Route::post('remote/handshake', [RemoteController::class, 'handshake'])->middleware('throttle:20,1');

    // ---------------------------------------------------------------- ziyaretçi
    Route::get('site', [SystemController::class, 'site']);
    Route::get('theme.css', [SystemController::class, 'theme'])->middleware('throttle:120,1');
    // Web uygulaması (PWA): bildirimi ve proje ikonu (Site\ProjectIcon).
    Route::get('manifest.webmanifest', [AppController::class, 'manifest'])->middleware('throttle:120,1');
    Route::get('icon/{size}.png', [AppController::class, 'icon'])->where('size', '32|180|192|512|512-maskable')->middleware('throttle:240,1');
    Route::get('page-data', [PagesController::class, 'pageData'])->middleware('throttle:120,1');
    // Modüllerin panel sayfaları ve dosyaları: panel, blokların stili / betiği / önizlemesi, site sayfalarınınki (ExtensionAssetsController).
    Route::get('extensions', [ExtensionAssetsController::class, 'index'])->middleware('throttle:120,1');
    Route::get('extensions/{key}/{path}', [ExtensionAssetsController::class, 'file'])->where('key', '[a-z][a-z0-9-]*')->where('path', '(panel|public|app|guides|blocks|site)/.+')->middleware('throttle:600,1');
    Route::get('search-index', [PagesController::class, 'searchIndex'])->middleware('throttle:60,1');
    // Sitedeki arama ve öneri: sonuç sayısı sınırlı.
    Route::get('site-search', [PagesController::class, 'search'])->middleware(['throttle:60,1', 'bounded']);
    Route::get('suggest', [PagesController::class, 'suggest'])->middleware(['throttle:30,1', 'bounded']);

    // Adresler (1.7, Modules\Addresses): il › ilçe › mahalle › cadde / sokak seçicisi; yalnızca okuma, tarayıcı önbelleğe alır.
    // Sınırlı kümeler: 81 il, ilde en çok 39 ilçe, ilçede en çok ~300 mahalle; mahalle ve sokak `q` ile süzülür, en çok 500.
    Route::prefix('addresses')->middleware(['throttle:240,1', 'bounded'])->group(function () {
        Route::get('provinces', [AddressesController::class, 'provinces']);
        Route::get('provinces/{id}/districts', [AddressesController::class, 'districts'])->whereNumber('id');
        Route::get('districts/{id}/neighborhoods', [AddressesController::class, 'neighborhoods'])->whereNumber('id');
        Route::get('districts/{id}/streets', [AddressesController::class, 'streets'])->whereNumber('id');
    });

    // ---------------------------------------------------------------- hesabım (herkes; 6.0, K18, K55)
    // Kişinin kendi hesabı (app'te Hesabım): jeton yeterli, Üye de kullanır. İşlem Geçmişi yalnızca yönetime girebilenin
    // işlemlerini yazar (LogActivity). Yönetimin açılış verisi (`GET /me`) ve yönetime özgü tercihler panel grubunda.
    Route::middleware(['auth.jwt', 'two_factor', 'activity'])->group(function () use ($contentRoutes) {
        // Genel Sil (6.0 aşama 4d, K83: app'teki tablolar da siler): yetki türe göre denetleyicide (içerik:
        // km_delete_content + türün yetkisi; modülün kayıt türü: kendi yetkisi).
        Route::get('records/plan', [RecordsController::class, 'plan']);
        Route::post('records/hide', [RecordsController::class, 'hide'])->name('records.hidden');
        // Adreslerin yönetimi (1.7): yönetimin Adresler sayfası ve app'teki iş sayfaları (yönetime giriş aranmaz).
        Route::prefix('admin/addresses')->middleware('cap:km_manage_addresses')->group(function () {
            Route::get('districts/{id}', [AddressesController::class, 'district'])->whereNumber('id')->middleware('bounded');
            Route::get('districts/{id}/streets', [AddressesController::class, 'districtStreets'])->whereNumber('id')->middleware('bounded');
            Route::post('neighborhoods', [AddressesController::class, 'storeNeighborhood'])->middleware('throttle:60,1')->name('addresses.created');
            Route::post('streets', [AddressesController::class, 'storeStreet'])->middleware('throttle:60,1')->name('addresses.street_created');
            Route::delete('neighborhoods/{id}', [AddressesController::class, 'destroyNeighborhood'])->whereNumber('id')->name('addresses.deleted');
            Route::delete('streets/{id}', [AddressesController::class, 'destroyStreet'])->whereNumber('id')->name('addresses.street_deleted');
            Route::post('import', [AddressesController::class, 'import'])->middleware('throttle:30,1')->name('addresses.imported');
            Route::get('export', [AddressesController::class, 'export'])->middleware('throttle:30,1');
        });
        // Genel bakış kartları ve kişinin düzeni (4e, K87–K88): app'in Genel bakış'ı da okur; yönetime giriş aranmaz,
        // Genel bakış yetkisi yeter (her kart kendi yetkisini ister). Adres yönetimin (`admin/dashboard`) adıyla kalır.
        // Jarvis sohbeti (module:jarvis) ve domain arama (module:domains) ayrı modüller; adresleri /jarvis altında. İki
        // yüzeyde (4f3, K21, K92): yönetime giriş aranmaz; app'te araçlar daralır (SkillRegistry::allowed).
        Route::prefix('jarvis')->middleware('module:jarvis')->group(function () {
            Route::middleware('cap:km_use_jarvis')->group(function () {
                Route::get('/', [JarvisController::class, 'overview']);
                Route::post('skills/{name}', [JarvisController::class, 'skill'])->where('name', '[a-z_]+');
            });
        });
        Route::prefix('jarvis')->middleware('module:jarvis')->group(function () {
            Route::middleware('cap:km_use_jarvis')->group(function () {
                Route::get('conversations', [AssistantController::class, 'index']);
                Route::post('conversations', [AssistantController::class, 'create'])->name('jarvis.conversation_created');
                Route::get('conversations/{id}', [AssistantController::class, 'show'])->whereNumber('id');
                Route::patch('conversations/{id}', [AssistantController::class, 'rename'])->whereNumber('id')->name('jarvis.conversation_renamed');
                Route::delete('conversations/{id}', [AssistantController::class, 'delete'])->whereNumber('id')->name('jarvis.conversation_deleted');
                Route::post('conversations/{id}/messages', [AssistantController::class, 'send'])->whereNumber('id')->name('jarvis.message_sent');
                Route::post('conversations/{id}/continue', [AssistantController::class, 'continue'])->whereNumber('id')->defaults('activity', false);
                // Operatör: Jarvis'in yazma önerisi (araç kullanıcının adına çalışır; kendi yetkisi de denetlenir).
                Route::post('actions/{id}/approve', [AssistantController::class, 'approve'])->whereNumber('id')->middleware('throttle:30,1')->name('jarvis.action_approved');
                Route::post('actions/{id}/reject', [AssistantController::class, 'reject'])->whereNumber('id')->middleware('throttle:30,1')->name('jarvis.action_rejected');
            });
        });
        // Duyurular (6.0, K39): app'te kişinin yayındaki duyuruları ve okundu kaydı (yalnızca kendisininki).
        // Kişinin duyuruları ve bildirimleri: kronolojik akış.
        Route::get('announcements', [AnnouncementsController::class, 'index'])->middleware('cursor');
        Route::post('announcements/read', [AnnouncementsController::class, 'read'])->middleware('throttle:60,1')->defaults('activity', false);
        // İşlem Geçmişi (4f1, K89): app'in İşlemlerim'i de okur; kişi kendisininkini, yetkisinin bölümlerini görür.
        Route::get('history', [HistoryController::class, 'index'])->middleware('paged:50');
        Route::get('history/stats', [HistoryController::class, 'stats']);
        Route::get('history/options', [HistoryController::class, 'options']);
        Route::get('history/{id}', [HistoryController::class, 'show'])->whereNumber('id');
        Route::middleware('cap:km_view_overview')->group(function () {
            Route::get('admin/dashboard', [DashboardController::class, 'show']);
            Route::put('me/dashboard', [DashboardController::class, 'save'])->middleware('throttle:60,1')->defaults('activity', false);
            Route::delete('me/dashboard', [DashboardController::class, 'reset'])->defaults('activity', false);
        });
        // Kişinin bildirimleri (iki zil, K56: yönetim `surface=manage`, app `surface=app`) ve anlık bildirim cihazları.
        Route::get('notifications', [NotificationController::class, 'index'])->middleware('cursor:30');
        Route::post('notifications/read', [NotificationController::class, 'read'])->defaults('activity', false);
        Route::post('notifications/unread', [NotificationController::class, 'unread'])->defaults('activity', false);
        Route::post('notifications/delete', [NotificationController::class, 'delete'])->defaults('activity', false);
        Route::get('push', [PushController::class, 'show']);
        Route::post('push/subscribe', [PushController::class, 'subscribe'])->middleware('throttle:20,1')->defaults('activity', false);
        Route::post('push/unsubscribe', [PushController::class, 'unsubscribe'])->defaults('activity', false);
        Route::post('push/test', [PushController::class, 'test'])->middleware('throttle:6,1')->defaults('activity', false);
        Route::put('me', [MeController::class, 'update'])->middleware('throttle:30,1');
        Route::post('me/email/confirm', [MeController::class, 'confirmEmail'])->middleware('throttle:10,1');
        Route::post('me/email/resend', [MeController::class, 'resendEmail'])->middleware('throttle:5,1')->defaults('activity', false);
        Route::delete('me/email', [MeController::class, 'cancelEmail'])->defaults('activity', false);
        Route::post('me/avatar', [MeController::class, 'avatar'])->middleware('throttle:10,1')->defaults('activity', false);
        Route::delete('me/avatar', [MeController::class, 'removeAvatar'])->defaults('activity', false);
        Route::put('me/phone', [MeController::class, 'phone'])->middleware('throttle:10,1');
        Route::post('me/phone/confirm', [MeController::class, 'confirmPhone'])->middleware('throttle:10,1');
        Route::post('me/phone/resend', [MeController::class, 'resendPhone'])->middleware('throttle:5,1')->defaults('activity', false);
        Route::delete('me/phone/pending', [MeController::class, 'cancelPhone'])->defaults('activity', false);
        // Gizlilik (K59): profil açıklığı ve değerleri; verimi indir. İletişim tercihleri (K60).
        Route::get('me/privacy', [MeController::class, 'privacy']);
        Route::put('me/privacy', [MeController::class, 'savePrivacy'])->middleware('throttle:30,1')->defaults('activity', false);
        Route::get('me/export', [MeController::class, 'export'])->middleware('throttle:5,1');
        Route::get('me/contact', [MeController::class, 'contact']);
        Route::put('me/contact', [MeController::class, 'saveContact'])->middleware('throttle:30,1')->defaults('activity', false);
        // Bağlı hesaplar (K61): bağlama sağlayıcıya yönlendirmeyle, dönüş Giriş yöntemleri'ne.
        Route::get('me/identities', [MeController::class, 'identities']);
        Route::post('me/identities/{method}', [MeController::class, 'linkIdentity'])->where('method', '[a-z][a-z0-9-]{1,29}')->middleware('throttle:10,1')->defaults('activity', false);
        Route::delete('me/identities/{method}', [MeController::class, 'unlinkIdentity'])->where('method', '[a-z][a-z0-9-]{1,29}')->defaults('activity', false);
        // Hesabı silme (KVKK, K58): yalnızca yönetime giremeyen kişi; şifre ve onay sözcüğü.
        Route::delete('me', [MeController::class, 'destroy'])->middleware('throttle:5,1')->defaults('activity', false);
        Route::put('me/password', [ProfileController::class, 'password'])->middleware('throttle:10,1')->name('profile.password_changed');
        Route::get('me/passkeys', [PasskeysController::class, 'index'])->middleware('bounded');
        Route::post('me/passkeys/options', [PasskeysController::class, 'options'])->middleware('throttle:30,1')->defaults('activity', false);
        Route::post('me/passkeys', [PasskeysController::class, 'store'])->middleware('throttle:20,1')->name('profile.passkey_added');
        Route::delete('me/passkeys/{id}', [PasskeysController::class, 'destroy'])->whereNumber('id')->name('profile.passkey_removed');
        Route::get('me/sessions', [ProfileController::class, 'sessions'])->middleware('bounded');
        Route::delete('me/sessions/{id}', [ProfileController::class, 'endSession'])->whereNumber('id')->name('sessions.ended');
        Route::post('me/sessions/end-others', [ProfileController::class, 'endOthers'])->name('sessions.ended_others');
        // İki adımlı doğrulama (şifre onaylı; denemeler sınırlı)
        Route::middleware('throttle:10,1')->group(function () {
            Route::post('me/two-factor/setup', [ProfileController::class, 'twoFactorSetup']);
            Route::post('me/two-factor/confirm', [ProfileController::class, 'twoFactorConfirm']);
            Route::post('me/two-factor/disable', [ProfileController::class, 'twoFactorDisable']);
            Route::post('me/two-factor/recovery', [ProfileController::class, 'twoFactorRecovery']);
        });

        // İçerik, görsel ve ekler kaynağın adresinde (6.0, K37): app'te de, yönetim yetkisi olmadan (K68).
        $contentRoutes();
    });

    // ---------------------------------------------------------------- panel
    Route::middleware(['auth.jwt', 'two_factor', 'activity', 'cap:km_access_panel'])->group(function () use ($content, $contentRoutes) {
        // Yönetimin açılış verisi (kişi, rol, yetkiler, rolün yan menüsü, modüller); bildirimler, kendi işlemleri
        Route::get('me', [ProfileController::class, 'me']);
        // Kişiye özel tercihler (Diğer İşlemler > Hızlı İşlemler); işlem geçmişine yazılmaz.
        Route::get('me/quick-actions', [PreferencesController::class, 'quickActions']);
        Route::put('me/quick-actions', [PreferencesController::class, 'saveQuickActions'])->middleware('throttle:60,1')->defaults('activity', false);
        Route::delete('me/quick-actions', [PreferencesController::class, 'resetQuickActions'])->defaults('activity', false);
        // Form belleği (kişiye özel son değerler ve öneri geçmişi; Auth\Services\FormMemory)
        Route::get('me/form-memory/{form}', [PreferencesController::class, 'formMemory'])->where('form', '[a-z0-9][a-z0-9._-]{0,59}');
        Route::put('me/form-memory/{form}', [PreferencesController::class, 'rememberForm'])->where('form', '[a-z0-9][a-z0-9._-]{0,59}')->middleware('throttle:120,1')->defaults('activity', false);
        Route::delete('me/form-memory/{form}', [PreferencesController::class, 'forgetForm'])->where('form', '[a-z0-9][a-z0-9._-]{0,59}')->defaults('activity', false);
        // Panel menüsünün rozetleri (modüllerin badges()'i; yeni talep, süren iş…).
        Route::get('me/badges', [BadgesController::class, 'index'])->middleware('throttle:120,1');
        // Çok dilli panel: kişinin dili ve çalışma anı sözlüğü (Modules\System\PanelLanguage).
        Route::put('me/panel-language', [PanelLanguageController::class, 'choose'])->defaults('activity', false);
        Route::get('panel-lang/{code}', [PanelLanguageController::class, 'dictionary'])->where('code', '[a-z]{2}(-[a-z]{2})?');

        Route::get('live', [SystemController::class, 'live']);
        // Değişiklik akışı (tabloların canlı güncelleme şeridi; Modules\Live\Changes): eşitleme, `since` ile ileri gider;
        // yanıt en çok Changes::LIMIT olay (fazlası `truncated`), bu yüzden sınırlı.
        Route::get('changes/cursor', [ChangesController::class, 'cursor']);
        Route::get('changes', [ChangesController::class, 'index'])->middleware('bounded');

        // Panel araması (üst çubuk): kayıtlar; sayfalar ve ayarlar panelde aranır.
        Route::get('search', [SearchController::class, 'index'])->middleware('throttle:120,1');

        // Ayarlar (grup yetkisi: SettingsAccess)
        Route::middleware('cap:km_manage_settings|km_manage_security|km_manage_ai|km_manage_seo|km_manage_languages')->group(function () {
            Route::get('settings', [SystemController::class, 'settings'])->middleware('bounded');
            Route::put('settings', [SystemController::class, 'save'])->name('settings.updated');
            Route::post('settings/defaults', [SystemController::class, 'defaults'])->name('settings.defaults');
        });

        // Yapay zekâ sağlayıcıları (Ayarlar > Yapay zekâ; App\Core\Ai): Jarvis kapalı olsa da (çeviri kullanır)
        Route::middleware('cap:km_manage_ai')->prefix('system')->group(function () {
            Route::get('ai', [AiController::class, 'show']);
            Route::put('ai', [AiController::class, 'save'])->name('ai.updated');
            Route::post('ai/test', [AiController::class, 'test'])->middleware('throttle:10,1')->defaults('activity', false);
            Route::post('ai/models', [AiController::class, 'models'])->middleware('throttle:20,1')->defaults('activity', false);
        });

        // E-posta ve arka plan işleri (Ayarlar > E-posta, Ayarlar > Arka plan): çekirdek, yalnızca Sistem Yöneticisi
        Route::middleware('cap:km_manage_system')->prefix('system')->group(function () {
            // API'nin makine okunur belgesi (OpenAPI; App\Core\Contracts): yalnızca yetkiliye.
            Route::get('openapi', [ContractsController::class, 'openapi']);
            // Panel dili: frontend-lang.json dışa / içe aktarma.
            Route::get('panel-languages', [PanelLanguageController::class, 'index']);
            Route::get('panel-languages/export', [PanelLanguageController::class, 'export']);
            Route::post('panel-languages/import', [PanelLanguageController::class, 'import'])->middleware('throttle:20,1')->name('panel_language.imported');
            Route::delete('panel-languages/{code}', [PanelLanguageController::class, 'destroy'])->where('code', '[a-z]{2}(-[a-z]{2})?')->name('panel_language.deleted');
            Route::get('mail', [BackgroundController::class, 'mail']);
            Route::put('mail', [BackgroundController::class, 'saveMail'])->name('mail.updated');
            Route::post('mail/test', [BackgroundController::class, 'testMail'])->middleware('throttle:10,1')->name('mail.tested');
            Route::get('jobs', [BackgroundController::class, 'jobs']);
            Route::post('jobs/{uuid}/retry', [BackgroundController::class, 'retry'])->where('uuid', '[\w-]+')->name('jobs.retried');
            Route::delete('jobs/{uuid}', [BackgroundController::class, 'forget'])->where('uuid', '[\w-]+')->name('jobs.forgotten');
        });

        // SMS (isteğe bağlı modül; Ayarlar > SMS)
        Route::middleware(['module:sms', 'cap:km_manage_sms'])->prefix('system')->group(function () {
            Route::get('sms', [SmsController::class, 'show']);
            Route::put('sms', [SmsController::class, 'save'])->name('sms.updated');
            Route::post('sms/senders', [SmsController::class, 'senders'])->middleware('throttle:10,1')->defaults('activity', false);
            Route::post('sms/test', [SmsController::class, 'test'])->middleware('throttle:10,1')->name('sms.tested');
        });

        // Sistem Sağlığı (App\Core\Health; modüller kart ekler)
        Route::middleware('cap:km_view_health')->prefix('system')->group(function () {
            Route::get('health', [HealthController::class, 'show']);
            // Son hatalar (ErrorJournal: en çok 50).
            Route::get('health/errors', [HealthController::class, 'errors'])->middleware('bounded');
            Route::delete('health/errors', [HealthController::class, 'clearErrors'])->name('health.errors_cleared');
            Route::post('health/report', [HealthController::class, 'report'])->middleware('throttle:5,1')->name('health.reported');
        });

        // Kodmob Remote (KRP v1) & 5 Katmanlı AI-Native Çekirdek uçları (App\Core\AiNative, App\Modules\Remote)
        Route::prefix('remote')->group(function () {
            $capPattern = '[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+';
            $idPattern = '[a-z0-9_]{6,40}';
            Route::get('pulse', [RemoteController::class, 'pulse'])->middleware('cap:km_view_health|km_manage_system');
            Route::middleware('cap:km_manage_system')->group(function () use ($capPattern, $idPattern) {
                Route::get('manifest', [RemoteController::class, 'manifest']);
                Route::post('mcp', [RemoteController::class, 'mcp'])->middleware('throttle:120,1')->defaults('activity', false);
                Route::get('autonomy', [RemoteController::class, 'autonomy']);
                Route::post('autonomy/reset', [RemoteController::class, 'resetAutonomy'])->middleware('throttle:10,1')->name('remote.circuit_breaker_reset');
                Route::get('events', [RemoteController::class, 'events']);
                Route::get('events/{eventId}/graph', [RemoteController::class, 'eventGraph'])->where('eventId', $idPattern);
                Route::get('actions/executions', [RemoteController::class, 'executions']);
                Route::post('actions/{capability}/dry-run', [RemoteController::class, 'dryRun'])->where('capability', $capPattern)->middleware('throttle:60,1')->defaults('activity', false);
                Route::post('actions/{capability}/execute', [RemoteController::class, 'execute'])->where('capability', $capPattern)->middleware('throttle:30,1')->name('remote.action_executed');
                Route::post('actions/executions/{executionId}/rollback', [RemoteController::class, 'rollback'])->where('executionId', $idPattern)->middleware('throttle:20,1')->name('remote.action_rolled_back');
                // Onaylar: en çok 100 (`limit`).
                Route::get('approvals', [RemoteController::class, 'approvals'])->middleware('bounded');
                Route::post('approvals/{approvalId}/approve', [RemoteController::class, 'approve'])->where('approvalId', $idPattern)->middleware('throttle:30,1')->name('remote.approval_decided');
                Route::post('approvals/{approvalId}/reject', [RemoteController::class, 'reject'])->where('approvalId', $idPattern)->middleware('throttle:30,1')->defaults('event', 'remote.approval_decided');
            });
        });

        // Siteler (çok site; yalnızca ana sitede, App\Core\Sites)
        // Araç Pazarı: projede kurulu araçlar, aç / kapat (Core\Modules, Core\ModuleState).
        Route::middleware('cap:km_manage_system')->prefix('system')->group(function () {
            Route::get('tools', [ToolsController::class, 'index'])->middleware('bounded');
            Route::post('tools/catalog/refresh', [ToolsController::class, 'refreshCatalog'])->middleware('throttle:10,1')->defaults('activity', false);
            Route::put('tools/{key}', [ToolsController::class, 'toggle'])->where('key', '[a-z][a-z0-9-]*')->name('tools.toggled');
            Route::put('tools/{key}/install', [ToolsController::class, 'install'])->where('key', '[a-z][a-z0-9-]*')->name('tools.installed');
            // Topluluk paketi: katalogdan derlemesiz kur / güncelle, kaldır (yalnızca ana projede).
            Route::put('tools/{key}/package', [ToolsController::class, 'installPackage'])->where('key', '[a-z][a-z0-9-]*')->middleware('throttle:10,1')->name('tools.package_installed');
            Route::post('tools/upload', [ToolsController::class, 'uploadPackage'])->middleware('throttle:10,1')->name('tools.package_uploaded');
            Route::delete('tools/{key}/package', [ToolsController::class, 'removePackage'])->where('key', '[a-z][a-z0-9-]*')->middleware('throttle:10,1')->name('tools.package_removed');
        });

        Route::middleware(['module:sites', 'cap:km_manage_sites'])->prefix('system')->group(function () {
            $site = '[a-z0-9-]{1,32}';
            Route::get('sites', [SitesController::class, 'index']);
            Route::post('sites/plan', [SitesController::class, 'plan'])->middleware('throttle:6,1')->defaults('activity', false);
            Route::post('sites', [SitesController::class, 'store'])->middleware('throttle:10,1')->name('sites.created');
            Route::put('sites/{key}', [SitesController::class, 'update'])->where('key', $site)->name('sites.updated');
            Route::post('sites/{key}/migrate', [SitesController::class, 'migrate'])->where('key', $site)->middleware('throttle:10,1')->name('sites.migrated');
            Route::post('sites/{key}/handoff', [SitesController::class, 'handoff'])->where('key', $site)->middleware('throttle:20,1')->name('sites.handoff');
            Route::delete('sites/{key}', [SitesController::class, 'destroy'])->where('key', $site)->name('sites.removed');
        });

        // SEO (ayarları /settings?group=SEO; kayıt SEO'su içerik düzenleme yetkisiyle de). Kayıt türü uçta denetlenir
        // (SeoController::scoped): desene türlerin listesi yazılsa her istekte paketlerin sayfaları taranır, rota önbelleği de bayatlar.
        Route::post('seo/analyze', [SeoController::class, 'analyze'])->middleware($content.'|km_manage_seo')->defaults('activity', false);
        Route::get('seo/meta/{type}/{id}', [SeoController::class, 'meta'])->where('type', '[a-z][a-z0-9_-]*')->whereNumber('id')->middleware($content.'|km_manage_seo');
        Route::put('seo/meta/{type}/{id}', [SeoController::class, 'saveMeta'])->where('type', '[a-z][a-z0-9_-]*')->whereNumber('id')->middleware($content.'|km_manage_seo');
        Route::prefix('seo')->middleware('cap:km_manage_seo')->group(function () {
            Route::get('/', [SeoController::class, 'overview']);
            Route::get('content', [SeoController::class, 'content'])->middleware('paged:50');
            // Sitenin sayfaları (derlemeden; sınırlı).
            Route::get('pages', [SeoController::class, 'pages'])->middleware('bounded');
            Route::put('pages', [SeoController::class, 'savePage']);
            Route::get('redirects', [SeoController::class, 'redirects'])->middleware('paged:50');
            Route::post('redirects', [SeoController::class, 'storeRedirect']);
            Route::post('redirects/test', [SeoController::class, 'testRedirect'])->defaults('activity', false);
            Route::get('redirects/export', [SeoController::class, 'exportRedirects']);
            Route::post('redirects/import', [SeoController::class, 'importRedirects']);
            Route::put('redirects/{id}', [SeoController::class, 'updateRedirect'])->whereNumber('id');
            Route::delete('redirects/{id}', [SeoController::class, 'deleteRedirect'])->whereNumber('id');
            Route::get('ai', [SeoController::class, 'ai']);
            Route::get('404', [SeoController::class, 'notFound'])->middleware('paged:50');
            Route::post('404/status', [SeoController::class, 'notFoundStatus']);
            Route::post('404/delete', [SeoController::class, 'notFoundDelete']);
            Route::get('links', [SeoController::class, 'links'])->middleware('paged:50');
            Route::post('links/check', [SeoController::class, 'checkLinks'])->defaults('activity', false);
            Route::post('links/fix', [SeoController::class, 'fixLinks']);
            Route::get('robots', [SeoController::class, 'robots']);
            Route::put('robots', [SeoController::class, 'saveRobots']);
            Route::get('indexnow', [SeoController::class, 'indexNow']);
            Route::post('indexnow/submit', [SeoController::class, 'submitIndexNow']);
        });

        // Çoklu dil: dil kaydı (done-coklu-dil-raporu.md)
        Route::prefix('languages')->middleware('cap:km_manage_languages')->group(function () {
            $code = '[a-z]{2,3}(-[a-z0-9]{2,8})?';
            Route::get('/', [LanguagesController::class, 'index'])->middleware('bounded');
            Route::post('/', [LanguagesController::class, 'store'])->name('languages.created');
            Route::post('order', [LanguagesController::class, 'order'])->name('languages.reordered');
            Route::get('overview', [LanguagesController::class, 'overview']);
            Route::get('health', [LanguagesController::class, 'health'])->middleware('bounded');
            Route::get('urls', [LanguagesController::class, 'urls']);
            Route::get('visitor', [LanguagesController::class, 'visitor']);
            Route::put('visitor', [LanguagesController::class, 'saveVisitor'])->name('languages.visitor_updated');
            Route::put('{code}', [LanguagesController::class, 'update'])->where('code', $code)->name('languages.updated');
            Route::delete('{code}', [LanguagesController::class, 'destroy'])->where('code', $code)->name('languages.deleted');
        });

        // Talepler

        // Genel Sil ve Silinenler
        // Silme (plan ve gizleme) oturum grubunda (app'te de; 4d K83). Geri alma ve Silinenler yönetimde.
        Route::post('records/restore', [RecordsController::class, 'restore'])->middleware('cap:km_restore_records')->name('records.restored');
        Route::get('records/hidden', [RecordsController::class, 'hidden'])->middleware(['cap:km_restore_records', 'paged:50']);

        // Kullanıcılar
        Route::get('users', [UsersController::class, 'index'])->middleware(['cap:km_view_users', 'paged:25']);
        Route::get('users/options', [UsersController::class, 'options'])->middleware('cap:km_view_users');
        Route::get('users/{id}', [UsersController::class, 'show'])->whereNumber('id')->middleware('cap:km_view_users');
        Route::middleware('cap:km_manage_users')->group(function () {
            Route::post('users', [UsersController::class, 'store'])->name('users.created');
            Route::put('users/{id}', [UsersController::class, 'update'])->whereNumber('id')->name('users.updated');
            Route::post('users/{id}/deactivate', [UsersController::class, 'deactivate'])->whereNumber('id')->name('users.deactivated');
            Route::post('users/{id}/activate', [UsersController::class, 'activate'])->whereNumber('id')->name('users.activated');
            Route::post('users/{id}/sessions/end', [UsersController::class, 'endSessions'])->whereNumber('id')->name('users.sessions_ended');
            Route::post('users/{id}/two-factor/reset', [UsersController::class, 'resetTwoFactor'])->whereNumber('id')->name('users.two_factor_reset');
        });
        // Duyurular (6.0, K39): yönetimin Duyurular sayfası.
        Route::middleware('cap:km_manage_announcements')->group(function () {
            Route::get('announcements/manage', [AnnouncementsController::class, 'manage'])->middleware('paged:50');
            Route::post('announcements', [AnnouncementsController::class, 'store'])->middleware('throttle:30,1')->name('announcements.created');
            Route::put('announcements/{id}', [AnnouncementsController::class, 'update'])->whereNumber('id')->name('announcements.updated');
            Route::delete('announcements/{id}', [AnnouncementsController::class, 'destroy'])->whereNumber('id')->name('announcements.deleted');
        });
        Route::middleware(['cap:km_message_users', 'throttle:20,1'])->group(function () {
            Route::post('users/sms', [MessageController::class, 'sms'])->middleware('module:sms')->name('users.sms_sent');
            Route::post('users/mail', [MessageController::class, 'mail'])->name('users.mail_sent');
        });

        // Roller ve izinler (yalnızca Yönetici)
        Route::middleware('cap:km_manage_roles')->group(function () {
            $slug = '[a-z0-9\-]{1,40}';
            Route::get('roles', [RolesController::class, 'index']);
            Route::post('roles', [RolesController::class, 'store'])->name('roles.created');
            Route::put('roles/{slug}', [RolesController::class, 'update'])->where('slug', $slug)->name('roles.renamed');
            Route::put('roles/{slug}/caps', [RolesController::class, 'caps'])->where('slug', $slug)->name('roles.updated');
            Route::put('roles/{slug}/menu', [RolesController::class, 'menu'])->where('slug', $slug)->name('roles.menu_updated');
            Route::delete('roles/{slug}', [RolesController::class, 'destroy'])->where('slug', $slug)->name('roles.deleted');
        });

        // Güvenlik
        Route::prefix('security')->middleware('cap:km_manage_security')->group(function () {
            Route::get('/', [SecurityController::class, 'overview']);
            Route::get('events', [SecurityController::class, 'events'])->middleware('paged:50');
            Route::get('sessions', [SecurityController::class, 'sessions'])->middleware('paged:50');
            Route::delete('sessions/{id}', [SecurityController::class, 'endSession'])->whereNumber('id')->name('security.session_ended');
            Route::post('sessions/end-all', [SecurityController::class, 'endAll'])->name('sessions.ended_all');
            Route::post('key/rotate', [SecurityController::class, 'rotateKey'])->name('security.key_rotated');
            Route::get('blocks', [SecurityController::class, 'blocks'])->middleware('paged:50');
            Route::post('blocks', [SecurityController::class, 'block'])->name('security.ip_blocked');
            Route::delete('blocks/{id}', [SecurityController::class, 'unblock'])->whereNumber('id')->name('security.ip_unblocked');
            // Etkin giriş kilitleri: son saat, en çok 500 (sınırlı).
            Route::get('lockouts', [SecurityController::class, 'lockouts'])->middleware('bounded');
            Route::post('lockouts/unlock', [SecurityController::class, 'unlock'])->name('security.login_unlocked');
        });

        Route::prefix('admin')->group(function () use ($contentRoutes) {
            Route::get('overview', [AdminContentController::class, 'overview'])->middleware('cap:km_view_overview');
            Route::get('settings', [SystemController::class, 'settings'])->middleware(['cap:km_manage_settings|km_manage_security|km_manage_ai', 'bounded']);

            // İçerik, şema, görsel ve ekler: 1.x boyunca eski adreste takma ad (K68; yukarıdaki $contentRoutes). Adlar
            // `legacy.` önekli (rota önbelleği tekil ad ister); olay türü aynı (LogActivity::eventOf). Kullanıldığı Sistem
            // Sağlığı › Eski kullanım'da (Core\Support\Deprecations).
            Route::name(LogActivity::LEGACY)->middleware('deprecated:admin-content')->group($contentRoutes);

            // Sayfa düzenleyici (Site\Blocks): bölgelerdeki bloklar; taslak her değişiklikte kaydedilir (geçmişe yazılmaz).
            // Blok sayfasının bölgesi kaydın kimliğini taşır (`page.main@12`).
            $zone = '[a-zA-Z][a-zA-Z0-9-]*(\.[a-zA-Z0-9-]+)+(@[0-9]+)?';
            Route::middleware('cap:km_edit_layout')->group(function () use ($zone) {
                Route::get('layouts', [LayoutsController::class, 'index']);
                Route::post('layouts/publish', [LayoutsController::class, 'publish'])->name('layouts.published');
                Route::post('layouts/render', [LayoutsController::class, 'render'])->defaults('activity', false);
                Route::post('layouts/preview', [LayoutsController::class, 'preview'])->defaults('activity', false);
                // Jarvis (yapay zekâ sağlayıcısı): yalnızca blok metinleri gider; kaydetmez.
                Route::middleware('throttle:30,1')->group(function () {
                    Route::post('layouts/assist', [LayoutsController::class, 'assist'])->defaults('activity', false);
                    Route::post('layouts/translate', [LayoutsController::class, 'translate'])->defaults('activity', false);
                    Route::post('layouts/suggest', [LayoutsController::class, 'suggest'])->defaults('activity', false);
                });
                Route::put('layouts/{zone}', [LayoutsController::class, 'save'])->where('zone', $zone)->defaults('activity', false);
                Route::delete('layouts/{zone}/draft', [LayoutsController::class, 'discard'])->where('zone', $zone)->name('layouts.discarded');
                Route::get('layouts/{zone}/revisions', [LayoutsController::class, 'revisions'])->where('zone', $zone)->middleware('bounded');
                Route::post('layouts/{zone}/revisions/{id}', [LayoutsController::class, 'restore'])->where('zone', $zone)->whereNumber('id')->name('layouts.restored');
            });
            // Sayfalar › etkin / pasif: profilin derlenmiş sayfası (Site\Pages\PageSwitch); blok sayfası kaydından.
            Route::put('site-pages/{name}', [LayoutsController::class, 'switchPage'])->where('name', '[a-zA-Z][a-zA-Z0-9]*(@[0-9]+)?')->middleware('cap:km_manage_pages')->name('site_pages.toggled');
            // Keşfet › Bloklar (Araç Pazarı): blok kitaplığına ekleme.
            Route::get('blocks', [LayoutsController::class, 'catalog'])->middleware(['cap:km_edit_layout|km_manage_settings', 'bounded']);
            Route::put('blocks/{type}', [LayoutsController::class, 'toggle'])->where('type', '[a-z][a-z0-9-]*')->middleware('cap:km_edit_layout|km_manage_settings')->name('blocks.library');
            // Yasal belgeler (Site\Legal): açık modüllerin belgeleri; dil başına panelden özelleştirme.
            Route::middleware('cap:km_manage_legal')->group(function () {
                $doc = ['name' => '[a-z][a-zA-Z0-9]{1,40}', 'locale' => '[a-z]{2}(-[A-Z]{2})?'];
                Route::get('legal', [LegalController::class, 'index'])->middleware('bounded');
                Route::get('legal/{name}/{locale}', [LegalController::class, 'show'])->where($doc);
                Route::put('legal/{name}/{locale}', [LegalController::class, 'save'])->where($doc)->name('legal.customized');
                Route::delete('legal/{name}/{locale}', [LegalController::class, 'reset'])->where($doc)->name('legal.reset');
            });

            Route::middleware('cap:km_manage_backups')->group(function () {
                Route::get('backup', [BackupController::class, 'export'])->name('backup.exported');
                Route::post('backup', [BackupController::class, 'import'])->name('backup.restored');
                // Otomatik yedek (zip: içerik + görseller; isteğe bağlı S3 uyumlu depo)
                // Yedek dosyaları (otomatik yedek `keep` ile budanır; sınırlı).
                Route::get('backups/auto', [BackupController::class, 'auto'])->middleware('bounded');
                Route::put('backups/auto', [BackupController::class, 'saveAuto'])->name('backup.auto_updated');
                Route::post('backups/auto/run', [BackupController::class, 'runAuto'])->name('backup.auto_run');
                Route::post('backups/auto/test', [BackupController::class, 'testRemote'])->middleware('throttle:10,1')->defaults('activity', false);
                Route::get('backups/auto/{name}', [BackupController::class, 'downloadAuto'])->where('name', '[\w.-]+\.(zip|kmbak)');
                Route::post('backups/auto/{name}/restore', [BackupController::class, 'restoreAuto'])->where('name', '[\w.-]+\.(zip|kmbak)')->defaults('event', 'backup.restored');
                Route::get('backups', [BackupController::class, 'list'])->middleware('bounded');
                Route::get('backups/{name}', [BackupController::class, 'show'])->where('name', '[\w.-]+');
                // Aktarım (docs/aktarim-raporu.md): seçerek dışa aktarma, birleştirerek içe aktarma; plan yazmaz.
                Route::get('transfer/units', [TransferController::class, 'units'])->middleware('bounded');
                Route::get('transfer/export', [TransferController::class, 'export'])->defaults('activity', true)->name('transfer.exported');
                Route::post('transfer/plan', [TransferController::class, 'plan'])->middleware('throttle:30,1')->defaults('activity', false);
                Route::post('transfer/import', [TransferController::class, 'import'])->middleware('throttle:10,1')->name('transfer.imported');
            });
        });

    });

    // ---------------------------------------------------------------- proje
    // Projenin kendi uçları (çatı güncellemesi dokunmaz). Aynı kurallar: panel ucu `auth.jwt` + `cap:`,
    // herkese açık uç ArchitectureTest'in izin listesinde; yazma rotasının adı ActivityCatalog'da.
    if (! AppServiceProvider::e2eReference() && is_file($project = __DIR__.'/project.php')) {
        require $project;
    }

    // ---------------------------------------------------------------- araç paketleri
    // kodmob-core/extensions/<anahtar>/php/routes.php (Core\Extensions\Extensions): araç bu projede kapalıysa 404.
    foreach (Extensions::routes() as $key => $file) {
        Route::middleware('module:'.$key)->group($file);
    }
});
