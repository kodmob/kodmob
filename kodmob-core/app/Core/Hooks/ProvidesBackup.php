<?php

namespace App\Core\Hooks;

use App\Core\Database\BackupPart;

/**
 * Yedeğe giren tabloları (Modules\Content\Backup; içerik türleri ve ayarlar kendiliğinden girer). Kişisel veri
 * taşıyan parça (`personal: true`) indirilen yedeğe yalnızca istenince girer, geri yüklemede ayrıca seçilir.
 */
interface ProvidesBackup
{
    /**
     * @return list<BackupPart>
     */
    public function backup(): array;
}
