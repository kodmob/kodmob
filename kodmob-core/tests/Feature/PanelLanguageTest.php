<?php

namespace Tests\Feature;

use App\Core\Http\MessageCatalog;
use App\Core\Http\Translatable;
use App\Core\Http\UiLanguage;
use App\Core\Mail\SiteMail;
use App\Core\Settings\SettingsService;
use App\Core\Setup\DeployCheck;
use App\Core\Sms\NetgsmGateway;
use App\Core\Support\Options;
use App\Modules\Notifications\NotificationService;
use App\Modules\System\HealthReport;
use App\Modules\System\PanelLanguage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Çok dilli panel: dışa aktar, doldur, içe aktar; kişinin dili; mesaj kodları ve katalog. */
class PanelLanguageTest extends TestCase
{
    public function test_export_fill_import_and_choose(): void
    {
        // Panelin kataloğu: test sitesinin derlemesinde (tests/fixtures/site/km-panel-strings.json).
        $admin = $this->admin();

        $export = $this->get('/v1/system/panel-languages/export?code=en&name=English', $admin)->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="frontend-lang.en.json"');
        $file = json_decode($export->getContent(), true);
        $this->assertSame(['kodmob-panel-lang/2', 'en', 'English'], [$file['format'], $file['language'], $file['name']]);
        // Arayüzün anahtarlı sözlüğü (6.0, K24): her anahtar Türkçesi ve İngilizcesiyle; çoğul biçim nesne.
        $this->assertSame(['pages.notifications', 'shell.notifications.title', 'shell.notifications.unread', 'ui.cancel', 'ui.save'], array_keys($file['strings']));
        $this->assertSame(['tr' => 'Kaydet', 'en' => 'Save', 'text' => ''], $file['strings']['ui.save']);
        $this->assertSame(['one' => '{count} unread', 'other' => '{count} unread'], $file['strings']['shell.notifications.unread']['en']);
        $code = MessageCatalog::code('Bu dil kurulu değil.');
        $this->assertSame('Bu dil kurulu değil.', $file['messages'][$code]['tr'], 'sunucu mesajları kodlarıyla');
        $this->get('/v1/system/panel-languages/export?code=tr', $admin)->assertStatus(422);

        // Doldurulan dosya içe aktarılır; boşlar atlanır.
        $file['strings']['ui.save']['text'] = 'Store';
        $file['strings']['shell.notifications.unread']['text'] = ['one' => '{count} new', 'other' => '{count} new'];
        $file['messages'][$code]['text'] = 'This language is not installed.';
        $path = tempnam(sys_get_temp_dir(), 'km').'.json';
        file_put_contents($path, json_encode($file));
        $this->post('/v1/system/panel-languages/import', ['file' => new UploadedFile($path, 'frontend-lang.en.json', 'application/json', null, true)], $admin)
            ->assertOk()->assertJsonPath('strings', 2)->assertJsonPath('messages', 1)->assertJsonPath('languages.0.code', 'en');

        // Kişi dili seçer; /me ve sözlük.
        $this->assertSame([['code' => 'tr', 'name' => 'Türkçe'], ['code' => 'en', 'name' => 'English']], $this->getJson('/v1/me', $admin)->json('panel_languages'));
        $this->putJson('/v1/me/panel-language', ['code' => 'en'], $admin)->assertOk();
        $this->assertSame('en', $this->getJson('/v1/me', $admin)->json('panel_language'));
        $dict = $this->getJson('/v1/panel-lang/en', $admin)->assertOk();
        $dict->assertJsonPath('strings.ui.save', 'Store')->assertJsonPath('strings.shell.notifications.unread.other', '{count} new')
            ->assertJsonPath("messages.{$code}", 'This language is not installed.');
        $this->putJson('/v1/me/panel-language', ['code' => 'xx'], $admin)->assertStatus(422)->assertJsonPath('details.codes.code', $code);

        // İngilizce çatıyla gelir (K24): içe aktarılan dosya kaldırılınca da seçili kalır. Kurulu olmayan dil seçilmişse
        // (içe aktarılan dil kaldırıldı) kişi yönetimin diline (sitenin varsayılanı, test sitesinde Türkçe) döner.
        $this->deleteJson('/v1/system/panel-languages/en', [], $admin)->assertOk()->assertJsonPath('languages', []);
        $this->assertSame('en', $this->getJson('/v1/me', $admin)->json('panel_language'));
        $this->putJson('/v1/me/panel-language', ['code' => 'tr'], $admin)->assertOk();
        $this->assertSame('tr', $this->getJson('/v1/me', $admin)->json('panel_language'));
    }

