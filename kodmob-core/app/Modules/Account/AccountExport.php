<?php

namespace App\Modules\Account;

use App\Core\Hooks\ProvidesPersonalData;
use App\Core\Modules;
use App\Core\Security\Roles;
use App\Core\Support\Clock;
use App\Modules\Auth\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Hesabım › Gizlilik › Verimi indir (6.0, K59; KVKK erişim hakkı): kişinin hesabı ve modüllerdeki verisi tek JSON
 * dosyasında. Gizli değer (şifre özeti, jeton, iki adımlı doğrulamanın anahtarı, geçiş anahtarının açık anahtarı) yok.
 * Modüller `Core\Hooks\ProvidesPersonalData` ile katılır (bildirimler, içerik, medya, Jarvis; paketler kendi verisini).
 */
final class AccountExport
{
    /** @return array<string,mixed> */
    public static function of(User $user): array
    {
        $id = (int) $user->id;
        $data = [
            'exported_at' => Clock::now(),
            'account' => [
                'username' => (string) $user->username,
                'name' => (string) $user->display_name,
                'email' => (string) $user->email,
                'email_verified_at' => $user->getRawOriginal('email_verified_at'),
                'phone' => (string) $user->phone,
                'phone_verified_at' => $user->getRawOriginal('phone_verified_at'),
                'role' => Roles::shownLabel((string) $user->role),
                'status' => (string) $user->status,
                'locale' => (string) $user->locale,
                'created_at' => $user->getRawOriginal('created_at'),
                'last_login_at' => $user->getRawOriginal('last_login_at'),
                'consent_at' => $user->getRawOriginal('consent_at'),
                'profile' => Privacy::of($user)['values'],
                'privacy' => Privacy::settings($user),
                'contact' => array_diff_key(ContactPreferences::of($user), ['languages' => true]),
            ],
            'sign_in' => [
                'two_factor' => (bool) ($user->two_factor_confirmed_at ?? null),
                'external_accounts' => DB::table('user_identities')->where('user_id', $id)->orderBy('id')->get(['method', 'email', 'created_at', 'last_used_at'])->map(static fn ($r) => (array) $r)->all(),
                'passkeys' => DB::table('user_passkeys')->where('user_id', $id)->orderBy('id')->get(['name', 'created_at', 'last_used_at'])->map(static fn ($r) => (array) $r)->all(),
                'sessions' => DB::table('refresh_tokens')->where('user_id', $id)->orderBy('id')->get(['started_at', 'expires_at', 'ip', 'user_agent'])->map(static fn ($r) => (array) $r)->all(),
            ],
        ];
        foreach (Modules::with(ProvidesPersonalData::class) as $key => $module) {
            foreach ($module->personalData($id) as $section => $rows) {
                $data['modules'][$section] = $rows;
            }
        }

        return $data;
    }
}
