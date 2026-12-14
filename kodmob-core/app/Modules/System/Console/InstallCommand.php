<?php

namespace App\Modules\System\Console;

use App\Core\Exceptions\ValidationException;
use App\Core\Setup\Installer;
use App\Core\Setup\LocalDefaults;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/**
 * Yeni projenin yerel kurulumu (App\Core\Setup\Installer): .env, anahtarlar, SQLite, tablolar, ilk yönetici,
 * projenin profili ve kilit. Var olan .env'e ve anahtarlara dokunmaz (--local yerel değerleri yeniden yazar).
 *   php artisan kodmob:install --profile=benim-sitem
 *   php artisan kodmob:install --admin=ayse --email=ayse@ornek.com --password=… --no-interaction
 */
final class InstallCommand extends Command
{
    use FrameworkRoot;

    protected $signature = 'kodmob:install {--profile= : Projenin profili (başlangıçtan kopyalanır), ör. benim-sitem} {--recipe= : Başlangıç tarifi (yeni profile): corporate, ecommerce, office, reservation, mini} {--target=web : web, desktop ya da both} {--mobile : Mobil uygulama da (Android + iOS; web hedefiyle)} {--name= : Uygulamanın görünen adı (masaüstü penceresi, mobil uygulama, kurulum)} {--admin= : İlk yöneticinin kullanıcı adı} {--email= : İlk yöneticinin e-postası} {--password= : İlk yöneticinin şifresi (boşsa rastgele)} {--url=http://127.0.0.1:8090 : Yerel adres} {--local : Var olan .env\'e de yerel değerleri yaz} {--no-database : Tabloları ve yöneticiyi kurma} {--root= : Deponun kökü}';

    protected $description = 'Yeni projenin yerel kurulumu: .env, anahtarlar, SQLite, tablolar, ilk yönetici, profil, kilit';

    public function handle(): int
    {
        $root = $this->frameworkRoot();
        $installer = new Installer($root);
        $step = fn (array $lines) => array_map(fn ($line) => $this->line("  ✓ {$line}"), $lines);
        try {
            $this->info('Kodmob kurulumu');
            $step($installer->env((string) $this->option('url'), (bool) $this->option('local')));
            if ($profile = (string) $this->option('profile')) {
                $step($installer->profile($profile, (string) $this->option('recipe') ?: null, (string) $this->option('target') ?: 'web', (string) $this->option('name') ?: null, (bool) $this->option('mobile')));
            } elseif ($this->option('recipe')) {
                throw ValidationException::field('tarif', 'Tarif yeni bir profile uygulanır: --profile=<ad> de verin.');
            }
        } catch (ValidationException $e) {
            $this->error($e->getMessage());

            return 1;
        }

        if (! $this->option('no-database')) {
            // Ayrı süreç: yeni .env (SQLite, anahtarlar) okunsun.
            $artisan = static fn (array $args) => Process::path($installer->api())->timeout(300)->run([PHP_BINARY, 'artisan', ...$args]);
            $migrate = $artisan(['migrate', '--force']);
            if (! $migrate->successful()) {
                $this->error('Tablolar kurulamadı: '.trim($migrate->errorOutput() ?: $migrate->output()));

                return 1;
            }
            $this->line('  ✓ tablolar kuruldu');
            // Kişisel yerel ayar (~/.kodmob/yerel.json): her projede aynı yönetici; komut satırı üstündedir.
            $local = LocalDefaults::read();
            if ($local) {
                $this->line('  ✓ kişisel yerel ayar: '.LocalDefaults::path());
            }
            $username = (string) $this->option('admin') ?: ($local['admin'] ?? '') ?: (string) $this->ask('İlk yöneticinin kullanıcı adı', 'yonetici');
            $email = (string) $this->option('email') ?: ($local['email'] ?? '') ?: (string) $this->ask('İlk yöneticinin e-postası', $username.'@example.com');
            // Kişisel yerel ayarın şifresi kısa olabilir (LocalDefaults::password); komut satırındaki kurala uyar.
            [$password, $weak] = LocalDefaults::password((string) $this->option('password'), $local);
            $generated = $password === '';
            if ($generated) {
                $password = Str::password(16, symbols: false);
            }
            $admin = $artisan(['kodmob:admin', $username, $email, '--password='.$password, ...($weak ? ['--weak'] : [])]);
            if (! $admin->successful()) {
                $this->error('Yönetici oluşturulamadı: '.trim($admin->errorOutput() ?: $admin->output()));

                return 1;
            }
            $this->line("  ✓ yönetici: {$username}");
            if ($generated) {
                // Şifre ekrana basılmaz (günlüğe, ekran kaydına düşmesin): panele şifresiz giriş komutla.
                $this->warn('    Şifre rastgele üretildi ve gösterilmedi. Panele giriş: php artisan kodmob:login');
                $this->line('    Her projede aynı yerel yönetici için bir kez: '.(LocalDefaults::path() ?? '~/.kodmob/yerel.json')
                    .' → {"admin": "…", "email": "…", "password": "…"}');
            }
        }
        if ($lock = $installer->lock()) {
            $this->line("  ✓ {$lock}");
        }
        $this->newLine();
        $this->info('Sıradakiler: cd ../kodmob-frontend && npm ci && npm run start');
        if (in_array((string) $this->option('target'), ['desktop', 'both'], true)) {
            $this->line('Masaüstü: cd ../kodmob-frontend && npm run desktop (pencerede dene) · npm run desktop:pack (Kurulum.exe)');
        }
        if ($this->option('mobile')) {
            $this->line('Mobil: cd ../kodmob-frontend && npm run mobile (ilk kurulum) · npm run mobile:android (APK) · npm run mobile:android:pack (mağaza)');
        }
        $this->line('Panel: '.rtrim((string) $this->option('url'), '/').'/panel/ · Site: '.rtrim((string) $this->option('url'), '/').'/');

        return 0;
    }
}