    public function test_old_format_files_and_stored_languages_are_keyed(): void
    {
        $admin = $this->admin();

        // 6.0 öncesinin dosyası (Türkçe metin → çeviri): metin sözlükteki anahtarlarına (aynı metnin hepsine) eşlenir.
        $path = tempnam(sys_get_temp_dir(), 'km').'.json';
        file_put_contents($path, json_encode(['format' => 'kodmob-panel-lang/1', 'language' => 'de', 'name' => 'Deutsch', 'strings' => ['Bildirimler' => 'Benachrichtigungen', 'Sözlükte yok' => 'Fehlt', 'Kaydet' => '']]));
        $this->post('/v1/system/panel-languages/import', ['file' => new UploadedFile($path, 'frontend-lang.de.json', 'application/json', null, true)], $admin)
            ->assertOk()->assertJsonPath('strings', 2);
        $this->getJson('/v1/panel-lang/de', $admin)->assertOk()
            ->assertJsonPath('strings.pages.notifications', 'Benachrichtigungen')->assertJsonPath('strings.shell.notifications.title', 'Benachrichtigungen');

        // Eski biçimde saklanmış dil okunurken bir kez dönüştürülür.
        Options::set(PanelLanguage::OPTION, ['fr' => ['name' => 'Français', 'strings' => ['Vazgeç' => 'Annuler'], 'messages' => []]]);
        $this->assertSame(['ui.cancel' => 'Annuler'], PanelLanguage::all()['fr']['strings']);
        $this->assertTrue(Options::get(PanelLanguage::OPTION)['fr']['keyed']);
    }

    public function test_english_is_built_in_and_default_follows_the_site(): void
    {
        $admin = $this->admin();
        $this->assertSame([['code' => 'tr', 'name' => 'Türkçe'], ['code' => 'en', 'name' => 'English']], $this->getJson('/v1/me', $admin)->json('panel_languages'));
        $this->assertSame('tr', $this->getJson('/v1/me', $admin)->json('panel_language'), 'Türkçe sitede Türkçe');
        $this->getJson('/v1/panel-lang/en', $admin)->assertOk()->assertJsonPath('code', 'en');
        $this->assertSame('tr', PanelLanguage::preferred('de'), 'kurulu olmayan dil');
        $this->assertSame('en', PanelLanguage::preferred('en'));
    }

    public function test_invalid_files_are_rejected(): void
    {
        $admin = $this->admin();
        foreach ([['format' => 'baska'], ['format' => 'kodmob-panel-lang/1', 'language' => 'tr', 'strings' => ['A' => 'B']], ['format' => 'kodmob-panel-lang/1', 'language' => 'en', 'strings' => ['Kaydet' => '']]] as $body) {
            $path = tempnam(sys_get_temp_dir(), 'km').'.json';
            file_put_contents($path, json_encode($body));
            $this->post('/v1/system/panel-languages/import', ['file' => new UploadedFile($path, 'x.json', 'application/json', null, true)], $admin)->assertStatus(422);
        }
        // Yalnızca ayar yetkisi olan yönetir; sözlüğü herkes okur.
        $this->getJson('/v1/system/panel-languages', $this->as('editor'))->assertForbidden();
    }

