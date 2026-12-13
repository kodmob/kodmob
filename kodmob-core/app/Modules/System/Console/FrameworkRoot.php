<?php

namespace App\Modules\System\Console;

/** Çatı paketi ve güncelleme komutlarında deponun kökü: `--root` ya da kodmob-core'nin bir üstü. */
trait FrameworkRoot
{
    private function frameworkRoot(): string
    {
        return rtrim((string) $this->option('root') ?: dirname(base_path()), '/\\');
    }
}
