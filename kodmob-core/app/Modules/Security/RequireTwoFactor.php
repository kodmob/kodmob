<?php

namespace App\Modules\Security;

use App\Core\Exceptions\DomainException;
use App\Core\Settings\SettingsService;
use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\TwoFactor;
use Closure;
use Illuminate\Http\Request;

/**
 * Zorunlu iki adımlı doğrulama (Güvenlik › Ayarlar › `security.require_2fa`: off | admins | manage | all; 6.0'da tek
 * kimlik: `manage` yönetime girebilen herkes, `all` üyeler dahil herkes, 6.0 öncesinin `all`'ı `manage`'e taşındı): kapsamdaki kişi
 * doğrulamayı açana kadar yalnızca oturum, kendi hesabı (`me/…`) ve iki adımlı doğrulama adreslerini kullanabilir;
 * diğerleri 403 `km_two_factor_required` döner, yönetim ve app kişiyi app'in Hesabım › Giriş yöntemleri'ne götürür
 * (6.0, K55). Kendi oturumunu kilitlememesi için ayarı değiştiren yöneticiye de uygulanır ama hesabı her zaman açıktır.
 */
final class RequireTwoFactor
{
    /** Kişi kapsamda mı ve doğrulaması kapalı mı. */
    public static function pending(?User $user): bool
    {
        if (! $user) {
            return false;
        }
        $mode = (string) (SettingsService::instance()->get(SecurityModule::REQUIRE_2FA) ?: 'off');
        $applies = match ($mode) {
            'all' => $user->isActive(),
            'manage' => $user->canAccessPanel(),
            'admins' => $user->isAdmin(),
            default => false,
        };

        return $applies && ! TwoFactor::enabled($user);
    }

    public function handle(Request $request, Closure $next): mixed
    {
        if (self::pending($request->user()) && ! $this->allowed($request)) {
            throw new DomainException('km_two_factor_required', 'Bu hesap için iki adımlı doğrulama zorunlu. Hesabım › Giriş yöntemleri\'nden açın, sonra devam edin.', 403);
        }

        return $next($request);
    }

    private function allowed(Request $request): bool
    {
        $path = preg_replace('#^api/#', '', trim($request->path(), '/'));

        return (bool) preg_match('#^v1/(me(/.*)?|panel-lang/.*|auth/.*|notifications.*|push.*|live|changes.*)$#', (string) $path);
    }
}
