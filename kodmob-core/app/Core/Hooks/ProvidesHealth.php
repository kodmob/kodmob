<?php

namespace App\Core\Hooks;

/**
 * Sistem Sağlığı'na kartlar (Core\Health\Health::section). Kart okunamazsa yerine hata kartı çıkar, rapor düşmez.
 */
interface ProvidesHealth
{
    /**
     * @return list<array<string,mixed>>
     */
    public function health(): array;
}
