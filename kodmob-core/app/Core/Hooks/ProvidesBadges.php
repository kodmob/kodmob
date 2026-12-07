<?php

namespace App\Core\Hooks;

/**
 * Panel menüsündeki rozet (GET /me/badges): sayfa anahtarı → `['can' => yetki, 'count' => fn (): int, 'pulse' =>
 * canlı şerit türü]` (tür değişince panel rozeti tazeler; Core\Live).
 */
interface ProvidesBadges
{
    /**
     * @return array<string,array{can:string,count:\Closure():int,pulse?:string}>
     */
    public function badges(): array;
}
