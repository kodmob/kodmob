<?php

namespace App\Modules\System\Console;

use App\Core\Support\PanelUrl;
use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\Handoff;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;

/**
 * Şifresiz giriş (yerel ve masaüstü kurulum): tek kullanımlık, kısa süreli geçiş anahtarıyla paneli tarayıcıda açar
 * (Auth\Services\Handoff; panel `?gecis=` ile oturum açar). Canlıda (APP_ENV=production) çalışmaz.
 *   php artisan kodmob:login              ilk etkin Sistem Yöneticisi (yoksa Yönetici), varsayılan tarayıcıda
 *   php artisan kodmob:login ayse --print    bağlantıyı yazar (tarayıcı açmaz)
 */
final class LoginCommand extends Command
{
    protected $signature = 'kodmob:login {username? : Yöneticinin kullanıcı adı (boşsa ilk etkin yönetici)} {--print : Bağlantıyı yaz, tarayıcıyı açma} {--ttl=120 : Bağlantının geçerlilik süresi (saniye)}';

    protected $description = 'Panele şifresiz giriş: tek kullanımlık bağlantıyla tarayıcıyı açar (yerel kurulum)';

    public function handle(): int
    {
        // Masaüstü kurulum (KODMOB_MASAUSTU=1, desktop/main.mjs) canlı ayarlarla çalışır ama bilgisayarın başındakinindir: açık.
        // Bayrak .env'de değil, masaüstünün süreç ortamında: ayar önbelleği olsa da env() okur (config'e yazılırsa önbellekte donardı).
        if (app()->environment('production') && (string) env('KODMOB_MASAUSTU') !== '1') { // @phpstan-ignore larastan.noEnvCallsOutsideOfConfig
            $this->error('Şifresiz giriş canlı kurulumda kapalı (APP_ENV=production).');

            return 1;
        }
        $username = (string) $this->argument('username');
        // Önce Sistem Yöneticisi (çekirdek ayarları onda), sonra Yönetici.
        $user = User::query()->whereIn('role', [User::DEVELOPER, User::ADMIN])->where('status', User::ACTIVE)
            ->when($username !== '', static fn ($q) => $q->where('username', $username))
            ->orderByRaw('case when role = ? then 0 else 1 end', [User::DEVELOPER])->orderBy('id')->first();
        if (! $user) {
            $this->error($username !== '' ? "Etkin yönetici bulunamadı: {$username}" : 'Etkin yönetici yok: php artisan kodmob:admin <kullanıcı> <e-posta>');

            return 1;
        }
        $ttl = max(10, min(900, (int) $this->option('ttl')));
        // 127.0.0.1 yerine localhost: aynı bilgisayar, ama geçiş anahtarı (passkey) yalnızca alan adında çalışır.
        $base = (string) preg_replace('#^(https?://)127\.0\.0\.1(?=[:/]|$)#', '${1}localhost', rtrim((string) config('app.url'), '/'));
        $url = $base.PanelUrl::base().'/?gecis='.Handoff::forUser($user, 'komut satırı', $ttl);
        if ($this->option('print')) {
            $this->line($url);

            return 0;
        }
        $open = match (PHP_OS_FAMILY) {
            'Windows' => ['cmd', '/c', 'start', '""', $url],
            'Darwin' => ['open', $url],
            default => ['xdg-open', $url],
        };
        $ok = Process::run($open)->successful();
        $this->info($ok
            ? "Panel tarayıcıda açılıyor: {$user->username} (bağlantı tek kullanımlık, {$ttl} sn geçerli)."
            : 'Tarayıcı açılamadı; bağlantı için: php artisan kodmob:login --print');

        return $ok ? 0 : 1;
    }
}
