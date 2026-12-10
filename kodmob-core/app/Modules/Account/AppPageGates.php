<?php

namespace App\Modules\Account;

use App\Core\Modules;
use App\Modules\Auth\Models\User;
use Throwable;

/**
 * Paketin app sayfasına kişiye göre koşul (6.0 aşama 5c, K97). Tanımın `can`'ı yetkiye bakar; "kişinin eczanesi var
 * mı", "kurumun yöneticisi mi" gibi koşulu modül `boot()`'ta kaydeder:
 *
 *   AppPageGates::define('nobet-oda', fn (User $user) => Oda::yoneticiMi((int) $user->id));
 *
 * `/auth/me` kayıtlı sayfaları `app_pages`'te verir (anahtar → görünür mü); app menüsü ve yönlendirici görünmeyeni
 * gizler. Yalnızca görünüm: sayfanın ucu kendi koşulunu ayrıca denetler. Koşul hata verirse sayfa gizlenir.
 */
final class AppPageGates
{
    /** @var array<string, callable(User): bool> modüllerin boot()'u */
    private static array $gates = [];

    /** Koşulların kaydedildiği açılış (Modules::bootId): eski açılışın koşulu çalışmaz. */
    private static int $boot = -1;

    public static function define(string $page, callable $gate): void
    {
        self::fresh();
        self::$gates[$page] = $gate;
    }

    /** @return array<string, bool> sayfa anahtarı → bu kişiye görünür mü */
    public static function for(User $user): array
    {
        self::fresh();
        $out = [];
        foreach (self::$gates as $page => $gate) {
            try {
                $out[$page] = (bool) $gate($user);
            } catch (Throwable $e) {
                report($e);
                $out[$page] = false;
            }
        }

        return $out;
    }

    private static function fresh(): void
    {
        if (self::$boot !== Modules::bootId()) {
            self::$gates = [];
            self::$boot = Modules::bootId();
        }
    }
}
