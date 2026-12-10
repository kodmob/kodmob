<?php

namespace App\Modules\Auth\Http;

use App\Core\Activity\Activity;
use App\Core\Content\Languages;
use App\Core\Content\MediaPayload;
use App\Core\Exceptions\ValidationException;
use App\Core\Health\Health;
use App\Core\Hooks\ProvidesPanelNotices;
use App\Core\Http\Controller;
use App\Core\Modules;
use App\Core\Security\Capability;
use App\Core\Security\Roles;
use App\Core\Sites\SiteRegistry;
use App\Core\Sites\Sites;
use App\Core\Support\Clock;
use App\Core\Support\SiteManifest;
use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\PasswordPolicy;
use App\Modules\Auth\Services\Sessions;
use App\Modules\Auth\Services\TwoFactor;
use App\Modules\Auth\Services\UserPreferences;
use App\Modules\I18n\ContentTranslator;
use App\Modules\Security\RequireTwoFactor;
use App\Modules\Seo\Seo;
use App\Modules\Site\ProjectIcon;
use App\Modules\System\PanelLanguage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Oturumdaki kullanıcı. `GET /me` yönetimin açılış verisidir (yalnızca yönetime girebilene); ötekiler kişinin kendi
 * hesabı, herkese açık (6.0, Hesabım app'te; K18, K55). Hesap bilgileri, e-posta ve fotoğraf Account\Http\MeController.
 *
 *   GET    /me                          kullanıcı, rol, yetkiler, rolün yan menüsü (yönetim)
 *   PUT    /me/password                 { current_password, password, password_confirmation }
 *   GET    /me/sessions                 açık oturumlarım (bu cihaz işaretli)
 *   DELETE /me/sessions/{id}            bir oturumumu kapat
 *   POST   /me/sessions/end-others      bu cihaz dışındakileri kapat
 *   POST   /me/two-factor/…             iki adımlı doğrulama (kurulum, onay, kapatma, yedek kodlar)
 */
final class ProfileController extends Controller
{
    public function me(Request $request): array
    {
        $user = $request->user();
        $role = Roles::get((string) $user->role);

        return [
            'id' => $user->id,
            'username' => $user->username,
            'display_name' => $user->display_name,
            'email' => $user->email,
            'phone' => (string) $user->phone,
            // Kişinin fotoğrafı (Hesabım; yoksa baş harfler).
            'avatar' => $user->avatar_id ? (MediaPayload::image((int) $user->avatar_id, 'thumbnail')['src'] ?? null) : null,
            'is_admin' => $user->isAdmin(),
            'role' => ['slug' => (string) $user->role, 'label' => $role ? Roles::shown($role)['label'] : (string) $user->role],
            'capabilities' => $user->capabilities(),
            // Açık isteğe bağlı modüller (Core\Modules); panel yetkiye bakar, bu tanılama ve uyarılar için.
            'modules' => Modules::keys(),
            'menu' => $role['menu'] ?? null,
            'password_changed_at' => Clock::local($user->getRawOriginal('password_changed_at')),
            'password_min' => PasswordPolicy::minLength(),
            // Düzenleyicideki SEO kutusu ve SEO sayfası için.
            'seo' => Seo::state(),
            // Jarvis ile çeviri kullanılabilir mi (Claude anahtarı var mı); panel düğmeleri buna göre.
            'translator' => ContentTranslator::available(),
            // Dil kaydı (panelde içerik dilleri ve adları; app'in /auth/me'sinde de).
            'languages' => Languages::forPanel(),
            // Çok dilli panel: kişinin dili (yoksa Türkçe) ve kurulu diller (kullanıcı menüsündeki seçim).
            'panel_language' => PanelLanguage::preferred(UserPreferences::get($user, 'panel_language')),
            'panel_languages' => PanelLanguage::choices(),
            'version' => (string) config('kodmob.version'),
            // Proje seçici (menünün üstü): bu proje; ana projede, projeleri yöneten kişiye diğerleri.
            'project' => ['key' => Sites::key(), 'name' => SiteManifest::siteName(), 'main' => Sites::isMain(), 'icon' => ($v = ProjectIcon::version()) !== null ? '/api/v1/icon/32.png?v='.$v : null],
            'projects' => self::projects($request, $user),
            // İki adımlı doğrulama (Hesabım app'te): açık mı, kalan yedek kod; zorunluysa yönetim app'e gönderir.
            'two_factor' => ['enabled' => TwoFactor::enabled($user), 'recovery_left' => TwoFactor::enabled($user) ? TwoFactor::remainingRecoveryCodes($user) : 0, 'required' => RequireTwoFactor::pending($user)],
            // Bekleyen tablo güncellemesi: panelin her sayfasında üst uyarı (yalnızca Sistem Sağlığı'nı görebilene).
            'pending_updates' => in_array('km_view_health', $user->capabilities(), true) ? count(Health::pendingMigrations()) : 0,
            // Modüllerin üst uyarıları (ProvidesPanelNotices; ör. lisans kilidi paketi): her sayfada şerit.
            'notices' => self::notices(),
        ];
    }

    /**
     * Açık modüllerin panel uyarıları (ProvidesPanelNotices). Bir modülün hatası paneli açılmaz bırakmasın: o modülün
     * uyarısı düşer.
     *
     * @return list<array<string,mixed>>
     */
    private static function notices(): array
    {
        $out = [];
        foreach (Modules::with(ProvidesPanelNotices::class) as $module) {
            try {
                // Tek tek eklenir: paketin anahtarlı dizisi de listeye girer (açma adlı bağımsız değişken sayardı).
                foreach ($module->panelNotices() as $notice) {
                    $out[] = $notice;
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $out;
    }

    /**
     * Proje seçicinin listesi: yalnızca ana projede ve projeleri (alt siteler) yönetebilene. Panel adresi
     * SiteRegistry::panelUrl. Geçiş tek oturumla (Handoff; hedefte aynı e-postalı yönetici varsa).
     *
     * @return list<array{key:string,name:string,panel:string}>
     */
    private static function projects(Request $request, User $user): array
    {
        if (! Sites::isMain() || ! in_array(Capability::MANAGE_SITES, $user->capabilities(), true)) {
            return [];
        }
        $out = [];
        foreach (SiteRegistry::list(false) as $site) {
            $panel = SiteRegistry::panelUrl($site, $request->getScheme(), (int) $request->getPort());
            if ($panel !== '') {
                $out[] = ['key' => (string) $site['key'], 'name' => (string) $site['name'], 'panel' => $panel];
            }
        }

        return $out;
    }

    // ------------------------------------------------------------ iki adımlı doğrulama

    /** 1. adım (şifre onayıyla): yeni anahtar; uygulamaya QR ya da elle eklenir. Henüz açık değil. */
    public function twoFactorSetup(Request $request): array
    {
        $user = $this->confirmPassword($request);
        $secret = TwoFactor::newSecret();
        $user->two_factor_secret = $secret;
        $user->two_factor_confirmed_at = null;
        $user->two_factor_last_step = null;
        $user->save();
        Activity::skip();

        return ['secret' => $secret, 'otpauth_url' => TwoFactor::otpauthUrl($user, $secret)];
    }

    /** 2. adım: uygulamadaki kod doğruysa açılır; yedek kodlar bir kez gösterilir. */
    public function twoFactorConfirm(Request $request): array
    {
        /** @var User $user */
        $user = $request->user();
        if ((string) $user->two_factor_secret === '' || TwoFactor::enabled($user)) {
            throw ValidationException::field('code', 'Önce kurulumu başlatın.');
        }
        if (! TwoFactor::verifyCode($user, (string) ($this->input($request)['code'] ?? ''))) {
            throw ValidationException::field('code', 'Kod hatalı ya da süresi geçmiş; uygulamadaki güncel kodu girin.');
        }
        $user->two_factor_confirmed_at = Clock::now();
        $user->save();
        $codes = TwoFactor::newRecoveryCodes($user);
        Activity::type('profile.two_factor_enabled');
        Activity::subject('user', (int) $user->id, (string) $user->display_name);

        return ['enabled' => true, 'recovery_codes' => $codes];
    }

    /** Şifre onayıyla kapatılır. */
    public function twoFactorDisable(Request $request): array
    {
        $user = $this->confirmPassword($request);
        TwoFactor::disable($user);
        Activity::type('profile.two_factor_disabled');
        Activity::subject('user', (int) $user->id, (string) $user->display_name);

        return ['enabled' => false];
    }

    /** Yeni yedek kodlar (eskiler geçersiz), şifre onayıyla. */
    public function twoFactorRecovery(Request $request): array
    {
        $user = $this->confirmPassword($request);
        if (! TwoFactor::enabled($user)) {
            throw ValidationException::field('password', 'İki adımlı doğrulama kapalı.');
        }
        Activity::type('profile.two_factor_recovery');
        Activity::subject('user', (int) $user->id, (string) $user->display_name);

        return ['recovery_codes' => TwoFactor::newRecoveryCodes($user)];
    }

    private function confirmPassword(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();
        if (! Hash::check((string) ($this->input($request)['password'] ?? ''), $user->password)) {
            throw ValidationException::field('password', 'Şifreniz hatalı.');
        }

        return $user;
    }

    /** Şifre değişir; bu cihaz dışındaki oturumlar kapanır. */
    public function password(Request $request): array
    {
        /** @var User $user */
        $user = $request->user();
        $input = $this->input($request);
        if (! Hash::check((string) ($input['current_password'] ?? ''), $user->password)) {
            throw ValidationException::field('current_password', 'Şu anki şifreniz hatalı.');
        }
        $password = (string) ($input['password'] ?? '');
        PasswordPolicy::assert($password, (string) $user->username);
        if ($password !== (string) ($input['password_confirmation'] ?? '')) {
            throw ValidationException::field('password_confirmation', 'Şifreler aynı değil.');
        }
        if (Hash::check($password, $user->password)) {
            throw ValidationException::field('password', 'Yeni şifre eskisiyle aynı olamaz.');
        }
        $user->password = $password;
        $user->password_changed_at = Clock::now();
        $user->save();
        $ended = Sessions::endAll((int) $user->id, $this->sid($request));
        Activity::type('profile.password_changed');
        Activity::subject('user', (int) $user->id, (string) $user->display_name);
        Activity::with(['sessions' => $ended]);

        return ['changed' => true, 'ended_sessions' => $ended];
    }

    public function sessions(Request $request): array
    {
        return ['items' => Sessions::list((int) $request->user()->id, $this->sid($request))];
    }

    public function endSession(Request $request, int $id): array
    {
        $ended = Sessions::end($id, (int) $request->user()->id);
        Activity::type('sessions.ended');
        Activity::subject('session', $id, $ended['device']);
        Activity::with(['device' => $ended['device'], 'ip' => $ended['ip']]);

        return ['ended' => 1];
    }

    public function endOthers(Request $request): array
    {
        $count = Sessions::endAll((int) $request->user()->id, $this->sid($request));
        Activity::type('sessions.ended_others');
        Activity::subject('user', (int) $request->user()->id, (string) $request->user()->display_name);
        Activity::with(['count' => $count]);

        return ['ended' => $count];
    }

    /** Bu istek hangi oturumdan (cihazdan) geliyor. */
    private function sid(Request $request): string
    {
        return (string) ($request->attributes->get('jwt')['sid'] ?? '');
    }
}