    public function test_errors_carry_message_codes_and_catalog_is_current(): void
    {
        $response = $this->putJson('/v1/me/panel-language', ['code' => 'xx'], $this->admin())->assertStatus(422);
        $this->assertSame(MessageCatalog::code('Bu dil kurulu değil.'), $response->json('message_code'));

        // Katalog projenin hazır rollere verdiği adları da taşır (komut config/project.php'yi okur; TestCase çatının
        // testlerinde onları boşaltır): beklenen katalog projenin gerçek adlarıyla.
        $project = config_path('project.php');
        config(['project.roles' => is_file($project) ? ((array) ((require $project)['roles'] ?? [])) : []]);
        $file = resource_path('messages.json');
        $expected = json_encode(MessageCatalog::framework(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
        $this->assertSame($expected, str_replace("\r\n", "\n", (string) file_get_contents($file)), 'Mesaj kataloğu güncel değil: php artisan kodmob:messages');
        $this->assertArrayHasKey(MessageCatalog::code('Bu dil kurulu değil.'), json_decode($expected, true));

        // Çatının her metninin İngilizcesi elle yazılır (K41): resources/messages.en.json'da, fazlası yok. Projenin kendi
        // metinleri (app/Project, projenin modülleri) sayılmaz: onlarınki app/Project/messages.en.json'da, isteğe bağlı.
        $english = json_decode((string) file_get_contents(resource_path('messages.en.json')), true);
        $codes = array_keys(MessageCatalog::core());
        $this->assertSame([], array_values(array_diff($codes, array_keys(array_filter($english, fn ($text) => is_string($text) && trim($text) !== '')))), 'İngilizcesi eksik metin: resources/messages.en.json');
        $this->assertSame([], array_values(array_diff(array_keys($english), $codes)), 'Çatının kataloğunda olmayan İngilizce metin');
        $this->assertSame([], array_values(array_diff($codes, array_keys(json_decode($expected, true)))), 'çatının metinleri katalogda');
    }

    public function test_server_messages_follow_the_request_language(): void
    {
        $admin = $this->admin();
        $text = 'Bu dil kurulu değil.';
        $code = MessageCatalog::code($text);

        // Dil gelmezse ya da kurulu değilse yönetimin dili (test sitesinde Türkçe). Tarayıcının dili (Accept-Language) okunmaz.
        foreach ([[], [UiLanguage::HEADER => 'de'], ['Accept-Language' => 'en-US,en;q=0.9']] as $lang) {
            $this->putJson('/v1/me/panel-language', ['code' => 'xx'], $admin + $lang)->assertStatus(422)
                ->assertJsonPath('message', $text)->assertJsonPath('details.fields.code', $text);
        }

        // İngilizce çatıyla gelir: mesaj ve alan hatası İngilizce, kodu aynı.
        $this->putJson('/v1/me/panel-language', ['code' => 'xx'], $admin + [UiLanguage::HEADER => 'en-GB'])->assertStatus(422)
            ->assertJsonPath('message', "This language isn't installed.")->assertJsonPath('details.fields.code', "This language isn't installed.")
            ->assertJsonPath('message_code', $code)->assertJsonPath('details.codes.code', $code);
        $this->getJson('/v1/me', [UiLanguage::HEADER => 'en'])->assertStatus(401)->assertJsonPath('message', 'Your session has ended. Please sign in again.');

        // İçe aktarılan dil: kendi çevirisi; çevirmediği mesaj İngilizce. Bölge eki (fr-CA) dile düşer.
        Options::set(UiLanguage::OPTION, ['fr' => ['name' => 'Français', 'strings' => [], 'messages' => [$code => "Cette langue n'est pas installée."]]]);
        $this->putJson('/v1/me/panel-language', ['code' => 'xx'], $admin + [UiLanguage::HEADER => 'fr-CA'])->assertStatus(422)
            ->assertJsonPath('message', "Cette langue n'est pas installée.")->assertJsonPath('details.fields.code', "Cette langue n'est pas installée.");
        $this->getJson('/v1/me', [UiLanguage::HEADER => 'fr'])->assertStatus(401)->assertJsonPath('message', 'Your session has ended. Please sign in again.');
        $this->assertSame(['fr', 'en', 'tr', 'tr'], [UiLanguage::detect('fr-CA'), UiLanguage::detect('EN-us'), UiLanguage::detect('de'), UiLanguage::detect('')]);
    }

    public function test_setting_texts_follow_the_request_language(): void
    {
        $admin = $this->admin();
        $find = fn (array $items, string $key) => collect($items)->firstWhere('key', $key);

        // Türkçe: tanımdaki gibi; grubun adı ekranda da aynı.
        $turkish = $this->getJson('/v1/settings', $admin)->assertOk()->json('items');
        $tr = $find($turkish, 'site.name');
        $this->assertSame(['Site adı', 'Kimlik', 'Kimlik'], [$tr['label'], $tr['group'], $tr['group_label']]);

        // İngilizce: ad, açıklama, birim, seçenekler ve grubun ekrandaki adı çevrilir; grup (ayarın yeri, sekmenin adresi) Türkçe kalır.
        $items = $this->getJson('/v1/settings', $admin + [UiLanguage::HEADER => 'en'])->assertOk()->json('items');
        $en = $find($items, 'site.name');
        $this->assertSame(['Site name', 'Kimlik', 'Identity'], [$en['label'], $en['group'], $en['group_label']]);
        $this->assertStringStartsWith('Used as the page title suffix', $en['help']);
        $this->assertSame('hours', $find($items, 'site.hours_start')['unit']);
        $this->assertSame(['off' => 'Off', 'admins' => 'For administrators', 'manage' => 'For everyone who manages', 'all' => 'For everyone (members included)'], (array) $find($items, 'security.require_2fa')['options']);
        // Her ayarın adı ve açıklaması İngilizce kataloğundan: çatınınki eksiksiz; projenin ve paketin İngilizcesi isteğe
        // bağlı, eksik olan Türkçe kalır.
        $english = MessageCatalog::english();
        $core = MessageCatalog::core();
        $want = static fn (string $text) => $text === '' ? '' : ($english[MessageCatalog::code($text)] ?? (isset($core[MessageCatalog::code($text)]) ? null : $text));
        foreach ($turkish as $item) {
            $this->assertSame([$want($item['label']), $want($item['help'])], [$find($items, $item['key'])['label'], $find($items, $item['key'])['help']], $item['key']);
        }
    }

    public function test_roles_and_capabilities_follow_the_request_language(): void
    {
        $admin = $this->admin();
        $en = $admin + [UiLanguage::HEADER => 'en'];
        $english = MessageCatalog::english();

        // Hazır rolün adı ve açıklaması, yetkilerin adı ve grubu: Türkçede tanımdaki gibi, İngilizcede çevrilir.
        $tr = $this->getJson('/v1/roles', $admin)->assertOk();
        $this->assertSame('Editör', collect($tr->json('roles'))->firstWhere('slug', 'editor')['label']);
        $roles = $this->getJson('/v1/roles', $en)->assertOk();
        $editor = collect($roles->json('roles'))->firstWhere('slug', 'editor');
        $this->assertSame(['Editor', 'Everyone\'s projects, services, references and blog posts; images, page builder, SEO and languages; sees requests.'], [$editor['label'], $editor['description']]);
        $this->assertSame(['General', 'Content', 'Site', 'Management'], array_slice(array_column($roles->json('capabilities'), 'label'), 0, 4));
        $core = MessageCatalog::core();
        foreach ($tr->json('capabilities') as $i => $group) {
            foreach ($group['items'] as $j => $item) {
                // Projenin içerik türünün yetkisi (adı türden birleşir: "Portföyü ekleme ve düzenleme") Türkçe kalır.
                if (! isset($core[MessageCatalog::code($item['label'])]) && str_ends_with($item['label'], ' ekleme ve düzenleme')) {
                    $this->assertSame($item['label'], $roles->json("capabilities.{$i}.items.{$j}.label"));

                    continue;
                }
                // Çatının yetkisi İngilizce; projenin ve paketin yetkisinin İngilizcesi isteğe bağlı (eksikse Türkçe kalır).
                $code = MessageCatalog::code($item['label']);
                $this->assertSame($english[$code] ?? (isset($core[$code]) ? 'çevirisi yok: '.$item['label'] : $item['label']), $roles->json("capabilities.{$i}.items.{$j}.label"), $item['key']);
            }
        }

        // Kişinin verdiği ad olduğu gibi; çeviri kayda yazılmaz (İngilizce panelde yetki değişse de rolün adı Türkçe kalır).
        $this->postJson('/v1/roles', ['label' => 'Muhasebe', 'description' => 'Faturalar'], $en)->assertCreated()->assertJsonPath('label', 'Muhasebe');
        $this->putJson('/v1/roles/editor/caps', ['caps' => ['km_access_panel']], $en)->assertOk()->assertJsonPath('label', 'Editor');
        $this->assertSame('Editör', collect($this->getJson('/v1/roles', $admin)->json('roles'))->firstWhere('slug', 'editor')['label']);

        // Profilim ve kullanıcı formu.
        $this->assertSame('System administrator', $this->getJson('/v1/me', $en)->json('role.label'));
        $options = $this->getJson('/v1/users/options', $en)->assertOk();
        $this->assertSame(['Active', 'Inactive', 'Awaiting approval'], array_column($options->json('statuses'), 'label'));
        $this->assertContains('Author', array_column($options->json('roles'), 'label'));
    }

    public function test_history_follows_the_request_language(): void
    {
        $admin = $this->admin();
        $en = $admin + [UiLanguage::HEADER => 'en'];
        $this->postJson('/v1/admin/content/projects', ['status' => 'publish', 'i18n' => ['tr' => ['title' => 'Tarla Takip']]], $admin)->assertCreated();
        $this->putJson('/v1/admin/site-pages/blog', ['active' => false], $admin)->assertOk();

        // Kayıt Türkçe tutulur; başlık, ayrıntı ve sekme okunurken isteğin dilinde.
        $row = static fn ($r, int $i) => [$r->json("items.$i.title"), $r->json("items.$i.text"), $r->json("items.$i.group_label")];
        $tr = $this->getJson('/v1/history', $admin)->assertOk();
        $this->assertSame(['Sayfa açıldı ya da kapatıldı', 'Kapatıldı (sitede 404)', 'Site'], $row($tr, 0));
        $this->assertSame(['Proje eklendi', 'Durum: yayında', 'İçerik'], $row($tr, 1));
        $list = $this->getJson('/v1/history', $en)->assertOk();
        $this->assertSame(['Page opened or closed', 'Closed (404 on the site)', 'Site'], $row($list, 0));
        $this->assertSame(['Project added', 'Status: live', 'Content'], $row($list, 1));
        $groups = array_column($this->getJson('/v1/history/options', $en)->assertOk()->json('groups'), 'label');
        $this->assertContains('Security', $groups);
        $this->assertContains('Other', $groups);

        // Değişkenli metin: şablon çevrilir, değer yerine yazılır; çoğul sayıya göre (Türkçede tek biçim).
        $this->assertSame('3 kayıt', MessageCatalog::format('{count} kayıt', ['count' => 3], 'tr'));
        $this->assertSame(['1 record', '3 records'], [
            MessageCatalog::format('{count} kayıt', ['count' => 1], 'en'),
            MessageCatalog::format('{count} kayıt', ['count' => 3], 'en'),
        ]);
        $this->assertSame('Ayşe, Mehmet and 2 more', MessageCatalog::format('{names} ve {count} kişi daha', ['names' => 'Ayşe, Mehmet', 'count' => 2], 'en'));
        $this->assertSame('Status: draft', MessageCatalog::format('Durum: {status}', ['status' => MessageCatalog::text('taslak', 'en')], 'en'));
        // Sayı biçimlenmiş gelebilir: çoğul rakamlardan seçilir.
        $this->assertSame(['1 page', '1.234 pages'], [
            MessageCatalog::format('{count} sayfa', ['count' => '1'], 'en'),
            MessageCatalog::format('{count} sayfa', ['count' => '1.234'], 'en'),
        ]);
    }

    public function test_overview_cards_and_type_names_follow_the_request_language(): void
    {
        $admin = $this->admin();
        $en = $admin + [UiLanguage::HEADER => 'en'];
        $this->postJson('/v1/admin/content/pages', ['status' => 'publish', 'i18n' => ['tr' => ['title' => 'Hakkımızda']]], $admin)->assertCreated();

        $tr = array_column($this->getJson('/v1/admin/dashboard?surface=app', $admin)->assertOk()->json('widgets'), null, 'key');
        $this->assertSame(['Son değişenler', 'Tümü'], [$tr['recent']['label'], $tr['activity']['link']['label']]);
        $cards = array_column($this->getJson('/v1/admin/dashboard?surface=app', $en)->assertOk()->json('widgets'), null, 'key');
        $this->assertSame(['Recently changed', 'The most recently edited records.', 'All'], [$cards['recent']['label'], $cards['recent']['description'], $cards['activity']['link']['label']]);
        $this->assertSame(['Live', 'Draft', 'In review', 'Archived'], array_column($cards['content-status']['data']['chart']['items'], 'label'));
        $this->assertSame('Block page', collect($cards['recent']['data']['items'])->firstWhere('title', 'Hakkımızda')['meta']);
        $pages = collect($cards['content']['data']['items'])->firstWhere('type', 'pages');
        $this->assertSame('Block pages', $pages['label']);
        $this->assertMatchesRegularExpression('/^\d+ live/', $pages['sub']);
        $this->assertSame('You have no unread notifications.', $cards['notifications']['data']['empty']);
        $steps = array_column($this->getJson('/v1/admin/overview', $en)->assertOk()->json('steps'), null, 'key');
        $this->assertSame(['Identity and logo', 'Site name, logo and main colour: shown on the site and in emails.'], [$steps['identity']['label'], $steps['identity']['hint']]);
        $this->assertSame('Kimlik ve logo', collect($this->getJson('/v1/admin/overview', $admin)->json('steps'))->firstWhere('key', 'identity')['label']);

        // Türün adı geçen hata da: tür adı ve şablon ayrı çevrilir.
        $this->getJson('/v1/admin/content/pages/999999', $en)->assertNotFound()->assertJsonPath('message', 'Block page not found. It may have been deleted.');
        $this->getJson('/v1/admin/content/pages/999999', $admin)->assertNotFound()->assertJsonPath('message', 'Blok sayfası bulunamadı. Silinmiş olabilir.');
    }

    public function test_block_library_follows_the_request_language(): void
    {
        // Katalog ön yüzün blok tanımlarını ve şablonlardaki bölge adlarını tarar (kodmob-frontend).
        $core = MessageCatalog::core();
        foreach (['Güven rozetleri', 'Kayan etiketler', 'Ana sayfa bölümleri', 'Bütün sayfalar', 'üstte', 'Bölümler'] as $text) {
            $this->assertArrayHasKey(MessageCatalog::code($text), $core, $text);
        }

        $admin = $this->admin();
        $en = $this->getJson('/v1/admin/layouts', $admin + [UiLanguage::HEADER => 'en'])->assertOk();
        $this->assertSame(['Sections', 'Animation'], [$en->json('categories.section'), $en->json('categories.animation')]);
        $this->assertSame(['Home page sections', 'All pages · bottom', 'This page · bottom', 'Page content'], [
            $en->json('zones')['home.main']['label'], $en->json('zones')['site.bottom']['label'], $en->json('zones')['post.bottom']['label'], $en->json('zones')['page.main']['label'],
        ]);
        $note = $en->json('blocks.note');
        $this->assertSame(['Text', 'Link'], [$note['fields'][0]['label'], $note['fields'][1]['label']]);
        // Seçeneklerin değeri aynı, adı çevrilir; katalogda olmayan (test bloğunun adı) Türkçe kalır.
        $this->assertSame(['plain' => 'Plain', 'loud' => 'Belirgin'], $note['fields'][2]['options']);
        $this->assertSame('Not', $note['label']);
        $this->assertSame('Sections', $this->getJson('/v1/admin/blocks', $admin + [UiLanguage::HEADER => 'en'])->json('categories.section'));

        $tr = $this->getJson('/v1/admin/layouts', $admin)->assertOk();
        $this->assertSame(['Bölümler', 'Bütün sayfalar · altta', 'Sade'], [$tr->json('categories.section'), $tr->json('zones')['site.bottom']['label'], $tr->json('blocks.note.fields.2.options.plain')]);
    }

    public function test_page_and_legal_document_names_follow_the_panel_language(): void
    {
        $admin = $this->admin();
        $en = $admin + [UiLanguage::HEADER => 'en'];
        $names = fn (array $h) => array_column($this->getJson('/v1/admin/layouts', $h)->assertOk()->json('pages'), 'label', 'name');
        // Derleme sayfanın her dildeki adını yazar; kayıt sayfasının eki ve blok sayfası sunucudan.
        $this->assertSame(['Ana Sayfa', 'Blog · kayıt sayfası', 'Blok sayfası'], [$names($admin)['home'], $names($admin)['post'], $names($admin)['page']]);
        $this->assertSame(['Home', 'Blog · record page', 'Block page'], [$names($en)['home'], $names($en)['post'], $names($en)['page']]);
        // Adları dillere göre yazılmamış (eski derleme) sayfa: adın parçaları katalogdan.
        $this->assertSame('Sayfa bulunamadı', $names($en)['notFound']);

        $legal = fn (array $h) => collect($this->getJson('/v1/admin/legal', $h)->assertOk()->json('items'))->firstWhere('name', 'privacy');
        $this->assertSame(['Gizlilik politikası', 'Genel'], [$legal($admin)['title'], $legal($admin)['groupLabel']]);
        $this->assertSame(['Privacy policy', 'General'], [$legal($en)['title'], $legal($en)['groupLabel']]);
    }

    public function test_messages_with_values_follow_the_request_language(): void
    {
        $admin = $this->admin();
        $values = ['values' => ['security.refresh_ttl_days' => 999, 'security.login_max_attempts' => 'abc']];
        // Ayarın adı ve birimi de çevrilir; değer yerine yazılır.
        $en = $this->putJson('/v1/settings', $values, $admin + [UiLanguage::HEADER => 'en'])->assertOk()->json('errors');
        $this->assertSame([
            MessageCatalog::text('Oturum süresi', 'en').' must be at most 365 '.MessageCatalog::text('gün', 'en').'.',
            MessageCatalog::text('Hatalı giriş hakkı', 'en').': must be a whole number.',
        ], [$en['security.refresh_ttl_days'], $en['security.login_max_attempts']]);
        $tr = $this->putJson('/v1/settings', $values, $admin)->assertOk()->json('errors');
        $this->assertSame(['Oturum süresi en fazla 365 gün olmalı.', 'Hatalı giriş hakkı: tam sayı olmalı.'], [$tr['security.refresh_ttl_days'], $tr['security.login_max_attempts']]);

        // Rolün ve Araç Pazarı'nın mesajları; alanın hazır mesajları da katalogda.
        $this->putJson('/v1/system/tools/blog', ['enabled' => false], $admin + [UiLanguage::HEADER => 'en'])->assertStatus(422)
            ->assertJsonPath('message', "Blog is a core part: it is always on in the project (the framework's from the profile, a package's from its installation).");
        $this->putJson('/v1/system/tools/blog', ['enabled' => false], $admin)->assertStatus(422)->assertJsonPath('message', 'Blog temel bir yapı: projede hep açıktır (çatınınki profilden, paketinki kurulumla gelir).');
        $this->assertSame(['This field is required.', 'Invalid choice.'], [MessageCatalog::text('Bu alan gerekli.', 'en'), MessageCatalog::text('Geçersiz seçim.', 'en')]);
        // Sayı ya da ad geçen hata (6.0, K41): kalıp isteğin dilinde, değer yerine yazılır.
        $this->postJson('/v1/settings/defaults', ['keys' => ['yok.boyle']], $admin + [UiLanguage::HEADER => 'en'])->assertStatus(422)
            ->assertJsonPath('details.fields.keys', 'Undefined setting: yok.boyle');
        $this->assertSame(
            ['Too many failed attempts. Try again in 1 minute.', 'Too many failed attempts. Try again in 5 minutes.'],
            [MessageCatalog::format('Çok fazla hatalı deneme. {count} dakika sonra tekrar deneyin.', ['count' => 1], 'en'), MessageCatalog::format('Çok fazla hatalı deneme. {count} dakika sonra tekrar deneyin.', ['count' => 5], 'en')],
        );
        $this->assertSame('NetGSM: Job not found. (code 60)', UiLanguage::using('en', static fn () => MessageCatalog::format('NetGSM: {error} (kod {code})', ['error' => MessageCatalog::text(NetgsmGateway::ERRORS['60']), 'code' => '60'])));
        $this->assertSame('There are 2 users in this role. Give the users another role first.', MessageCatalog::format('Bu rolde {count} kullanıcı var. Önce kullanıcılara başka rol verin.', ['count' => 2], 'en'));
    }

    public function test_editor_fields_follow_the_request_language(): void
    {
        $admin = $this->admin();
        $en = $admin + [UiLanguage::HEADER => 'en'];

        // Alanın adı, yardımı ve bölümü çevrilir; bölüm anahtarı Türkçe kalır (ön yüz yan sütunu ondan dizer).
        $fields = collect($this->getJson('/v1/admin/schema/projects', $en)->assertOk()->json('shared'))->keyBy('name');
        $this->assertSame(['Cover image', 'Images', 'Görseller'], [$fields['cover']['label'], $fields['cover']['section'], $fields['cover']['sectionKey']]);
        $tr = collect($this->getJson('/v1/admin/schema/projects', $admin)->assertOk()->json('shared'))->keyBy('name');
        $this->assertSame(['Kapak görseli', 'Görseller', 'Görseller'], [$tr['cover']['label'], $tr['cover']['section'], $tr['cover']['sectionKey']]);
        $post = collect($this->getJson('/v1/admin/schema/posts', $en)->assertOk()->json('shared'))->keyBy('name');
        $this->assertSame(['Summary', 'Shown on the card, in search and in the share preview. Generated from the beginning of the post if empty.'], [$post['excerpt']['label'], $post['excerpt']['help']]);

        // Zorunlu alanın mesajı: kalıp çevrilir, projenin alan adı (İngilizcesi projenin dosyasında yoksa) olduğu gibi.
        $this->postJson('/v1/admin/content/references', ['status' => 'publish', 'name' => ''], $en)->assertStatus(422)
            ->assertJsonPath('details.fields.name', 'Müşteri adı is required.');
    }

    public function test_sms_security_and_sign_in_texts_follow_the_request_language(): void
    {
        $admin = $this->admin();
        $en = $admin + [UiLanguage::HEADER => 'en'];

        // SMS sağlayıcısının adı, alanları ve seçenekleri; zorunlu alanın mesajı.
        $netgsm = $this->getJson('/v1/system/sms', $en)->assertOk()->json('providers.0');
        $fields = collect($netgsm['fields'])->keyBy('key');
        $this->assertSame(['NetGSM', 'Username', 'Message type (IYS)', 'Informational (no IYS check)'], [$netgsm['label'], $fields['username']['label'], $fields['iys_filter']['label'], $fields['iys_filter']['options']['0']]);
        $log = collect($this->getJson('/v1/system/sms', $en)->json('providers'))->firstWhere('key', 'log');
        $this->assertSame("Don't send, write to the log (test)", $log['label']);
        $this->putJson('/v1/system/sms', ['provider' => 'netgsm', 'values' => ['netgsm' => ['username' => '']]], $en)->assertStatus(422)
            ->assertJsonPath('details.fields', fn ($f) => $f['netgsm.username'] === 'Enter the NetGSM username (subscriber number or sub-user).');

        // Güvenlik kaydının türleri.
        $types = collect($this->getJson('/v1/security', $en)->assertOk()->json('types'))->keyBy('value');
        $this->assertSame('Failed sign-in', $types['login_failed']['label']);

        // Girişin yanıt mesajı.
        $this->postJson('/v1/auth/token/revoke', [], $en)->assertOk()->assertJsonPath('message', 'Signed out.');
    }

    public function test_module_names_follow_the_request_language(): void
    {
        $admin = $this->admin();
        $tools = fn (array $h) => collect($this->getJson('/v1/system/tools', $h)->assertOk()->json('items'))->keyBy('key');
        $en = $tools($admin + [UiLanguage::HEADER => 'en']);
        $this->assertSame(['Blog', 'Posts, categories, RSS; their translations and SEO.', 'SMS with NetGSM: settings, test, SMS to users.'], [$en['blog']['label'], $en['blog']['description'], $en['sms']['description']]);
        $tr = $tools($admin);
        $this->assertSame("Yazılar, kategoriler, RSS; çevirileri ve SEO'su.", $tr['blog']['description']);
        $this->assertSame($tr->keys()->all(), $en->keys()->all());
    }

    public function test_notifications_follow_the_readers_language(): void
    {
        $admin = $this->admin();
        $id = $this->userId('yonetici');
        $service = new NotificationService;
        $service->create($id, 'seo.broken_link', Translatable::of('{count} kırık iç bağlantı', ['count' => 3]),
            Translatable::of('Sitenin kendi sayfalarından gelen ziyaretçi 404 aldı: {paths}', ['paths' => '/a/, /b/']), '', 'warning', ['paths' => ['/a/', '/b/']]);
        $service->create($id, 'brief.received', 'Yeni talep: Ayşe');

        // Sütunlarda Türkçesi; okuyan kendi dilinde görür, düz metin olduğu gibi kalır.
        $this->assertSame('3 kırık iç bağlantı', DB::table('notifications')->where('type', 'seo.broken_link')->value('title'));
        $read = fn (array $h) => collect($this->getJson('/v1/notifications', $h)->assertOk()->json('items'))->keyBy('type');
        $en = $read($admin + [UiLanguage::HEADER => 'en']);
        $this->assertSame(['3 broken internal links', 'Visitors coming from the site\'s own pages got a 404: /a/, /b/'], [$en['seo.broken_link']['title'], $en['seo.broken_link']['message']]);
        $this->assertSame(['paths' => ['/a/', '/b/']], $en['seo.broken_link']['data'], 'kalıp verinin içinde görünmez');
        $this->assertSame('Yeni talep: Ayşe', $en['brief.received']['title']);
        $this->assertSame('3 kırık iç bağlantı', $read($admin)['seo.broken_link']['title']);

        // Bildirimler sayfasının tür süzgeci de.
        $kinds = array_column($this->getJson('/v1/notifications?counts=1', $admin + [UiLanguage::HEADER => 'en'])->assertOk()->json('kinds'), 'label', 'key');
        $this->assertSame(['seo' => 'SEO', 'brief' => 'Requests'], [...array_intersect_key($kinds, ['seo' => 1]), ...array_intersect_key($kinds, ['brief' => 1])]);
    }

    public function test_emails_go_out_in_the_recipients_panel_language(): void
    {
        Mail::fake();
        $admin = $this->admin();
        $id = $this->userId('yonetici');

        // Sağlık raporu: adres bir kullanıcınınsa onun panel dili, değilse yönetimin dili (isteğin dili değil).
        SettingsService::instance()->set(HealthReport::TO, 'servis@ornek.com');
        $this->postJson('/v1/system/health/report', [], $admin + [UiLanguage::HEADER => 'en'])->assertOk();
        Mail::assertSent(SiteMail::class, static fn (SiteMail $m) => $m->mailLocale === 'tr' && str_contains(implode("\n", $m->lines), 'Tablo güncellemeleri: Güncel'));

        DB::table('users')->where('id', $id)->update(['preferences' => json_encode([UiLanguage::PREFERENCE => 'en'])]);
        $this->assertSame(['en', 'en', 'tr', 'tr'], [UiLanguage::of($id), UiLanguage::ofEmail('yonetici@kodmob.test'), UiLanguage::ofEmail('servis@ornek.com'), UiLanguage::of(null)]);
        SettingsService::instance()->set(HealthReport::TO, 'yonetici@kodmob.test');
        $this->postJson('/v1/system/health/report', [], $admin)->assertOk();
        Mail::assertSent(SiteMail::class, static fn (SiteMail $m) => $m->mailLocale === 'en' && str_starts_with($m->subjectLine, 'System health · ')
            && str_contains(implode("\n", $m->lines), 'Table updates: Up to date') && isset($m->facts['Version']));

        // Şifre yenileme: kişinin dilinde, isteğin dili ne olursa olsun.
        $this->postJson('/v1/auth/forgot', ['login' => 'yonetici'])->assertOk();
        Mail::assertSent(SiteMail::class, static fn (SiteMail $m) => $m->subjectLine === 'Reset your password' && $m->mailLocale === 'en'
            && str_starts_with($m->lines[0], 'Hello ') && str_contains($m->lines[1], 'valid for 30 minutes') && $m->action['label'] === 'Set a new password');

        // Deneme e-postası: deneyen kişinin panel dilinde.
        $this->postJson('/v1/system/mail/test', ['to' => 'deneme@kodmob.test'], $admin + [UiLanguage::HEADER => 'en'])->assertOk();
        Mail::assertSent(SiteMail::class, static fn (SiteMail $m) => str_starts_with($m->subjectLine, 'Test email · ') && isset($m->facts['Method']));
        $this->postJson('/v1/system/mail/test', ['to' => 'deneme@kodmob.test'], $admin)->assertOk();
        Mail::assertSent(SiteMail::class, static fn (SiteMail $m) => str_starts_with($m->subjectLine, 'Deneme e-postası · ') && isset($m->facts['Yöntem']));
    }

    public function test_health_cards_follow_the_request_language(): void
    {
        $admin = $this->admin();
        $en = $admin + [UiLanguage::HEADER => 'en'];

        $tr = collect($this->getJson('/v1/system/health', $admin)->assertOk()->json('sections'))->keyBy('key');
        $this->assertSame(['Sunucu', 'Veritabanı', 'Yedekleme'], [$tr['server']['title'], $tr['database']['title'], $tr['backup']['title']]);
        $this->assertContains(['label' => 'Tablo güncellemeleri', 'value' => 'Güncel'], $tr['database']['rows']);

        $cards = collect($this->getJson('/v1/system/health', $en)->assertOk()->json('sections'))->keyBy('key');
        $this->assertSame(['Server', 'Speed', 'Database', 'Storage', 'Background', 'Setup', 'Backup', 'Security'], [
            $cards['server']['title'], $cards['speed']['title'], $cards['database']['title'], $cards['storage']['title'],
            $cards['background']['title'], $cards['deploy']['title'], $cards['backup']['title'], $cards['security']['title'],
        ]);
        $this->assertContains(['label' => 'Table updates', 'value' => 'Up to date'], $cards['database']['rows']);
        $this->assertSame('Largest tables', $cards['database']['list']['title']);
        $this->assertContains('Automatic backup is off.', array_column($cards['backup']['flags'], 'text'));
        $this->assertSame('Backup', $cards['backup']['link']['label']);
        $this->assertMatchesRegularExpression('/^\d+ (image|images) · \d+ PDFs? · \d+ other$/', collect($cards['storage']['rows'])->firstWhere('label', 'Types')['value']);

        // Güvenlik denetimi (Güvenlik ekranı ve kart) ve kurulum denetimi de; komut satırı Türkçe kalır.
        $audit = collect($this->getJson('/v1/security', $en)->assertOk()->json('audit'))->keyBy('key');
        $this->assertSame(['Error details hidden', 'PHP version', 'Number of administrators'], [$audit['debug']['label'], $audit['php']['label'], $audit['admins']['label']]);
        $this->assertMatchesRegularExpression('/^\d+ active administrators?\.$/', $audit['admins']['detail']);
        $this->assertSame('Hata ayrıntıları kapalı', collect($this->getJson('/v1/security', $admin)->json('audit'))->firstWhere('key', 'debug')['label']);
        $deploy = collect(UiLanguage::using('en', static fn () => DeployCheck::run()))->keyBy('key');
        $this->assertSame(['PHP version', 'WebP support', 'Tables'], [$deploy['php']['label'], $deploy['webp']['label'], $deploy['tables']['label']]);
        $this->getJson('/v1/security', $en)->assertOk();
        Artisan::call('kodmob:deploy', ['--check' => true, '--json' => true]);
        $this->assertStringContainsString('"label": "PHP sürümü"', Artisan::output());

        // using() iç içe çalışır, bitince önceki dile döner.
        $this->assertSame(['Up to date', 'Güncel'], UiLanguage::using('tr', static fn () => [
            UiLanguage::using('en', static fn () => MessageCatalog::text('Güncel')),
            MessageCatalog::text('Güncel'),
        ]));
    }
}
