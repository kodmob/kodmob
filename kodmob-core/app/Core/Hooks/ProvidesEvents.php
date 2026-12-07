<?php

namespace App\Core\Hooks;

/**
 * Olay türlerinin okunur adları (Core\Events\EventCatalog; İşlem Geçmişi, bildirimler). Çekirdeğin aynı türünü
 * değiştirir.
 */
interface ProvidesEvents
{
    /**
     * @return array<string,array{0:string,1?:string,2?:callable}> tür => [başlık, ton, metin]
     */
    public function events(): array;
}
