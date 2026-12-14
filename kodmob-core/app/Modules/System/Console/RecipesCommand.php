<?php

namespace App\Modules\System\Console;

use App\Core\Setup\Recipes;
use Illuminate\Console\Command;

/**
 * Başlangıç tarifleri (App\Core\Setup\Recipes; resources/recipes/*.json): liste ve denetim. Sihirbaz (`npm run new`)
 * dosyaları kendisi okur; bu komut tariflerin çatının modülleriyle uyumunu denetler.
 *   php artisan kodmob:recipes            php artisan kodmob:recipes --json
 */
final class RecipesCommand extends Command
{
    use FrameworkRoot;

    protected $signature = 'kodmob:recipes {--json : Listeyi JSON olarak yaz} {--root= : Deponun kökü}';

    protected $description = 'Başlangıç tarifleri: liste ve modül uyumu denetimi';

    public function handle(): int
    {
        $recipes = new Recipes($this->frameworkRoot());
        $all = $recipes->all();
        if ($this->option('json')) {
            $this->line((string) json_encode($all, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

            return 0;
        }
        $bad = 0;
        foreach ($all as $r) {
            $problems = $recipes->problems($r);
            $bad += count($problems);
            $this->line(sprintf('  %-12s %-22s %s', $r['key'], $r['label'], implode(', ', $r['modules']) ?: '—'));
            foreach ($problems as $p) {
                $this->error('    '.$p);
            }
        }

        return $bad ? 1 : 0;
    }
}
