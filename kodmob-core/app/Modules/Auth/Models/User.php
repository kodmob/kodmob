<?php

namespace App\Modules\Auth\Models;

use App\Core\Security\Capability;
use App\Core\Security\Roles;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Kişi: panel kullanıcısı ve siteye kayıt olan üye tek kimlikte (6.0, K8; üyenin rolü Roles::MEMBER). Yetkileri
 * rolünden gelir (Core\Security\Roles); pasif kullanıcının hiçbir yetkisi yoktur, giriş yapamaz. E-postası ve şifresi
 * boş olabilir (telefonla ya da dış hesapla gelen kişi; dış hesaplar `user_identities` tablosunda).
 *
 * @property int $id
 * @property string $username
 * @property string|null $email
 * @property string|null $pending_email doğrulanmayı bekleyen yeni adres (Account\EmailChange, K54)
 * @property string|null $pending_phone SMS ile doğrulanmayı bekleyen yeni numara (Account\PhoneChange, K57)
 * @property string $display_name
 * @property string $phone
 * @property string $locale
 * @property int|null $avatar_id
 * @property array<string,mixed>|null $profile profil bilgileri (Account\Privacy, K59)
 * @property array<string,mixed>|null $privacy gizlilik ayarları (Account\Privacy, K59)
 * @property list<string>|null $two_factor_recovery yedek kodların özetleri (TwoFactor)
 * @property string $role
 * @property string $status
 */
class User extends Authenticatable
{
    public const ADMIN = Roles::ADMIN;

    public const DEVELOPER = Roles::DEVELOPER;

    public const ACTIVE = 'active';

    public const PASSIVE = 'passive';

    /** Kaydı onay bekliyor (Üyelik › kayıt "onaylı", K9): giremez, onaylanınca etkin olur. */
    public const PENDING = 'pending';

    protected $fillable = [
        'username', 'email', 'display_name', 'phone', 'password', 'role', 'status', 'deactivated_at', 'password_changed_at', 'created_by', 'last_login_at',
        'email_verified_at', 'phone_verified_at', 'consent_at', 'locale', 'avatar_id', 'profile', 'privacy', 'pending_email', 'pending_phone',
    ];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery', 'preferences'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'last_login_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'consent_at' => 'datetime',
            'profile' => 'array',
            'privacy' => 'array',
            // İki adımlı doğrulama (Services\TwoFactor): anahtar şifreli, yedek kodların özetleri.
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery' => 'array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return ($this->status ?: self::ACTIVE) === self::ACTIVE;
    }

    public function isAdmin(): bool
    {
        return $this->isActive() && in_array($this->role, Roles::ADMINS, true);
    }

    /** Sistem Yöneticisi: çekirdek (sistem) ayarlarına erişen tek rol. */
    public function isDeveloper(): bool
    {
        return $this->isActive() && $this->role === Roles::DEVELOPER;
    }

    /** @return list<string> */
    public function capabilities(): array
    {
        return $this->isActive() ? Roles::capsOf((string) $this->role) : [];
    }

    /** Yetki; `'km_a|km_b'` biçiminde verilirse herhangi biri yeter. */
    public function can($abilities, $arguments = []): bool
    {
        if (! is_string($abilities)) {
            return parent::can($abilities, $arguments);
        }
        $caps = $this->capabilities();
        foreach (explode('|', $abilities) as $cap) {
            if (in_array(trim($cap), $caps, true)) {
                return true;
            }
        }

        return false;
    }

    public function canAccessPanel(): bool
    {
        return $this->can(Capability::ACCESS_PANEL);
    }
}
