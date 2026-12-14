<?php

namespace App\Modules\System\Console;

use App\Core\Database\DatabaseMover;
use App\Core\Exceptions\DomainException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Siteyi başka veritabanına taşır (SQLite, MySQL/MariaDB, PostgreSQL arasında):
 *   php artisan kodmob:db-move --to="pgsql://kullanici:sifre@127.0.0.1:5432/kodmob"
 *   php artisan kodmob:db-move --to="sqlite:C:/yol/site.sqlite"
 * Şifre komut geçmişinde kalmasın diye hedef KODMOB_DB_MOVE_TO ortam değişkeniyle de verilebilir.
 * Bitince kodmob-core/.env'de DB_* hedefe çevrilir (komut değiştirmez).
 */
final class DbMoveCommand extends Command
{
    protected $signature = 'kodmob:db-move {--to= : Hedef veritabanı adresi} {--force : Hedefteki tabloları silip baştan kur}';

    protected $description = 'Siteyi başka veritabanına taşır (SQLite, MySQL/MariaDB, PostgreSQL)';

    public function handle(): int
    {
        $url = (string) ($this->option('to') ?: getenv('KODMOB_DB_MOVE_TO') ?: '');
        if ($url === '') {
            $this->error('Hedef gerekli: --to="pgsql://kullanici:sifre@sunucu:5432/veritabani" (ya da KODMOB_DB_MOVE_TO).');

            return 1;
        }
        try {
            $target = DatabaseMover::connectionFromUrl($url);
            $this->info(sprintf('Kaynak: %s (%s) → hedef: %s (%s)', config('database.default'), DB::connection()->getDatabaseName(), $target['driver'], $target['database']));
            $counts = (new DatabaseMover)->move((string) config('database.default'), $target, (bool) $this->option('force'), fn (string $table, int $rows) => $this->line(sprintf('  %-28s %8d satır', $table, $rows)));
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return 1;
        }
        $this->info(sprintf('Bitti: %d tablo, %d satır. Şimdi kodmob-core/.env\'de DB_CONNECTION ve DB_* değerlerini hedefe çevirin.', count($counts), array_sum($counts)));

        return 0;
    }
}
