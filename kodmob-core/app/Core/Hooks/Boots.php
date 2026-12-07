<?php

namespace App\Core\Hooks;

/**
 * Açılışta bir kez (her istek ve komut): dinleyiciler ve kayıtlar (ör. Jarvis becerileri, ödeme sağlayıcısı). Modül
 * kapalıyken çağrılmaz. Paket takıldığı paketten sonra açılır.
 */
interface Boots
{
    public function boot(): void;
}
