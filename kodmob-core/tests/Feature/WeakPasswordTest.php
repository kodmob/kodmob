<?php

namespace Tests\Feature;

use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\PasswordPolicy;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Zayıf şifreye izin (Kullanıcılar › yeni / düzenle, `weak_password`; `kodmob:admin --zayif`): çoğunlukla çevrim dışı
 * kullanılan kurulumda yönetici kurallardan (sızıntı, yaygın şifre, harf + rakam, kullanıcı adı, en az uzunluk)
 * vazgeçebilir; yalnızca `PasswordPolicy::WEAK_MIN` karakter aranır. İşlem geçmişine "zayıf" diye yazılır.
 */
class WeakPasswordTest extends TestCase
{
    private function body(array $extra = []): array
    {
        return ['username' => 'ayse', 'email' => 'ayse@kodmob.test', 'display_name' => 'Ayşe', 'role' => 'editor'] + $extra;
    }

    public function test_admin_creates_user_with_weak_password_when_allowed(): void
    {
        $admin = $this->admin();
        // Kurallar açıkken yaygın şifre reddedilir.
        $this->postJson('/v1/users', $this->body(['password' => 'admin1234']), $admin)
            ->assertStatus(422)->assertJsonStructure(['details' => ['fields' => ['password']]]);
        // İzinle bile en az uzunluk var.
        $this->postJson('/v1/users', $this->body(['password' => '12', 'weak_password' => true]), $admin)
            ->assertStatus(422)->assertJsonPath('details.fields.password', 'Şifre en az '.PasswordPolicy::WEAK_MIN.' karakter olmalı.');

        $this->postJson('/v1/users', $this->body(['password' => 'admin1234', 'weak_password' => true]), $admin)->assertCreated();
        $this->postJson('/v1/auth/token', ['username' => 'ayse', 'password' => 'admin1234'])->assertOk();
    }

    public function test_weak_password_on_update_is_recorded(): void
    {
        $admin = $this->admin();
        $id = $this->postJson('/v1/users', $this->body(['password' => 'Editor-sifre-2026']), $admin)->assertCreated()->json('id');

        $this->putJson("/v1/users/{$id}", $this->body(['password' => 'ayse']), $admin)->assertStatus(422);
        $this->putJson("/v1/users/{$id}", $this->body(['password' => 'ayse', 'weak_password' => true]), $admin)->assertOk();
        $this->assertTrue(Hash::check('ayse', (string) User::query()->find($id)->password));

        $change = $this->getJson('/v1/history', $admin)->json('items.0');
        $this->assertStringContainsString('zayıf', json_encode($change, JSON_UNESCAPED_UNICODE));
    }

    public function test_options_tell_the_weak_minimum(): void
    {
        $this->getJson('/v1/users/options', $this->admin())->assertOk()->assertJsonPath('password_weak_min', PasswordPolicy::WEAK_MIN);
    }

    public function test_admin_command_accepts_weak_password_with_flag(): void
    {
        $this->artisan('kodmob:admin', ['username' => 'kasa', 'email' => 'kasa@kodmob.test', '--password' => 'kas1'])->assertExitCode(1);
        $this->artisan('kodmob:admin', ['username' => 'kasa', 'email' => 'kasa@kodmob.test', '--password' => 'kas1', '--zayif' => true])->assertExitCode(0);
        $this->assertTrue(Hash::check('kas1', (string) User::query()->where('username', 'kasa')->value('password')));
    }
}
