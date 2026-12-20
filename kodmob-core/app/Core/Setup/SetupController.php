<?php

namespace App\Core\Setup;

use App\Core\Content\PageCache;
use App\Core\Exceptions\NotFoundException;
use App\Core\Http\UiLanguage;
use App\Core\Support\Clock;
use App\Core\Support\PanelUrl;
use App\Core\Support\Paths;
use App\Modules\Auth\Models\User;
use App\Modules\Content\Backup;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * SSH'sız paylaşımlı hosting için kurulum ekranı: /api/v1/setup?token=SETUP_TOKEN
 *
 * - Her açılışta sunucu denetlenir (DeployCheck::requirements) ve yüklemeden sonraki adımlar çalışır (Deploy::apply:
 *   tablolar, alt projeler, derlenen yapılandırmalar; yeni sürüm yüklendikten sonra da aynı adres açılır; SSH varsa
 *   `php artisan kodmob:deploy`).
 * - Henüz yönetici yoksa form: geliştirici (çekirdek ayarları onda), isteğe bağlı müşterinin Yönetici hesabı ve
 *   isteğe bağlı ilk içerik
 *   (pakette gelen storage/app/backups/ilk-icerik.json ve görselleri).
 * - Yönetici varsa yalnızca durum gösterilir; yönetici buradan eklenemez.
 * - Temiz kurulum (`action=clean`, onay için alan adı yazılır): önce bütün verinin anlık yedeği
 *   (storage/app/backups/, kişisel kayıtlar dahil), sonra veritabanı baştan kurulur (migrate:fresh), isteğe bağlı
 *   yüklenen görseller (public_html/media) silinir; ekran yeniden ilk kurulum formunu gösterir. `.env`, paketin
 *   içeriği (ilk-icerik.json) ve storage/'daki diğer dosyalar kalır; alt sitelerin verisi etkilenmez.
 * - Panel bağlantısı yönetimin köküdür (PanelUrl::base: /yonetim/ ya da /manage/), kurulumun açıldığı alan adında.
 *
 * Yalnızca `.env`'de SETUP_TOKEN (24+ karakter) doluysa açıktır; kurulumdan
 * sonra boşaltılması önerilir.
 */
final class SetupController
{
    public const SEED = 'ilk-icerik.json';

    /** Temiz kurulumdan önce alınan yedeğin nedeni (dosya adında). */
    public const CLEAN_SNAPSHOT = 'temiz-kurulum-oncesi';

    public function __invoke(Request $request): Response
    {
        $expected = (string) config('kodmob.setup_token');
        $given = (string) ($request->input('token') ?: $request->query('token', ''));
        if (strlen($expected) < 24 || ! hash_equals($expected, $given)) {
            // Yanlış jeton denemeleri sınırlı (veritabanı/önbellek kurulmadan da çalışsın: dosya).
            if (self::tooManyAttempts((string) $request->ip())) {
                return response('Çok fazla deneme. Bir saat sonra yeniden deneyin.', 429)->header('Content-Type', 'text/plain; charset=UTF-8');
            }
            throw NotFoundException::message('İstenen kayıt ya da adres bulunamadı.');
        }
        @set_time_limit(300);

        $checks = $this->checks();
        $migrated = null;
        $error = null;
        $sites = [];
        if (! array_filter($checks, static fn ($c) => ! $c['ok'] && $c['required'])) {
            try {
                // Tablolar, render.php'nin SEO ve dil yapılandırması; ana sitedeyken alt projeler de.
                ['main' => $migrated, 'sites' => $sites] = Deploy::apply();
            } catch (\Throwable $e) {
                Log::error('[Kodmob kurulum] migrate: '.$e->getMessage());
                $error = 'Tablolar oluşturulamadı: '.$e->getMessage();
            }
        }

        $cleaned = null;
        if ($request->isMethod('post') && $request->input('action') === 'clean' && $migrated !== null) {
            [$cleaned, $error] = $this->clean($request);
        }

        // Temiz kurulum yarıda kaldıysa tablolar eksik olabilir: o zaman form da temizlik de gösterilmez.
        try {
            $hasAdmin = $migrated !== null && User::query()->whereIn('role', [User::ADMIN, User::DEVELOPER])->exists();
            $hasContent = $migrated !== null && DB::table('contents')->exists();
        } catch (\Throwable) {
            $migrated = null;
            $hasAdmin = $hasContent = false;
        }
        $seed = Backup::dir().'/'.self::SEED;
        $canSeed = is_file($seed) && $migrated !== null && ! $hasContent;
        $result = null;

        if ($request->isMethod('post') && $request->input('action') !== 'clean' && $migrated !== null && ! $hasAdmin) {
            [$result, $error] = $this->install($request, $canSeed ? $seed : null);
            $hasAdmin = $result !== null;
        }

        return response()->view('setup', [
            'token' => $given,
            'checks' => $checks,
            'migrated' => $migrated,
            'sites' => $sites,
            'error' => $error,
            'hasAdmin' => $hasAdmin,
            'canSeed' => $canSeed && ! $hasAdmin,
            // Temiz kurulum: silinecek bir şey varsa (yönetici ya da içerik) ve kurulum az önce tamamlanmadıysa.
            'canClean' => $migrated !== null && $result === null && ($hasAdmin || $hasContent),
            'cleaned' => $cleaned,
            'seedFile' => is_file($seed),
            'host' => $request->getHost(),
            'result' => $result,
            'old' => $request->only(['username', 'email', 'display_name', 'manager_username', 'manager_email', 'manager_display_name']),
            // Yönetimin kökü (/yonetim/ ya da /manage/); bağlantı kökten göreli: kurulumun açıldığı alan adında kalır.
            'panelPath' => PanelUrl::base().'/',
        ])->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
    }

