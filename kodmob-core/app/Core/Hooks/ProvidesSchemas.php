<?php

namespace App\Core\Hooks;

/**
 * Bildirimsel istek şemaları (Core\Http\Schema): "YÖNTEM /yol" → şemayı veren statik yöntem (`[Sınıf::class, 'ad']`).
 * Sözleşmenin (kodmob:contracts) OpenAPI istek gövdesi buradan; çatının uçlarınınkilerle (Core\Contracts\RequestSchemas)
 * birleşir. Sözleşmeye çatının ve projenin modülleri girer; paketler girmez.
 */
interface ProvidesSchemas
{
    /**
     * @return array<string,callable>
     */
    public function schemas(): array;
}
