<?php

namespace App\Modules\Security;

use App\Core\Http\MessageCatalog;
use App\Core\Http\TrustedProxies;
use App\Core\Security\Roles;
use App\Core\Settings\SettingsService;
use App\Core\Support\Clock;
use App\Core\Support\Paths;
use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\LoginThrottle;
use App\Modules\Auth\Services\Sessions;
use Illuminate\Support\Facades\DB;

/**
 * Güvenlik > Denetim: kurulumun bilinen zayıflıklarını tek tek kontrol eder.
 * Her madde `ok`, `warning` ya da `danger` döner ve ne yapılacağını söyler.
 * (kodmob-security eklentisindeki "Denetim" sayfasının karşılığı.)
 */
final class SecurityAudit
{
    /** Güvenlik özetinin sayıları (son 24 saat): Güvenlik > Genel bakış ve Sistem Sağlığı. */
    public static function stats(): array
    {
        $since = now()->subDay()->format('Y-m-d H:i:s');
        $count = static fn (array $types) => (int) DB::table('security_events')->whereIn('type', $types)->where('created_at', '>=', $since)->count();

        return [
            'sessions' => Sessions::count(),
            'users' => User::query()->where('status', User::ACTIVE)->count(),
            'failed_logins' => $count([SecurityLog::LOGIN_FAILED]),
            'blocked_requests' => $count([SecurityLog::WAF_BLOCKED, SecurityLog::IP_DENIED]),
            'ip_blocks' => DB::table('ip_blocks')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', Clock::now()))->count(),
            'lockouts' => count((new LoginThrottle)->lockouts()),
        ];
    }

    /** Güvenlik puanı (0–100): denetimin maddeleri; tamam tam puan, uyarı yarım, kritik sıfır. */
    public static function score(): int
    {
        $checks = self::run();
        if (! $checks) {
            return 100;
        }
        $points = array_sum(array_map(static fn ($c) => ['ok' => 2, 'warning' => 1][$c['status']] ?? 0, $checks));

        return (int) round($points / (count($checks) * 2) * 100);
    }

    /** @return list<array{key:string,label:string,status:string,detail:string,fix:string}> */
    public static function run(): array
    {
        $production = app()->environment('production');
        $https = str_starts_with((string) config('app.url'), 'https://');

        // Metinler isteğin dilinde (6.0, K41): Güvenlik › Denetim ve Sistem Sağlığı'nın Güvenlik kartı.
        return [
            ...self::environmentChecks($production, $https),
            ...self::settingChecks($https),
            ...self::serverChecks(),
            ...self::accountChecks(),
            ...self::upkeepChecks(),
        ];
    }

    /** Ortam: hata ayrıntıları, canlı ortam, HTTPS. @return list<array<string,string>> */
    private static function environmentChecks(bool $production, bool $https): array
    {
        $checks = [];
        $checks[] = self::check('debug', MessageCatalog::text('Hata ayrıntıları kapalı'), config('app.debug') ? ($production ? 'danger' : 'warning') : 'ok',
            config('app.debug') ? MessageCatalog::text('APP_DEBUG açık: hata sayfaları kod ve yapılandırma ayrıntısı gösterir.') : MessageCatalog::text('Hatalar ziyaretçiye ayrıntısız gösterilir.'),
            config('app.debug') ? MessageCatalog::text('.env dosyasında APP_DEBUG=false yapın.') : '');

        $checks[] = self::check('env', MessageCatalog::text('Canlı ortam'), $production ? 'ok' : 'warning',
            'APP_ENV='.app()->environment().'.', $production ? '' : MessageCatalog::text('Canlı sunucuda .env dosyasında APP_ENV=production olmalı.'));

        $checks[] = self::check('https', 'HTTPS', $https ? 'ok' : ($production ? 'danger' : 'warning'),
            'APP_URL '.((string) config('app.url') ?: MessageCatalog::text('boş')).'.', $https ? '' : MessageCatalog::text('SSL sertifikasını açın ve APP_URL\'yi https:// ile yazın.'));

        return $checks;
    }

