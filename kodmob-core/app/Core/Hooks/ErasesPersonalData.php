<?php

namespace App\Core\Hooks;

/**
 * Hesap silinirken kişinin modüldeki verisi (6.0, K58; KVKK; Modules\Account\AccountErasure bütün modülleri sırayla
 * çağırır). Kişiye bağlı satır tutan her modül uygular; dışa vermesi `ProvidesPersonalData`'da.
 */
interface ErasesPersonalData
{
    /**
     * Hesap silinmeden hemen önce: kişinin verisi silinir ya da kişiden ayrılır (kayıt başkasınınsa, ör. kurum).
     * Kişinin satırı (`users`) henüz duruyor; hata fırlatmak silmeyi durdurur.
     */
    public function erasePersonalData(int $userId): void;
}
