<?php

namespace App\Core\Hooks;

/**
 * Üye ve Uygulama Portalı sayfaları (Core\Portal\PortalRegistry).
 */
interface ProvidesPortalPages
{
    /**
     * @return list<array<string,mixed>>
     */
    public function portalPages(): array;
}
