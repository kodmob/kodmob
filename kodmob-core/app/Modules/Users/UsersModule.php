<?php

namespace App\Modules\Users;

use App\Core\Hooks\ProvidesSearch;
use App\Core\Module;

/**
 * Kullanıcılar ve roller (çekirdek): kullanıcılar, roller ve yetkiler (Core\Security\Roles, Capability), kullanıcılara
 * e-posta ve SMS. Panel aramasına kullanıcılarla katılır.
 */
final class UsersModule extends Module implements ProvidesSearch
{
    public function search(): array
    {
        return [new UserSearch];
    }
}
