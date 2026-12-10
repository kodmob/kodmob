<?php

namespace Tests\Feature;

use App\Core\Content\PageCache;
use App\Core\Exceptions\ValidationException;
use App\Core\Extensions\Extensions;
use App\Core\Extensions\ToolManifest;
use App\Core\ModuleState;
use App\Core\Settings\SettingsService;
use App\Core\Support\Paths;
use App\Modules\Content\Backup;
use App\Modules\Site\Legal\LegalPages;
use App\Modules\Site\Render\Router;
use App\Modules\Site\Render\SitePage;
use App\Modules\Site\SiteModule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Yasal belgeler (Modules\Site\Legal; docs/yasal-raporu.md): şablon Proje Ayarları › Yasal ve açık modüllerle çizilir,
 * modülü kapalı belge 404 ve listelerde yok, panelden dil başına özelleştirme ve şablona dönüş, yetki, yedek. Test
 * sitesinin belgeleri tests/fixtures/site/km-legal.json'da (sözcüklerden bağımsız kısa şablonlar).
 */
class LegalTest extends TestCase
{
    protected function tearDown(): void
    {
        if ($this->packages !== null) {
            File::deleteDirectory($this->packages);
            config(['kodmob.extensions_path' => null]);
            Extensions::forget();
        }
        parent::tearDown();
    }

    private ?string $packages = null;

    /** Kurulu paket: test paketi (merhaba) ve yasal klasörü (tests/fixtures/legal-package: belge + parçalar). */
    private function withLegalPackage(): void
    {
        $this->packages = sys_get_temp_dir().'/km-legal-'.uniqid('', true);
        File::copyDirectory(__DIR__.'/../fixtures/extensions/merhaba', $this->packages.'/merhaba');
        File::copyDirectory(__DIR__.'/../fixtures/legal-package', $this->packages.'/merhaba/legal');
        config(['kodmob.extensions_path' => $this->packages]);
        Extensions::forget();
    }

    private function render(string $path): array
    {
        $router = Router::load(Paths::siteRoot());
        $match = $router->match($path);

        return $match['kind'] === 'page' ? (new SitePage($router))->render($match, $path) : [0, ''];
    }

    private function legalSettings(): void
    {
        $s = SettingsService::instance();
        $s->set(SiteModule::LEGAL_NAME, 'Ayşe Yılmaz & Ortakları');
        $s->set(SiteModule::LEGAL_ADDRESS, 'Atatürk Cad. 1, Adana');
        $s->set(SiteModule::LEGAL_EMAIL, 'kvkk@ornek.test');
        $s->set(SiteModule::LEGAL_COURT, 'Adana');
        $s->set(SiteModule::LEGAL_KEP, 'ornek@hs01.kep.tr');
    }

    public function test_document_renders_from_template_with_settings_and_open_modules(): void
    {
        $this->legalSettings();

        [$status, $html] = $this->render('/yasal/gizlilik-politikasi/');
        $this->assertSame(200, $status);
        // Veri sorumlusu kutusu kaçışlı; ayarlar ve modüllerin verisi (Güvenlik 90 gün).
        $this->assertStringContainsString('<strong>Ayşe Yılmaz &amp; Ortakları</strong>', $html);
        $this->assertStringContainsString('KEP: ornek@hs01.kep.tr', $html);
        $this->assertStringContainsString('Güvenlik kayıtları 90 gün.', $html);
        $this->assertStringContainsString('Mahkeme: Adana', $html);
        // Başlıklara kimlik, içindekiler; şablondaki tablo kutusu iki kez sarılmaz; güncelleme tarihi dilin ay adıyla.
        $this->assertStringContainsString('<h2 id="veri-sorumlusu">Veri sorumlusu</h2>', $html);
        $this->assertStringContainsString('<li><a href="#ziyaret">Ziyaret</a></li>', $html);
        // Kurulu olmayan paketin (talepler) bölümü ve belgesi (bülten) yok.
        $this->assertStringNotContainsString('Bize yazdığınızda', $html);
        $this->assertStringNotContainsString('/yasal/bulten-aydinlatma-ve-onay/', $html);
        $this->assertSame(1, substr_count($html, 'table-wrap'));
        $this->assertStringContainsString('<time datetime="2026-10-21">21 Ekim 2026</time>', $html);
        // Yan menü: açık belgeler, açık olan işaretli.
        $this->assertStringContainsString('<a href="/yasal/gizlilik-politikasi/" aria-current="page">Gizlilik politikası</a>', $html);
        $this->assertStringNotContainsString('/yasal/mesafeli-satis-sozlesmesi/', $html);

        // Modülü kapalı belge 404; özet sayfası yalnızca açık belgeleri listeler.
        $this->assertSame(404, $this->render('/yasal/mesafeli-satis-sozlesmesi/')[0]);
        $this->assertSame(404, $this->render('/yasal/bulten-aydinlatma-ve-onay/')[0]);
        [$status, $hub] = $this->render('/yasal/');
        $this->assertSame(200, $status);
        $this->assertStringContainsString('data-legal="privacy"', $hub);
        $this->assertStringNotContainsString('data-legal="shopTerms"', $hub);

        // İngilizce şablon ve eksik bilgide o dilin uyarısı.
        SettingsService::instance()->set(SiteModule::LEGAL_NAME, '');
        PageCache::flush();
        [, $en] = $this->render('/en/legal/privacy-policy/');
        $this->assertStringContainsString('[Company name: Project Settings › Legal]', $en);
        $this->assertStringContainsString('Write to kvkk@ornek.test.', $en);
    }