    /** Güvenlik ayarları: sızmış şifre, zorunlu iki adımlı doğrulama, HSTS, saldırı süzgeci. @return list<array<string,string>> */
    private static function settingChecks(bool $https): array
    {
        $checks = [];
        $breached = SecurityModule::bool(SecurityModule::BREACHED_PASSWORDS, true);
        $checks[] = self::check('breached', MessageCatalog::text('Sızmış şifre denetimi'), $breached ? 'ok' : 'warning',
            $breached ? MessageCatalog::text('Veri sızıntılarında görülen şifreler kabul edilmez.') : MessageCatalog::text('Kapalı: sızmış bir şifre seçilebilir.'), $breached ? '' : MessageCatalog::text('Güvenlik › Ayarlar\'dan "Sızmış şifreleri reddet"i açın.'));
        $required = (string) (SettingsService::instance()->get(SecurityModule::REQUIRE_2FA) ?: 'off');
        // Yönetime giren herkes için zorunlu olmalı (6.0: üyeler aynı kimlikte, onlara zorunluluk isteğe bağlı).
        $covered = in_array($required, ['manage', 'all'], true);
        $checks[] = self::check('require_2fa', MessageCatalog::text('Zorunlu iki adımlı doğrulama'), $covered ? 'ok' : 'warning',
            ['off' => MessageCatalog::text('Kapalı: kimse zorunlu değil.'), 'admins' => MessageCatalog::text('Yalnızca yöneticiler için zorunlu.'), 'manage' => MessageCatalog::text('Yönetime giren herkes için zorunlu.'), 'all' => MessageCatalog::text('Üyeler dahil herkes için zorunlu.')][$required] ?? MessageCatalog::text('Kapalı.'),
            $covered ? '' : MessageCatalog::text('Güvenlik › Ayarlar\'dan "Yönetime girenler için" seçin.'));

        $hsts = SecurityModule::bool(SecurityModule::HSTS, false);
        $checks[] = self::check('hsts', 'HSTS', $hsts ? 'ok' : 'warning',
            $hsts ? MessageCatalog::text('Tarayıcılar siteyi yalnızca HTTPS ile açar.') : MessageCatalog::text('Kapalı: ilk ziyaret HTTP ile yapılabilir.'),
            $hsts || ! $https ? '' : MessageCatalog::text('SSL kalıcı çalışıyorsa Ayarlar sekmesinden HSTS\'yi açın.'));

        $waf = SecurityModule::bool(SecurityModule::WAF, true);
        $checks[] = self::check('waf', MessageCatalog::text('Saldırı kalıbı süzgeci'), $waf ? 'ok' : 'warning',
            $waf ? MessageCatalog::text('SQL enjeksiyonu, XSS ve dosya yolu kalıpları engelleniyor.') : MessageCatalog::text('Kapalı.'), $waf ? '' : MessageCatalog::text('Ayarlar sekmesinden açın.'));

        return $checks;
    }

    /** Sunucu yapılandırması: oturum anahtarı, kurulum ekranı, vekil sunucular, çekirdeğin yeri. @return list<array<string,string>> */
    private static function serverChecks(): array
    {
        $checks = [];
        $separate = (string) config('jwt.secret') !== '';
        $checks[] = self::check('jwt_secret', MessageCatalog::text('Ayrı oturum imza anahtarı'), $separate ? 'ok' : 'warning',
            $separate ? MessageCatalog::text('JWT_SECRET tanımlı.') : MessageCatalog::text('Oturum anahtarı APP_KEY\'den türetiliyor; APP_KEY değişirse herkesin oturumu düşer.'),
            $separate ? '' : MessageCatalog::text('.env dosyasına 64 karakterlik rastgele JWT_SECRET ekleyin.'));

        $setup = (string) config('kodmob.setup_token') !== '';
        $checks[] = self::check('setup_token', MessageCatalog::text('Kurulum ekranı kapalı'), $setup ? 'warning' : 'ok',
            $setup ? MessageCatalog::text('SETUP_TOKEN dolu: kurulum ekranı jetonla açılabilir.') : MessageCatalog::text('Kurulum ekranı kapalı.'),
            $setup ? MessageCatalog::text('Kurulum bittiyse .env dosyasındaki SETUP_TOKEN satırını silin (güncellemede yeniden ekleyebilirsiniz).') : '');

        $proxies = (string) config('kodmob.trusted_proxies');
        $open = TrustedProxies::open($proxies);
        $checks[] = self::check('proxies', MessageCatalog::text('Ziyaretçi IP\'si'), $open ? 'warning' : 'ok',
            $proxies === '' ? MessageCatalog::text('Vekil sunucu başlıklarına güvenilmiyor.') : 'TRUSTED_PROXIES='.$proxies.'.',
            $open ? MessageCatalog::text('Her adrese güveniliyor: Cloudflare arkasındaysanız TRUSTED_PROXIES=cloudflare yazın, değilse satırı silin; aksi halde IP uydurulup giriş kilidi atlatılabilir.') : '');

        $core = str_replace('\\', '/', base_path());
        $root = str_replace('\\', '/', rtrim(Paths::siteRoot(), '/\\'));
        $inside = $root !== '' && str_starts_with($core.'/', $root.'/');
        $checks[] = self::check('core', MessageCatalog::text('Uygulama dosyaları web kökünün dışında'), $inside ? 'warning' : 'ok',
            $inside ? MessageCatalog::text('Çekirdek public_html içinde; yalnızca .htaccess koruyor.') : MessageCatalog::text('Çekirdek (.env, kod) web kökünün dışında.'),
            $inside ? MessageCatalog::text('kodmob-core klasörünü public_html\'in yanına taşıyın (OKUBENI.txt).') : '');

        return $checks;
    }