    /**
     * Temiz kurulum: yedek, veritabanı baştan, isteğe bağlı görseller. Onay alan adıyla; yedek alınamazsa hiçbir şey
     * silinmez.
     *
     * @return array{0:?array{snapshot:string,media:int},1:?string} [sonuç, hata]
     */
    private function clean(Request $request): array
    {
        $host = mb_strtolower($request->getHost());
        if (mb_strtolower(trim((string) $request->input('confirm'))) !== $host) {
            return [null, 'Temiz kurulum yapılmadı: onay için alan adını ('.$host.') aynen yazın.'];
        }
        try {
            $snapshot = (new Backup)->snapshot(self::CLEAN_SNAPSHOT);
        } catch (\Throwable $e) {
            Log::error('[Kodmob kurulum] temiz kurulum yedeği: '.$e->getMessage(), ['exception' => $e]);

            return [null, 'Yedek alınamadı, hiçbir şey silinmedi: '.$e->getMessage()];
        }
        try {
            self::freshDatabase();
            Deploy::apply();
            $media = $request->boolean('media') ? self::emptyMedia() : 0;
            PageCache::flush();
            Cache::flush();
        } catch (\Throwable $e) {
            Log::error('[Kodmob kurulum] temiz kurulum: '.$e->getMessage(), ['exception' => $e]);

            return [null, 'Temiz kurulum yarıda kaldı: '.$e->getMessage().' Yedek: storage/app/backups/'.$snapshot.' (panelden Ayarlar > Yedekleme ile geri yüklenir). Bu sayfayı yeniden açın.'];
        }
        Log::warning('[Kodmob kurulum] temiz kurulum yapıldı', ['snapshot' => $snapshot, 'media' => $media]);

        return [['snapshot' => $snapshot, 'media' => $media], null];
    }

    /**
     * Veritabanı baştan: bütün tablolar silinir, migration'lar yeniden çalışır (varsayılan kayıtlarıyla). Açık bir işlem
     * içindeyken (testler: RefreshDatabase) migrate:fresh çalışmaz (SQLite VACUUM); o zaman tablolar tek tek silinir.
     */
    private static function freshDatabase(): void
    {
        $db = DB::connection();
        if ($db->transactionLevel() === 0) {
            Artisan::call('migrate:fresh', ['--force' => true]);

            return;
        }
        $schema = Schema::connection($db->getName());
        $schema->withoutForeignKeyConstraints(static function () use ($schema) {
            foreach ($schema->getTableListing(schemaQualified: false) as $table) {
                $schema->drop($table);
            }
        });
        Artisan::call('migrate', ['--force' => true]);
    }

    /** Görsel klasörünün içini boşaltır (klasör ve gizli dosyaları kalır); silinen dosya sayısı. */
    private static function emptyMedia(): int
    {
        $root = Paths::mediaRoot();
        if (! is_dir($root)) {
            return 0;
        }
        $count = 0;
        foreach (File::allFiles($root) as $file) {
            if (! str_starts_with($file->getFilename(), '.') && @unlink($file->getPathname())) {
                $count++;
            }
        }
        foreach (File::directories($root) as $dir) {
            if (! File::allFiles($dir, true)) {
                File::deleteDirectory($dir);
            }
        }

        return $count;
    }