    public function test_package_document_and_parts_join_without_a_build(): void
    {
        $this->legalSettings();
        $this->withLegalPackage();

        // Paketin belgesi derlemede yok: paketin legal/'ından, derlemenin yasal belge kabuğunda.
        [$status, $html] = $this->render('/yasal/merhaba-aydinlatma-metni/');
        $this->assertSame(200, $status);
        $this->assertStringContainsString('<h1>Merhaba aydınlatma metni</h1>', $html);
        $this->assertStringContainsString('<p class="lead">Merhaba formuna yazdığınızda verileriniz.</p>', $html);
        $this->assertMatchesRegularExpression('#<title>Merhaba aydınlatma metni[^<]*</title>#u', $html);
        $this->assertStringContainsString('<meta name="description" content="Merhaba formunda işlenen veriler.">', $html);
        $this->assertStringContainsString('<link rel="canonical" href="https://kodmob.test/yasal/merhaba-aydinlatma-metni/">', $html);
        $this->assertStringContainsString('<body data-route="merhabaNotice"', $html);
        $this->assertStringContainsString('<h2 id="merhaba-verileri">Merhaba verileri</h2>', $html);
        $this->assertStringContainsString('<a href="/yasal/gizlilik-politikasi/">Gizlilik politikası</a>', $html);
        $this->assertStringContainsString('<time datetime="2026-12-06">6 Aralık 2026</time>', $html);
        $this->assertStringContainsString('<a href="/yasal/merhaba-aydinlatma-metni/" aria-current="page">Merhaba aydınlatma metni</a>', $html);

        // Parçası genel belgenin yerine, belgesine bağlantısıyla; Mağaza kapalı: Mağaza'nın parçasındaki yere kattığı yok.
        [, $privacy] = $this->render('/yasal/gizlilik-politikasi/');
        $this->assertStringContainsString('<h2 id="merhaba-ile-yazdiginizda">Merhaba ile yazdığınızda</h2>', $privacy);
        $this->assertStringContainsString('<a href="/yasal/merhaba-aydinlatma-metni/">Ayrıntılar</a>', $privacy);
        $this->assertStringNotContainsString('Merhaba Öde', $privacy);
        $this->assertStringContainsString('data-legal="merhabaNotice"', $this->render('/yasal/')[1]);
        [, $sitemap] = (new SitePage(Router::load(Paths::siteRoot())))->render(['kind' => 'sitemap', 'part' => ''], '/sitemap.xml');
        $this->assertStringContainsString('<loc>https://kodmob.test/yasal/merhaba-aydinlatma-metni/</loc>', $sitemap);
        $item = collect($this->getJson('/v1/admin/legal', $this->admin())->assertOk()->json('items'))->firstWhere('name', 'merhabaNotice');
        $this->assertSame(['merhaba', 'Merhaba aydınlatma metni', '/yasal/merhaba-aydinlatma-metni/'], [$item['module'], $item['title'], $item['locales']['tr']['url']]);

        // Paket kapalı: belgesi 404, parçası ve bağlantısı yok.
        ModuleState::set('merhaba', false);
        PageCache::flush();
        $this->assertSame(404, $this->render('/yasal/merhaba-aydinlatma-metni/')[0]);
        [, $privacy] = $this->render('/yasal/gizlilik-politikasi/');
        $this->assertStringNotContainsString('Merhaba', $privacy);
    }