    /** Hesaplar: yönetici sayısı, iki adımlı doğrulama, şifre yaşı, hatalı girişler. @return list<array<string,string>> */
    private static function accountChecks(): array
    {
        $checks = [];
        $admins = User::query()->whereIn('role', Roles::ADMINS)->where('status', User::ACTIVE)->count();
        $checks[] = self::check('admins', MessageCatalog::text('Yönetici sayısı'), $admins === 0 ? 'danger' : ($admins > 3 ? 'warning' : 'ok'),
            MessageCatalog::format('{count} aktif Yönetici.', ['count' => $admins]), $admins > 3 ? MessageCatalog::text('Yönetici rolünü yalnızca gerekli kişilere verin; diğerlerine Editör ya da özel rol verin.') : '');

        $without = User::query()->whereIn('role', Roles::ADMINS)->where('status', User::ACTIVE)->whereNull('two_factor_confirmed_at')->pluck('display_name')->all();
        $checks[] = self::check('two_factor', MessageCatalog::text('Yöneticilerde iki adımlı doğrulama'), $without ? 'warning' : 'ok',
            $without ? MessageCatalog::format('Kapalı: {names}.', ['names' => implode(', ', $without)]) : MessageCatalog::text('Bütün yöneticilerde açık.'),
            $without ? MessageCatalog::text('Hesabım › Giriş yöntemleri › İki adımlı doğrulama: şifre çalınsa bile telefondaki kod olmadan girilemez.') : '');

        $stale = User::query()->where('status', User::ACTIVE)
            ->where(fn ($q) => $q->whereNull('password_changed_at')->orWhere('password_changed_at', '<', now()->subYear()->format('Y-m-d H:i:s')))
            ->pluck('display_name')->all();
        $checks[] = self::check('passwords', MessageCatalog::text('Şifre yaşı'), $stale ? 'warning' : 'ok',
            $stale ? MessageCatalog::format('{count} kullanıcının şifresi bir yıldan eski: {names}', ['count' => count($stale), 'names' => implode(', ', array_slice($stale, 0, 5))]) : MessageCatalog::text('Bütün şifreler son bir yıl içinde değişmiş.'),
            $stale ? MessageCatalog::text('Bu kullanıcılardan Hesabım › Giriş yöntemleri › Şifre bölümünden şifrelerini yenilemelerini isteyin.') : '');

        $since = now()->subDay()->format('Y-m-d H:i:s');
        $failed = (int) DB::table('security_events')->where('type', SecurityLog::LOGIN_FAILED)->where('created_at', '>=', $since)->count();
        $checks[] = self::check('failed_logins', MessageCatalog::text('Son 24 saatte hatalı giriş'), $failed > 50 ? 'danger' : ($failed > 10 ? 'warning' : 'ok'),
            MessageCatalog::format('{count} hatalı deneme.', ['count' => $failed]), $failed > 10 ? MessageCatalog::text('Güvenlik Kayıtları\'nda IP\'lere bakın; tekrarlayan IP\'yi engelleyin.') : '');

        return $checks;
    }

    /** Bakım: yedek ve PHP sürümü. @return list<array<string,string>> */
    private static function upkeepChecks(): array
    {
        $checks = [];
        $last = self::lastBackup();
        $checks[] = self::check('backup', MessageCatalog::text('Yedek'), $last && strtotime($last) > strtotime('-30 days') ? 'ok' : 'warning',
            $last ? MessageCatalog::format('Son yedek: {time}.', ['time' => $last]) : MessageCatalog::text('Panelden alınmış yedek yok.'),
            MessageCatalog::text('Ayarlar > Yedek bölümünden düzenli yedek indirin ve bilgisayarınızda saklayın.'));

        $checks[] = self::check('php', MessageCatalog::text('PHP sürümü'), version_compare(PHP_VERSION, '8.2.0', '>=') ? 'ok' : 'danger', 'PHP '.PHP_VERSION.'.',
            version_compare(PHP_VERSION, '8.3.0', '<') ? MessageCatalog::text('Hostinger panelinden PHP 8.3 ya da üstünü seçin.') : '');

        return $checks;
    }

    /** @return array{key:string,label:string,status:string,detail:string,fix:string} */
    private static function check(string $key, string $label, string $status, string $detail, string $fix = ''): array
    {
        return compact('key', 'label', 'status', 'detail', 'fix');
    }

    private static function lastBackup(): ?string
    {
        $row = DB::table('events')->where('event_type', 'backup.exported')->orderByDesc('created_at')->value('created_at');

        return $row ? Clock::local((string) $row) : null;
    }
}
