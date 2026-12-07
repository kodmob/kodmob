<?php

namespace App\Core\Hooks;

/**
 * Üye ve Uygulama Portalı menü grupları (Core\Portal\PortalRegistry).
 */
interface ProvidesPortalGroups
{
    /**
     * @return list<array{key:string,label:array<string,string>|string,icon?:?string,order?:int}>
     */
    public function portalGroups(): array;
}
