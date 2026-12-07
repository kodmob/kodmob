<?php

namespace App\Core\Hooks;

use App\Core\Settings\SettingDefinition;

/**
 * Panel › Ayarlar'da görünen tanımlar (Core\Settings\SettingsRegistry).
 */
interface ProvidesSettings
{
    /**
     * @return list<SettingDefinition>
     */
    public function settings(): array;
}
