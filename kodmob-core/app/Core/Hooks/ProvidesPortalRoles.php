<?php

namespace App\Core\Hooks;

/**
 * Üye ve Uygulama Portalı için üye rolleri (Core\Portal\PortalRegistry).
 */
interface ProvidesPortalRoles
{
    /**
     * @return array<string,array{label:string,permissions?:list<string>,landing?:?string,order?:int}>
     */
    public function portalRoles(): array;
}
