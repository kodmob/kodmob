<?php

namespace App\Modules\Sms;

use App\Core\Hooks\ProvidesCapabilities;
use App\Core\Module;
use App\Core\Security\Capability;

/**
 * SMS (isteğe bağlı araç): Ayarlar › SMS (sağlayıcı ve yedeği, onaylı başlıklar, deneme, son gönderimler;
 * SmsController) ve kullanıcılara SMS. Gönderimin kendisi çekirdekte (Core\Sms; e-posta gibi): Oturum'un şifre
 * yenilemesi, Kullanıcılar, Site üyeliği kullanır; başka sağlayıcı paketle gelir (`SmsProviders::register`, ör. NetGSM).
 */
final class SmsModule extends Module implements ProvidesCapabilities
{
    public function capabilities(): array
    {
        return [Capability::MANAGE_SMS => ['label' => 'SMS ayarları (NetGSM), onaylı başlıklar ve deneme SMS\'i', 'group' => 'Site']];
    }
}