    public function test_package_with_a_broken_legal_folder_is_not_loaded(): void
    {
        $dir = sys_get_temp_dir().'/km-legal-bad-'.uniqid('', true).'/merhaba';
        File::copyDirectory(__DIR__.'/../fixtures/extensions/merhaba', $dir);
        File::copyDirectory(__DIR__.'/../fixtures/legal-package', $dir.'/legal');
        try {
            $this->assertSame('merhaba', ToolManifest::read($dir)->data['key']);
            foreach ([
                'privacy/sections.html' => 'parça <yer>.<dil>.html',
                'privacy/data.tr.html' => 'kapanmıyor',
                'merhabaNotice/doc.json' => 'paths',
            ] as $file => $problem) {
                $backup = is_file("{$dir}/legal/{$file}") ? (string) file_get_contents("{$dir}/legal/{$file}") : null;
                file_put_contents("{$dir}/legal/{$file}", match ($file) {
                    'privacy/data.tr.html' => '<tr>{{#modules.commerce}}<td>x</td></tr>',
                    'merhabaNotice/doc.json' => '{"group": "general", "order": 1, "updated": "2026-12-06", "paths": {"tr": "Büyük Harf"}, "title": {"tr": "X"}}',
                    default => '<p>x</p>',
                });
                try {
                    ToolManifest::read($dir);
                    $this->fail("bozuk yasal klasör okunmamalı: {$file}");
                } catch (ValidationException $e) {
                    $this->assertStringContainsString($problem, (string) $e->details()['fields']['legal']);
                }
                $backup === null ? unlink("{$dir}/legal/{$file}") : file_put_contents("{$dir}/legal/{$file}", $backup);
            }
        } finally {
            File::deleteDirectory(dirname($dir));
        }
    }

    public function test_panel_customizes_per_language_and_resets_to_the_template(): void
    {
        $h = $this->admin();
        $list = $this->getJson('/v1/admin/legal', $h)->assertOk()->json();
        $privacy = collect($list['items'])->firstWhere('name', 'privacy');
        $this->assertSame(['tr', 'en', 'de'], array_keys($privacy['locales']));
        $this->assertNull($privacy['locales']['de']['url']);
        $this->assertFalse($privacy['locales']['tr']['customized']);
        $this->assertSame('/yasal/gizlilik-politikasi/', $privacy['locales']['tr']['url']);
        $this->assertNull(collect($list['items'])->firstWhere('name', 'shopTerms'));
        $this->assertContains('Veri sorumlusu (unvan)', $list['missing']);
        $this->assertContains('Yetkili mahkeme', $list['missing']);

        $show = $this->getJson('/v1/admin/legal/privacy/tr', $h)->assertOk()->json();
        $this->assertFalse($show['customized']);
        $this->assertStringContainsString('<h2>Veri sorumlusu</h2>', $show['template']);
        $this->assertStringContainsString('[Unvan: Proje Ayarları › Yasal]', $show['template']);

        $this->putJson('/v1/admin/legal/privacy/tr', ['body' => '<h2>Bizim metnimiz</h2><p>Özel <script>alert(1)</script>metin</p><table><tr><td>1</td></tr></table>'], $h)
            ->assertOk()->assertJsonPath('customized', true);
        [, $html] = $this->render('/yasal/gizlilik-politikasi/');
        $this->assertStringContainsString('<h2 id="bizim-metnimiz">Bizim metnimiz</h2>', $html);
        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringContainsString('<div class="table-wrap"><table>', $html);
        // Diğer dil şablonda kalır.
        $this->assertStringContainsString('Data controller', $this->render('/en/legal/privacy-policy/')[1]);
        $this->assertSame(1, DB::table('events')->where('event_type', 'legal.customized')->count());

        // Yedek: özelleştirme taşınır.
        $backup = (new Backup)->export();
        $this->assertArrayHasKey('privacy|tr', (array) $backup['legal']);

        $this->putJson('/v1/admin/legal/privacy/tr', ['body' => '<p> </p>'], $h)->assertStatus(422);
        $this->deleteJson('/v1/admin/legal/privacy/tr', [], $h)->assertOk();
        $this->assertStringContainsString('<h2 id="veri-sorumlusu">', $this->render('/yasal/gizlilik-politikasi/')[1]);
        $this->assertSame(1, DB::table('events')->where('event_type', 'legal.reset')->count());

        // Yedekten geri gelir.
        $this->assertSame(1, LegalPages::import(json_decode(json_encode($backup['legal']), true)));
        $this->assertStringContainsString('Bizim metnimiz', $this->render('/yasal/gizlilik-politikasi/')[1]);

        // Bilinmeyen ya da modülü kapalı belge, yetkisiz kullanıcı.
        $this->getJson('/v1/admin/legal/yok/tr', $h)->assertNotFound();
        $this->putJson('/v1/admin/legal/shopTerms/tr', ['body' => '<p>x</p>'], $h)->assertNotFound();
        $this->getJson('/v1/admin/legal', $this->as('editor'))->assertForbidden();
    }
}
