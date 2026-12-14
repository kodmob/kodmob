<?php

namespace App\Modules\System\Console;

use App\Core\Exceptions\ValidationException;
use App\Core\Setup\Installer;
use App\Core\Setup\Recipes;
use Illuminate\Console\Command;

/**
 * Var olan projeye hedef eklemek (proje ortasında; sihirbaz `npm run new` var olan projede bunu çağırır): etkin
 * profile mobil uygulama ya da masaüstü programı. Var olan ayar ezilmez. `status`: hangi hedefler ekli.
 *   php artisan kodmob:target mobile --name="Mağazam"
 *   php artisan kodmob:target desktop
 *   php artisan kodmob:target status --json
 */
final class TargetCommand extends Command
{
    use FrameworkRoot;

    protected $signature = 'kodmob:target {kind : mobile, desktop ya da status} {--name= : Uygulamanın görünen adı (boşsa profilin adından)} {--json : Durumu JSON olarak yaz} {--root= : Deponun kökü}';

    protected $description = 'Var olan projeye mobil uygulama ya da masaüstü programı ekler (status: hangileri ekli)';

    public function handle(): int
    {
        $root = $this->frameworkRoot();
        $profile = (new Installer($root))->activeProfile();
        if ($profile === null) {
            $this->error('Etkin profil yok (kodmob-frontend/profile.js). Yeni proje için: cd kodmob-frontend && npm run new');

            return 1;
        }
        $dir = $root.'/kodmob-frontend/src/profiles/'.$profile;
        $recipes = new Recipes($root);
        $kind = (string) $this->argument('kind');
        $name = trim((string) $this->option('name')) ?: ucwords(str_replace('-', ' ', $profile));
        try {
            $done = match ($kind) {
                'status' => null,
                'mobile' => [$recipes->addMobile($dir, $name)],
                'desktop' => $recipes->addDesktop($dir, $name),
                default => throw ValidationException::field('kind', 'Hedef mobile, desktop ya da status olmalı.'),
            };
        } catch (ValidationException $e) {
            $this->error($e->getMessage());

            return 1;
        }
        if ($done === null) {
            $state = ['profile' => $profile] + $recipes->targets($dir);
            $this->line($this->option('json') ? (string) json_encode($state) : sprintf('%s · masaüstü: %s · mobil: %s', $profile, $state['desktop'] ? 'var' : 'yok', $state['mobile'] ? 'var' : 'yok'));

            return 0;
        }
        foreach ($done as $line) {
            $this->info('✓ '.$line);
        }

        return 0;
    }
}
