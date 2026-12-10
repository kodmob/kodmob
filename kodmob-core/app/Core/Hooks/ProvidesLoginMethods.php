<?php

namespace App\Core\Hooks;

use App\Core\Security\LoginMethod;

/**
 * Giriş yöntemleri (6.0, §8): şifre ve geçiş anahtarı Üyelik modülünde yerleşik; Google, Apple, SMS ile giriş
 * paketlerden. Yöntem kimliği kendi ucunda doğrular, sonra `Modules\Account\LoginChain::finish()`'i çağırır.
 */
interface ProvidesLoginMethods
{
    /** @return list<LoginMethod> */
    public function loginMethods(): array;
}
