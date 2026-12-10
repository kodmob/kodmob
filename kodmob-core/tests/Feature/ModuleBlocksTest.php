<?php

namespace Tests\Feature;

use App\Core\Extensions\Extensions;
use App\Core\Extensions\ToolScaffold;
use App\Core\Support\Paths;
use App\Modules\Site\Blocks\BlockLibrary;
use App\Modules\Site\Blocks\ModuleBlocks;
use App\Modules\Site\Render\Router;
use App\Modules\Site\Render\SitePage;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Modül blokları çalışma anında (Site\Blocks\ModuleBlocks; docs/modul-sozlesmesi-raporu.md M3): modül kurulunca
 * blokları düzenleyicide ve sitede, derleme olmadan; varsayılan metin sözlükten ya da dil nesnesinden; bozuk ya da
 * çakışan blok yüklenmez; stil ve betik modülün adresinden yalnızca blok sayfadaysa.
 */
class ModuleBlocksTest extends TestCase
{
    private string $temp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->temp = sys_get_temp_dir().'/km-test-blocks-'.uniqid('', true);
        ToolScaffold::create($this->temp, 'kartlar', 'Kartlar');
        $dir = $this->temp.'/kartlar';
        $this->write($dir.'/blocks/kart/block.json', [
            'label' => 'Kart', 'description' => 'Başlıklı kart.', 'category' => 'content', 'icon' => 'star',
            'fields' => [
                ['name' => 'title', 'type' => 'text', 'localized' => true, 'default' => '@kart.title'],
                ['name' => 'tone', 'type' => 'select', 'options' => ['a' => 'A', 'b' => 'B'], 'default' => 'a'],
                ['name' => 'items', 'type' => 'rows', 'localized' => true, 'columns' => [['name' => 'text', 'type' => 'text']], 'default' => ['tr' => ['bir', 'iki'], 'en' => ['one']]],
                ['name' => 'mail', 'type' => 'text', 'default' => '@@kodmob'],
            ],
        ]);
        file_put_contents($dir.'/blocks/kart/block.html', '<p class="kart is-{{tone}}">{{title}}</p><ul>{{#items}}<li>{{text}}</li>{{/items}}</ul>');
        file_put_contents($dir.'/blocks/kart/block.css', '.kart{color:red}');
        file_put_contents($dir.'/blocks/kart/block.js', 'export function init(el) { el.dataset.ready = "1"; }');
        file_put_contents($dir.'/blocks/kart/preview.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');
        $this->write($dir.'/blocks/bozuk/block.json', ['label' => 'Bozuk', 'category' => 'content', 'fields' => []]);
        file_put_contents($dir.'/blocks/bozuk/block.html', '<p style="color:red" onclick="x()">x</p>');
        // Test sitesinin derlemesinde `note` adlı blok var: modülünkü alınmaz.
        $this->write($dir.'/blocks/note/block.json', ['label' => 'Not', 'category' => 'content', 'fields' => []]);
        file_put_contents($dir.'/blocks/note/block.html', '<p>modülün notu</p>');
        $this->write($dir.'/i18n/tr.json', ['kart' => ['title' => 'Kart başlığı']]);
        $this->write($dir.'/i18n/en.json', ['kart' => ['title' => 'Card title']]);
        config(['kodmob.extensions_path' => $this->temp]);
        Extensions::forget();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->temp);
        Extensions::forget();
        parent::tearDown();
    }

    public function test_module_blocks_join_the_library_without_a_build(): void
    {
        $block = BlockLibrary::block('kart');
        $this->assertNotNull($block);
        $this->assertSame(['kartlar', 'kartlar', 'content', 'star'], [$block['module'], $block['source'], $block['category'], $block['icon']]);
        $this->assertSame('/api/v1/extensions/kartlar/blocks/kart/preview.svg?v=0.1.0', $block['preview']);
        $this->assertSame([
            'script' => '/api/v1/extensions/kartlar/blocks/kart/block.js?v=0.1.0',
            'style' => '/api/v1/extensions/kartlar/blocks/kart/block.css?v=0.1.0',
        ], $block['assets']);
        // Varsayılan: sözlükten (dil başına), dil nesnesinden, `@@` düz `@`.
        $this->assertSame(['tone' => 'a', 'mail' => '@kodmob'], $block['defaults']['data']);
        $this->assertSame('Kart başlığı', $block['defaults']['i18n']['tr']['title']);
        $this->assertSame('Card title', $block['defaults']['i18n']['en']['title']);
        $this->assertSame([['text' => 'bir'], ['text' => 'iki']], $block['defaults']['i18n']['tr']['items']);
        $this->assertSame([['text' => 'one']], $block['defaults']['i18n']['en']['items']);

        $this->assertNull(BlockLibrary::block('bozuk'));
        $this->assertStringNotContainsString('modülün notu', (string) BlockLibrary::block('note')['template']);
        $problems = ModuleBlocks::problems(BlockLibrary::data(false)['blocks']);
        $this->assertStringContainsString('CSP', $problems['kartlar/bozuk']);
        $this->assertStringContainsString('Aynı adlı blok', $problems['kartlar/note']);

        // Düzenleyicinin listesinde, Keşfet'te modülün adıyla.
        $h = $this->admin();
        $item = collect($this->getJson('/v1/admin/blocks', $h)->assertOk()->json('items'))->firstWhere('type', 'kart');
        $this->assertSame(['Kart', 'kartlar'], [$item['label'], $item['source']]);
    }

    public function test_module_block_renders_with_its_assets_only_where_used(): void
    {
        $h = $this->admin();
        [, $before] = $this->render('/');
        $this->assertStringNotContainsString('blocks/kart/block.css', $before);

        $this->putJson('/v1/admin/layouts/home.main', ['blocks' => [['type' => 'kart', 'data' => ['tone' => 'b']]]], $h)->assertOk();
        $this->postJson('/v1/admin/layouts/publish', [], $h)->assertOk();
        [, $html] = $this->render('/');
        $this->assertStringContainsString('<p class="kart is-b">Kart başlığı</p><ul><li>bir</li><li>iki</li></ul>', $html);
        $this->assertStringContainsString('data-km-block="kart" data-km-id="', $html);
        $this->assertStringContainsString('data-km-script="/api/v1/extensions/kartlar/blocks/kart/block.js?v=0.1.0"', $html);
        $this->assertSame(1, substr_count($html, '<link rel="stylesheet" href="/api/v1/extensions/kartlar/blocks/kart/block.css?v=0.1.0">'));
        $this->assertMatchesRegularExpression('#block\.css\?v=0\.1\.0">\s*</head>#', $html, 'stil <head>\'de');
        [, $en] = $this->render('/en/');
        $this->assertStringContainsString('<p class="kart is-b">Card title</p><ul><li>one</li></ul>', $en);

        // Dosyalar modülün adresinden; tanım ve şablon verilmez.
        $this->get('/v1/extensions/kartlar/blocks/kart/block.css')->assertOk()->assertHeader('Content-Type', 'text/css; charset=utf-8');
        $this->get('/v1/extensions/kartlar/blocks/kart/block.js')->assertOk();
        $this->get('/v1/extensions/kartlar/blocks/kart/block.json')->assertNotFound();
        $this->get('/v1/extensions/kartlar/blocks/kart/block.html')->assertNotFound();

        // Modül kapanınca bloğu ne kitaplıkta ne sayfada.
        $this->putJson('/v1/system/tools/kartlar', ['enabled' => false], $h)->assertOk();
        $this->assertNull(BlockLibrary::block('kart'));
        [, $off] = $this->render('/');
        $this->assertStringNotContainsString('Kart başlığı', $off);
        $this->assertStringNotContainsString('blocks/kart/block.css', $off);
    }

    private function render(string $path): array
    {
        $router = Router::load(Paths::siteRoot());

        return (new SitePage($router))->render($router->match($path), $path);
    }

    private function write(string $file, array $data): void
    {
        File::ensureDirectoryExists(dirname($file));
        file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE));
    }
}
