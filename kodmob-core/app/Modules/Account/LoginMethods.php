<?php

namespace App\Modules\Account;

use App\Core\Hooks\ProvidesLoginMethods;
use App\Core\Modules;
use App\Core\Security\LoginMethod;

/** Açık modüllerin giriş yöntemleri (Core\Hooks\ProvidesLoginMethods), giriş sayfasındaki sırasıyla. */
final class LoginMethods
{
    /** @return array<string,LoginMethod> anahtar → yöntem */
    public static function all(): array
    {
        $methods = [];
        foreach (Modules::with(ProvidesLoginMethods::class) as $module) {
            foreach ($module->loginMethods() as $method) {
                $methods[$method->key] ??= $method;
            }
        }
        uasort($methods, static fn (LoginMethod $a, LoginMethod $b) => [$a->order, $a->key] <=> [$b->order, $b->key]);

        return $methods;
    }

    public static function get(string $key): ?LoginMethod
    {
        return self::all()[$key] ?? null;
    }

    /** Yöntem ikinci adımın yerini tutar mı (bilinmeyen yöntem tutmaz). */
    public static function strong(string $key): bool
    {
        return self::get($key)->strong ?? false;
    }
}