    /** @return array{0:?array,1:?string} [sonuç, hata] */
    private function install(Request $request, ?string $seed): array
    {
        $username = trim((string) $request->input('username'));
        $email = mb_strtolower(trim((string) $request->input('email')));
        $name = trim((string) $request->input('display_name')) ?: $username;
        $password = (string) $request->input('password');

        if ($hata = self::accountError($username, $email, $password, (string) $request->input('password_confirmation'))) {
            return [null, $hata];
        }

        // İsteğe bağlı: müşterinin Yönetici hesabı (çekirdek ayarları görmez; boşsa sonra panelden açılır).
        $manager = trim((string) $request->input('manager_username'));
        $managerEmail = mb_strtolower(trim((string) $request->input('manager_email')));
        if ($manager !== '') {
            $hata = self::accountError($manager, $managerEmail, (string) $request->input('manager_password'), (string) $request->input('manager_password_confirmation'));
            if ($hata === null && mb_strtolower($manager) === mb_strtolower($username)) {
                $hata = 'kullanıcı adı geliştiricininkinden farklı olmalı.';
            }
            if ($hata === null && $managerEmail === $email) {
                $hata = 'e-posta adresi geliştiricininkinden farklı olmalı.';
            }
            if ($hata !== null) {
                return [null, 'Müşterinin Yönetici hesabı: '.mb_strtolower(mb_substr($hata, 0, 1)).mb_substr($hata, 1)];
            }
        }

        $create = static fn (string $username, string $email, string $name, string $password, string $role) => User::query()->create([
            'username' => $username,
            'email' => $email,
            'display_name' => mb_substr($name, 0, 120),
            'password' => $password,
            'role' => $role,
            'status' => User::ACTIVE,
            'password_changed_at' => Clock::now(),
        ]);
        [$user, $managerUser] = DB::transaction(static fn () => [
            // Kurulumu yapan geliştiricidir: çekirdek ayarları onda.
            $create($username, $email, $name, $password, User::DEVELOPER),
            $manager !== '' ? $create($manager, $managerEmail, trim((string) $request->input('manager_display_name')) ?: $manager, (string) $request->input('manager_password'), User::ADMIN) : null,
        ]);
        $result = ['admin' => $user->username, 'manager' => $managerUser?->username, 'import' => null];

        if ($seed && $request->boolean('seed')) {
            Auth::setUser($user);
            try {
                $result['import'] = (new Backup)->import((array) json_decode((string) file_get_contents($seed), true));
            } catch (\Throwable $e) {
                Log::error('[Kodmob kurulum] ilk içerik: '.$e->getMessage(), ['exception' => $e]);

                return [$result, 'Yönetici oluşturuldu ama ilk içerik yüklenemedi: '.$e->getMessage().' Panelden Ayarlar > Yedekleme ile yeniden deneyebilirsiniz.'];
            }
        }

        return [$result, null];
    }

    /** Kurulum formundaki hesabın denetimi; hata yoksa null. */
    private static function accountError(string $username, string $email, string $password, string $confirmation): ?string
    {
        return match (true) {
            ! preg_match('/^[a-zA-Z0-9._-]{3,60}$/', $username) => 'Kullanıcı adı 3–60 karakter olmalı; harf, rakam, nokta, tire ve alt çizgi kullanılabilir.',
            ! filter_var($email, FILTER_VALIDATE_EMAIL) => 'Geçerli bir e-posta adresi yazın.',
            mb_strlen($password) < 10 => 'Şifre en az 10 karakter olmalı.',
            $password !== $confirmation => 'Şifreler aynı değil.',
            default => null,
        };
    }

    /** Yanlış jeton: IP (özeti) başına saatte en çok 20 deneme; dosyada tutulur. */
    private static function tooManyAttempts(string $ip): bool
    {
        $file = storage_path('framework/setup-attempts.json');
        $hour = date('YmdH');
        $key = substr(hash('sha256', $ip.config('app.key')), 0, 16);
        $data = is_file($file) ? (json_decode((string) @file_get_contents($file), true) ?: []) : [];
        $data = array_filter($data, static fn ($v) => ($v['h'] ?? '') === $hour);
        $count = (int) ($data[$key]['n'] ?? 0) + 1;
        $data[$key] = ['h' => $hour, 'n' => $count];
        @file_put_contents($file, json_encode($data), LOCK_EX);

        return $count > 20;
    }

    /** @return list<array{label:string,ok:bool,detail:string,required:bool}> sunucu denetimi (DeployCheck; ekranın biçimi) */
    private function checks(): array
    {
        return array_map(static fn (array $c) => [
            'label' => $c['label'],
            'ok' => in_array($c['level'], ['ok', 'info'], true),
            'detail' => $c['detail'].($c['fix'] !== '' ? ' — '.$c['fix'] : ''),
            'required' => $c['required'],
        ], UiLanguage::using('tr', static fn () => DeployCheck::requirements()));
    }
}
