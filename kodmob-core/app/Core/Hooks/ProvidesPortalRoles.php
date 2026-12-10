<?php

namespace App\Core\Hooks;

/**
 * Üye ve Uygulama Portalı için üye rolleri.
 *
 * 6.0'dan etkisiz (K66): portal Site üyeliğiyle kalktı, sayfalar app'e (tanımın `app`'i). Arayüz uygulayan proje ya
 * da paket yüklenirken çökmesin diye 6.x boyunca durur; 7.0'da kalkar.
 */
interface ProvidesPortalRoles
{
    /**
     * @return array<string,array{label:string,permissions?:list<string>,landing?:?string,order?:int}>
     */
    public function portalRoles(): array;
}
