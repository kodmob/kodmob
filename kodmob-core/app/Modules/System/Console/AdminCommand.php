<?php

namespace App\Modules\System\Console;

use App\Core\Support\Clock;
use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\PasswordPolicy;
use Illuminate\Console\Command;

final class AdminCommand extends Command
{
    protected $signature = 'kodmob:admin {username} {email} {--password=} {--name=} {--manager : Müşterinin Yönetici hesabı (çekirdek ayarları görmez); varsayılan Sistem Yöneticisi} {--weak : Zayıf şifreye izin (çevrim dışı kurulum): en az '.PasswordPolicy::WEAK_MIN.' karakter yeter}';

    protected $description = 'Sistem Yöneticisi (varsayılan) ya da --manager ile müşterinin Yönetici hesabını oluşturur, şifresini / e-postasını günceller';

    public function handle(): int
    {
        $username = (string) $this->argument('username');
        $email = (string) $this->argument('email');
        $min = $this->option('weak') ? PasswordPolicy::WEAK_MIN : 10;
        $password = (string) $this->option('password');
        if ($password === '') {
            $password = (string) $this->secret("Şifre (en az {$min} karakter)");
            // Windows'ta gizli giriş (hiddeninput.exe) konsol kod sayfasıyla okur: ş, ı, ğ gibi
            // harfler tarayıcının gönderdiğinden farklı kaydolur ve giriş "şifre hatalı" döner.
            if (DIRECTORY_SEPARATOR === '\\' && preg_match('/[^\x20-\x7E]/', $password)) {
                $this->error('Windows konsolunda Türkçe ya da özel harfler bozuluyor. Şifreyi yalnızca İngilizce harf, rakam ve işaretlerle yazın; isterseniz sonra panelde Profilim\'den değiştirin.');

                return 1;
            }
            if ($password !== (string) $this->secret('Şifre (tekrar)')) {
                $this->error('İki şifre aynı değil; hiçbir şey değişmedi.');

                return 1;
            }
        }
        if (mb_strlen($password) < $min) {
            $this->error("Şifre en az {$min} karakter olmalı.".($min > PasswordPolicy::WEAK_MIN ? ' Çevrim dışı kurulumda kısa şifre için --weak.' : ''));

            return 1;
        }
        $user = User::query()->where('username', $username)->first() ?? new User(['username' => $username]);
        $user->fill([
            'email' => mb_strtolower($email),
            'display_name' => (string) ($this->option('name') ?: $user->display_name ?: $username),
            'password' => $password,
            'role' => $this->option('manager') ? User::ADMIN : User::DEVELOPER,
            'status' => User::ACTIVE,
            'password_changed_at' => Clock::now(),
        ])->save();
        $rol = $this->option('manager') ? 'Yönetici' : 'Sistem Yöneticisi';
        $this->info($rol.($user->wasRecentlyCreated ? ' oluşturuldu: ' : ' güncellendi: ').$user->username);

        return 0;
    }
}
