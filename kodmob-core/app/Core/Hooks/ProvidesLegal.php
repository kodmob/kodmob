<?php

namespace App\Core\Hooks;

/**
 * Yasal belgelerin (kodmob-frontend/src/legal; Modules\Site\Legal) şablonuna veri: metinde geçen ayar değerleri, ör.
 * Mağaza'nın kargo ücreti, Talepler'in saklama süresi. Anahtarlar şablonda yol olur (`{{commerce.shippingFee}}`);
 * modüllerin verileri birleştirilir.
 */
interface ProvidesLegal
{
    /**
     * @return array<string,mixed>
     */
    public function legal(string $locale): array;
}
