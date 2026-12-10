<?php

namespace App\Core\Content;

/**
 * Sahibi olan içerik (kapsam politikası, ContentScope; 6.0 K6, K45): kişi yalnızca kendi kayıtlarını görür ve
 * değiştirir, "herkesin içeriği" yetkisi (Capability::ALL_CONTENT) varsa hepsini. ContentType (sahip sütunları
 * `owner_type = 'user'` + `owner_id`) ve Blog (yazının yazarı) uygular; uygulamayan tür yalnızca o yetkiyle açılır.
 */
interface OwnedContent
{
    /** Kaydın sahibi kişi; sahipsiz kayıt (6.0 öncesinde panelden eklenen, sihirbazın eklediği) null. */
    public function ownerOf(int $id): ?int;

    /** Panel listesi, yalnızca bu kişinin kayıtları. @return list<array> */
    public function adminListOf(int $userId): array;

    /** Yeni kaydın sahibi panelde ekleyen kişi. */
    public function claim(int $id, int $userId): void;
}
