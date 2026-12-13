<?php

namespace App\Core\Hooks;

/**
 * Üye ve Uygulama Portalı menü grupları.
 *
 * 6.0'dan etkisiz (K66): portal Site üyeliğiyle kalktı, sayfalar app'e (tanımın `app`'i). Arayüz uygulayan proje ya
 * da paket yüklenirken çökmesin diye 1.x boyunca durur; 2.0'da kalkar.
 */
interface ProvidesPortalGroups
{
    /**
     * @return list<array{key:string,label:array<string,string>|string,icon?:?string,order?:int}>
     */
    public function portalGroups(): array;
}
