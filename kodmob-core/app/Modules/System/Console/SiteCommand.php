<?php

namespace App\Modules\System\Console;

use App\Core\Database\DatabaseMover;
use App\Core\Exceptions\DomainException;
use App\Core\Sites\SiteExporter;
use App\Core\Sites\SiteRegistry;
use Illuminate\Console\Command;

/**
 * Alt siteler (çok site; App\Core\Sites\SiteRegistry). Panelde: Yönetim > Siteler (ana site).
 *   php artisan kodmob:site list
 *   php artisan kodmob:site create demo --name=Demo --domain=demo.kodmob.com --admin=yonetici --email=a@b.com
 *       [--domain=… (birden çok)] [--url=https://…] [--modules=blog,briefs] [--db="pgsql://k:s@sunucu:5432/vt"] [--schema=demo]
 *       (şifre sorulur; --password ile de verilir. --db yoksa SQLite: storage/sites/<anahtar>/database.sqlite)
 *   php artisan kodmob:site migrate [demo]     sürüm güncellemesinden sonra (anahtarsız: hepsi)
 *   php artisan kodmob:site remove demo        kayıttan çıkarır, veriler kalır
 *   php artisan kodmob:site export demo --to=C:/paket [--db="mysql://…"]   ayrı kuruluma dışa alma (OKUBENI.txt)
 * Bir alt sitede komut: KODMOB_SITE=demo php artisan …
 */
final class SiteCommand extends Command
{
    protected $signature = 'kodmob:site {action : list | create | migrate | remove | export} {key?} {--to= : export: hedef klasör} {--name=} {--domain=*} {--url=} {--modules=} {--db=} {--schema=} {--admin=} {--email=} {--password=}';

    protected $description = 'Alt siteler: list, create, migrate, remove, export';

    public function handle(): int
    {
        $action = (string) $this->argument('action');
        $key = $this->argument('key');
        try {
            if ($action === 'list') {
                $sites = SiteRegistry::list();
                if (! $sites) {
                    $this->line('Alt site yok. Kayıt: '.SiteRegistry::file());

                    return 0;
                }
                $this->table(['Anahtar', 'Ad', 'Alan adları', 'Veritabanı', 'Durum'], array_map(static fn ($s) => [
                    $s['key'], $s['name'], implode(', ', $s['domains']), $s['db']['driver'].(isset($s['db']['database']) ? ' · '.$s['db']['database'] : ''),
                    $s['status']['error'] ?: ($s['status']['pending'] ? $s['status']['pending'].' migration bekliyor' : ($s['status']['admins'] ? 'hazır' : 'yönetici yok')),
                ], $sites));

                return 0;
            }
            if ($action === 'migrate') {
                $failed = 0;
                foreach (SiteRegistry::migrate($key) as $result) {
                    $result['ok'] ? $this->info("{$result['key']}: tamam") : $this->error("{$result['key']}: {$result['output']}");
                    $failed += $result['ok'] ? 0 : 1;
                }

                return $failed ? 1 : 0;
            }
            if ($action === 'export') {
                $r = SiteExporter::export((string) $key, (string) $this->option('to'), $this->option('db') ?: null);
                $this->info("{$key} dışa alındı: {$r['dir']} (veritabanı: {$r['database']}, {$r['media']} görsel, {$r['storage']} depolama dosyası). Adımlar: OKUBENI.txt");

                return 0;
            }
            if ($action === 'remove') {
                $site = SiteRegistry::remove((string) $key);
                $this->info("{$site['key']} kayıttan çıkarıldı. Veriler yerinde: storage/sites/{$site['key']} (yeniden create ile geri gelir).");

                return 0;
            }
            if ($action !== 'create') {
                $this->error('Bilinmeyen işlem: list, create, migrate, remove ya da export.');

                return 1;
            }
            $db = ['driver' => 'sqlite'];
            if ($url = (string) $this->option('db')) {
                $c = DatabaseMover::connectionFromUrl($url);
                $db = array_filter(['driver' => $c['driver'], 'host' => $c['host'] ?? null, 'port' => $c['port'] ?? null, 'database' => $c['database'], 'username' => $c['username'] ?? null, 'password' => $c['password'] ?? null]);
            }
            if ($schema = (string) $this->option('schema')) {
                $db['schema'] = $schema;
            }
            $password = (string) $this->option('password') ?: (string) $this->secret('İlk yöneticinin şifresi (en az 10 karakter)');
            $site = SiteRegistry::create([
                'key' => (string) $key,
                'name' => (string) ($this->option('name') ?: $key),
                'domains' => (array) $this->option('domain'),
                'url' => (string) $this->option('url'),
                'modules' => $this->option('modules') !== null ? array_filter(array_map('trim', explode(',', (string) $this->option('modules')))) : null,
                'db' => $db,
                'admin' => ['username' => (string) $this->option('admin'), 'email' => (string) $this->option('email'), 'password' => $password],
            ]);
            $this->info("{$site['key']} kuruldu: ".implode(', ', $site['domains']).' ('.$site['db']['driver'].').');
            $this->line('Alan adını sunucuda ana siteyle aynı klasöre yönlendirin (Hostinger: alt alan adı ya da takma alan adı → public_html).');

            return 0;
        } catch (DomainException $e) {
            $this->error($e->getMessage());
            foreach ((array) ($e->details()['fields'] ?? []) as $field => $message) {
                $this->line("  {$field}: {$message}");
            }

            return 1;
        }
    }
}
