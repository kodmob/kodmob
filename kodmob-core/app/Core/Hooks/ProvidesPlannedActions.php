<?php

namespace App\Core\Hooks;

use App\Core\Planning\PlannedAction;

/**
 * Planlanabilir işler (1.1): modülün, bir planlayıcının (ör. Görevler paketi) belirli bir zamanda ya da tekrarla
 * çalıştırabileceği işleri. Çatı yalnızca sözleşmedir: işi saklamaz, zamanlamaz; liste Core\Planning\PlannedActions'ta.
 */
interface ProvidesPlannedActions
{
    /** @return list<PlannedAction> */
    public function plannedActions(): array;
}
