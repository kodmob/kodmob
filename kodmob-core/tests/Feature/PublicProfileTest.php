<?php

namespace Tests\Feature;

use App\Core\Security\Roles;
use App\Core\Support\Paths;
use App\Modules\Account\PublicProfile;
use App\Modules\Auth\Models\User;
use App\Modules\Site\Render\Router;
use App\Modules\Site\Render\SitePage;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Herkese açık profil (6.0 aşama 3g5a, K59, K65; Modules\Account\PublicProfile, rota `profile`): Gizlilik ayarları,
 * sunucuda yazılan sayfa (<head>, noindex), bölümler, kapalı / pasif / yönetimdeki kişi, kısa kart, eski üye adının
 * yönlenmesi.
 */
class PublicProfileTest extends TestCase
{
    /** @return array{0:int,1:string,2:array<string,string>} durum, HTML, başlıklar */
    private function render(string $path): array
    {
        $router = Router::load(Paths::siteRoot());

        return (new SitePage($router))->render($router->match($path), $path) + [2 => []];
    }

    public function test_page_follows_privacy_and_never_shows_email(): void
    {
        $ayse = $this->as(Roles::MEMBER, 'ayse-tarla');
        User::query()->where('username', 'ayse-tarla')->update(['display_name' => 'Ayşe Yılmaz', 'phone' => '+905321112233']);
        $this->putJson('/v1/me/privacy', ['values' => ['about' => 'Organik çiftlik, Konya.']], $ayse)->assertOk();

        // Ad ve "Hakkında" sunucuda; telefon ve e-posta yok; bölümü olmayan profil arama motorlarına kapalı.
        [$status, $html] = $this->render('/uye/ayse-tarla/');
        $this->assertSame(200, $status);
        $this->assertStringContainsString('<title>Ayşe Yılmaz · Kodmob</title>', $html);
        $this->assertStringContainsString('x-text="$store.km.profile.name">Ayşe Yılmaz</h1>', $html);
        $this->assertStringContainsString('Organik çiftlik, Konya.', $html);
        $this->assertStringContainsString('<link rel="canonical" href="https://kodmob.test/uye/ayse-tarla/">', $html);
        $this->assertStringContainsString('noindex', $html);
        $this->assertStringNotContainsString('905321112233', $html);
        $this->assertStringNotContainsString('ayse-tarla@kodmob.test', $html);
        $this->assertStringNotContainsString('_head', $html, 'iç anahtarlar sayfa verisine girmez');

        // Telefon açılınca görünür; dil seçici profilin öbür dildeki adresine.
        $this->putJson('/v1/me/privacy', ['visible' => ['phone' => true]], $ayse)->assertOk();
        $data = $this->getJson('/v1/page-data?route=profile&locale=tr&slug=ayse-tarla')->assertOk()->json();
        $this->assertSame('+905321112233', $data['profile']['phone']);
        $this->assertArrayNotHasKey('email', $data['profile']);
        $this->assertSame([], $data['profileSections']);

        // Modülün bölümü: bölümü olan profil dizine açık; aranabilir değilse kapalı.
        PublicProfile::section('notes', 'Notları', fn (int $id, string $locale) => [['title' => 'İlk not', 'url' => '/not/1/', 'text' => 'Merhaba']]);
        [, $html] = $this->render('/uye/ayse-tarla/');
        $this->assertStringNotContainsString('noindex', $html);
        $this->assertStringContainsString('İlk not', $html);
        $this->putJson('/v1/me/privacy', ['searchable' => false], $ayse)->assertOk();
        $this->assertStringContainsString('noindex', $this->render('/uye/ayse-tarla/')[1]);

        // Kapalı profil, pasif hesap, olmayan ad: bulunamadı.
        $this->putJson('/v1/me/privacy', ['profile' => false], $ayse)->assertOk();
        $this->assertSame(404, $this->render('/uye/ayse-tarla/')[0]);
        $this->assertSame('', PublicProfile::cards([$this->userId('ayse-tarla')])[$this->userId('ayse-tarla')]['url'], 'kapalı profile bağlantı yok');
        $this->putJson('/v1/me/privacy', ['profile' => true], $ayse)->assertOk();
        $this->assertSame('/uye/ayse-tarla/', PublicProfile::cards([$this->userId('ayse-tarla')])[$this->userId('ayse-tarla')]['url']);
        User::query()->where('username', 'ayse-tarla')->update(['status' => User::PASSIVE]);
        $this->assertSame(404, $this->render('/uye/ayse-tarla/')[0]);
        $this->assertSame([], PublicProfile::cards([$this->userId('ayse-tarla')]));
        $this->assertSame(404, $this->render('/uye/olmayan-kisi/')[0]);
    }

    public function test_staff_profile_is_closed_until_opened(): void
    {
        $admin = $this->as(Roles::ADMIN, 'yonetici');
        $this->assertSame(404, $this->render('/uye/yonetici/')[0], 'kullanıcı adı giriş adıdır: yönetimdeki kişinin profili kapalı başlar');
        $this->getJson('/v1/me/privacy', $admin)->assertOk()->assertJsonPath('profile', false);
        $this->putJson('/v1/me/privacy', ['profile' => true], $admin)->assertOk();
        $this->assertSame(200, $this->render('/uye/yonetici/')[0]);
    }

    public function test_moved_members_old_username_redirects(): void
    {
        $this->as(Roles::MEMBER, 'ayse-tarla');
        $id = $this->userId('ayse-tarla');
        // Site üyeliğinin eski tabloları (6.0 boyunca salt okunur, K43): taşınırken adı değişen üye.
        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->string('username', 40)->nullable();
        });
        Schema::create('member_usernames', function (Blueprint $table) {
            $table->string('username', 40)->primary();
            $table->unsignedBigInteger('member_id');
        });
        DB::table('members')->insert(['id' => 11, 'username' => 'ayse-yilmaz']);
        DB::table('member_usernames')->insert(['username' => 'ayse-eski', 'member_id' => 11]);
        DB::table('member_moves')->insert(['member_id' => 11, 'user_id' => $id, 'how' => 'merged', 'created_at' => now()]);

        foreach (['/uye/ayse-yilmaz/', '/uye/ayse-eski/'] as $old) {
            [$status, , $headers] = $this->render($old);
            $this->assertSame([301, '/uye/ayse-tarla/'], [$status, $headers['Location'] ?? null], $old);
        }
        $this->assertSame(404, $this->render('/uye/baska-biri/')[0]);
    }
}
