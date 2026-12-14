<?php

namespace App\Modules\System\Console;

use App\Core\Content\Languages;
use App\Core\ModuleState;
use App\Core\Support\Clock;
use App\Modules\Auth\Models\User;
use App\Modules\I18n\I18nConfig;
use App\Modules\I18n\LanguageService;
use Illuminate\Console\Command;

/**
 * Uçtan uca test veritabanını sıfırlar (kodmob-frontend: `npm run e2e`). Yalnızca `.e2e` klasöründeki SQLite
 * dosyasında çalışır: ortam değişkenleri PHP'ye geçmemişse yerel MySQL'e asla dokunmaz. Boş şema,
 * derlemedeki bütün diller yayında, verilen şifreyle `e2e` yöneticisi.
 */
final class E2eResetCommand extends Command
{
    protected $signature = 'kodmob:e2e-reset {--password=} {--off= : kapalı başlayan araçlar, virgülle}';

    protected $description = 'Uçtan uca test veritabanını sıfırlar (yalnızca .e2e SQLite)';

    public function handle(): int
    {
        $database = (string) config('database.connections.sqlite.database');
        if (app()->environment('production') || config('database.default') !== 'sqlite' || ! preg_match('#[\\\\/]\.e2e[\\\\/][^\\\\/]+\.sqlite$#', $database)) {
            $this->error('Durduruldu: bu komut yalnızca .e2e klasöründeki SQLite test veritabanında çalışır (şu an: '.config('database.default').' '.$database.').');

            return 1;
        }
        $password = (string) $this->option('password');
        if (mb_strlen($password) < 10) {
            $this->error('--password en az 10 karakter olmalı.');

            return 1;
        }
        $this->callSilently('migrate:fresh', ['--force' => true]);
        // Araç Pazarı'nda kapatılmış araçlar (dosyada) da sıfırlanır: her koşu bütün araçlar açık başlar, `--off`'takiler
        // kapalı (e2e/run.mjs: profilin modül listesinde olmayan paketler; senaryosu kendisi açar).
        @unlink(storage_path('framework/modules.json'));
        ModuleState::forget();
        foreach (array_filter(array_map('trim', explode(',', (string) $this->option('off')))) as $key) {
            ModuleState::set($key, false);
        }
        I18nConfig::compile();
        foreach (Languages::all() as $language) {
            if (! $language['active']) {
                (new LanguageService)->update($language['code'], ['active' => true]);
            }
        }
        I18nConfig::compile();
        User::query()->create([
            'username' => 'e2e', 'email' => 'e2e@kodmob.test', 'display_name' => 'E2E Test',
            'password' => $password, 'role' => User::DEVELOPER, 'status' => User::ACTIVE, 'password_changed_at' => Clock::now(),
        ]);
        $this->info('E2E veritabanı hazır: '.implode(', ', array_column(Languages::all(), 'code')));

        return 0;
    }
}
