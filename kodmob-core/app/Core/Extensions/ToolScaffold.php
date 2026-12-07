<?php

namespace App\Core\Extensions;

use App\Core\Exceptions\ValidationException;
use Illuminate\Support\Str;

/**
 * Yeni araç paketinin iskeleti (`php artisan kodmob:tool new <anahtar>`; docs/arac-paketi.md): tanım, modül
 * (yetki + ayar), bir uç, derlemesiz panel sayfası (tanımın `panel`'i; hazır ES modülü + HTML şablon), test, README ve
 * lisans: MIT (araç paketleri çatının AGPL ek izniyle kendi lisansını seçer, LICENSE-EXCEPTION.md) ya da `--ticari` ile ücretli modülün lisansı (LICENSE + LISANS-SOZLESMESI.md şablonu,
 * docs/sablonlar/TICARI-LISANS.md). Üretilen paket hemen çalışır: klasör kodmob-core/extensions altındaysa kuruludur; zip'i
 * (`kodmob:tool pack`) Araç Pazarı › Zip'ten yükle ile her kuruluma derlemesiz kurulur.
 */
final class ToolScaffold
{
    /**
     * @return list<string> yazılan dosyalar (paket klasörüne göre)
     */
    public static function create(string $root, string $key, string $label = '', string $author = '', bool $commercial = false): array
    {
        if (! preg_match(ToolManifest::KEY, $key)) {
            throw ValidationException::field('key', 'Anahtar küçük harf, rakam ve tire olmalı (2–31 karakter), ör. "stok-takibi".');
        }
        if (Extensions::reserved($key)) {
            throw ValidationException::field('key', "\"{$key}\" çatının bir modülü; başka bir anahtar seçin.");
        }
        $dir = rtrim($root, '/\\').'/'.$key;
        if (file_exists($dir)) {
            throw ValidationException::field('key', "Klasör zaten var: {$dir}");
        }
        $files = self::files($key, $label !== '' ? $label : Str::headline($key), $author !== '' ? $author : 'Yazarın adı', $commercial);
        foreach ($files as $path => $content) {
            @mkdir(dirname($dir.'/'.$path), 0755, true);
            file_put_contents($dir.'/'.$path, $content);
        }

        return array_keys($files);
    }

    /** @return array<string,string> göreli yol → içerik */
    public static function files(string $key, string $label, string $author, bool $commercial = false): array
    {
        $studly = Str::studly($key);
        $snake = str_replace('-', '_', $key);
        [$major, $minor] = array_map('intval', explode('.', (string) config('kodmob.version').'.0'));
        $vars = [
            '{{key}}' => $key, '{{label}}' => $label, '{{studly}}' => $studly, '{{snake}}' => $snake, '{{camel}}' => Str::camel($key), '{{author}}' => $author,
            '{{year}}' => date('Y'), '{{kodmob}}' => ">={$major}.{$minor} <".($major + 1), '{{namespace}}' => 'KodmobTools\\'.$studly,
            '{{namespace_json}}' => 'KodmobTools\\\\'.$studly,
        ];
        $fill = static fn (string $text) => strtr($text, $vars);

        $files = array_map($fill, [
            ToolManifest::FILE => self::MANIFEST,
            "php/{$studly}Module.php" => self::MODULE,
            "php/{$studly}Controller.php" => self::CONTROLLER,
            'php/routes.php' => self::ROUTES,
            "panel/{$key}.js" => self::PANEL_SCRIPT,
            "panel/{$key}.html" => self::PANEL_TEMPLATE,
            "site/{$key}.tr.html" => self::SITE_TR,
            "site/{$key}.en.html" => self::SITE_EN,
            "site/{$key}.js" => self::SITE_SCRIPT,
            "blocks/{$key}-kart/block.json" => self::BLOCK,
            "blocks/{$key}-kart/block.html" => self::BLOCK_TEMPLATE,
            'i18n/tr.json' => self::I18N_TR,
            'i18n/en.json' => self::I18N_EN,
            "tests/{$studly}Test.php" => self::TEST,
            'README.md' => self::README,
            'LICENSE' => self::LICENSE,
        ]);
        if (! $commercial) {
            return $files;
        }
        // Ücretli modül: kaynak görülebilir ama dağıtılamaz; koşullar sözleşmede (satıcı doldurur, avukata inceletir).
        $files['LICENSE'] = $fill(self::COMMERCIAL_LICENSE);
        $files[ToolManifest::FILE] = str_replace('"license": "MIT"', '"license": "Ticari"', $files[ToolManifest::FILE]);
        $files['README.md'] = str_replace("## Lisans\n\nMIT, bkz. LICENSE.", "## Lisans\n\nTicari: bkz. LICENSE ve LISANS-SOZLESMESI.md. Kodmob çatısı AGPL-3.0'dır; bu modül, araç paketi ek izniyle (LICENSE-EXCEPTION.md) ticari lisanslıdır.", $files['README.md']);
        $template = dirname(base_path()).'/docs/sablonlar/TICARI-LISANS.md';
        $files['LISANS-SOZLESMESI.md'] = is_file($template)
            ? strtr((string) file_get_contents($template), ['[Modülün adı]' => $label, '[Ad Soyad / Ticari unvan]' => $author, '../../TRADEMARK.md' => 'https://github.com/kodmob/kodmob/blob/main/TRADEMARK.md'])
            : "# {$label} lisans sözleşmesi\n\nKoşulları buraya yazın (şablon: Kodmob'un docs/sablonlar/TICARI-LISANS.md'si).\n";

        return $files;
    }

    private const MANIFEST = <<<'TXT'
{
    "key": "{{key}}",
    "label": "{{label}}",
    "description": "{{label}} aracı: ne işe yaradığını bir cümleyle yazın.",
    "version": "0.1.0",
    "kodmob": "{{kodmob}}",
    "author": "{{author}}",
    "license": "MIT",
    "homepage": "",
    "namespace": "{{namespace_json}}",
    "module": "{{studly}}Module",
    "panel": [
        {
            "key": "{{key}}",
            "path": "{{key}}",
            "label": "{{label}}",
            "icon": "sparkles",
            "section": "content",
            "can": "km_use_{{snake}}",
            "guide": "{{label}}: aracın kısa tanıtımı (Kullanım Kılavuzu turu).",
            "script": "panel/{{key}}.js",
            "template": "panel/{{key}}.html"
        }
    ],
    "site": {
        "routes": [
            {
                "name": "{{camel}}",
                "page": "{{key}}",
                "paths": { "tr": "/{{key}}/", "en": "/{{key}}/" },
                "title": { "tr": "{{label}}", "en": "{{label}}" },
                "description": { "tr": "{{label}} sayfası.", "en": "{{label}} page." },
                "zones": { "{{camel}}.main": { "label": "{{label}} sayfası", "blocks": [{ "type": "{{key}}-kart" }] } }
            }
        ]
    }
}

TXT;

    /** Site sayfasının Türkçe parçası (genel modül kabuğuna yerleşir; Site\Render\ModulePages). */
    private const SITE_TR = <<<'TXT'
<section class="container-site py-10" x-data="km{{studly}}Page" data-testid="tool-{{key}}-page">
  <h1 class="h2">{{label}}</h1>
  <p class="mt-2 text-ink-2" x-text="message" data-testid="tool-{{key}}-site-message">{{label}} sayfası.</p>
  <a class="btn btn-secondary mt-4" href="km://route/home">Ana sayfa</a>
</section>
<!--km:zone {{camel}}.main--><!--/km:zone-->

TXT;

    private const SITE_EN = <<<'TXT'
<section class="container-site py-10" x-data="km{{studly}}Page" data-testid="tool-{{key}}-page">
  <h1 class="h2">{{label}}</h1>
  <p class="mt-2 text-ink-2" x-text="message" data-testid="tool-{{key}}-site-message">{{label}} page.</p>
  <a class="btn btn-secondary mt-4" href="km://route/home">Home</a>
</section>
<!--km:zone {{camel}}.main--><!--/km:zone-->

TXT;

    private const SITE_SCRIPT = <<<'TXT'
/**
 * {{label}} site sayfasının bileşeni (parça: {{key}}.<dil>.html; tanımdaki `site.routes`). Hazır ES modülü: sitenin
 * betiğinden önce çalışır, bileşeni site SDK'sına bırakır; SDK'nın araçları (http, toast, fmt, lang) bileşenin içinde.
 */
import { component, lang } from '/sdk/site.js';

component('km{{studly}}Page', () => ({
    message: '',

    init() {
        this.message = lang() === 'tr' ? 'Merhaba! Modülün sayfası derlemesiz çalışıyor.' : 'Hello! The module page runs without a build.';
    },
}));

TXT;

    /** Örnek blok: Sayfa düzenleyicide görünür; varsayılan metin modülün sözlüğünden (`@kart.title`). */
    private const BLOCK = <<<'TXT'
{
    "label": "{{label}} kartı",
    "description": "{{label}} modülünün örnek bloğu: başlık ve metin.",
    "category": "content",
    "icon": "sparkles",
    "fields": [
        { "name": "title", "type": "text", "label": "Başlık", "localized": true, "max": 120, "default": "@kart.title" },
        { "name": "text", "type": "textarea", "label": "Metin", "localized": true, "max": 300, "default": "@kart.text" }
    ]
}

TXT;

    private const BLOCK_TEMPLATE = <<<'TXT'
<section class="container-site pb-10">
  <div class="card card-body" data-testid="tool-{{key}}-block">
    <h2 class="h3" data-km-field="title">{{title}}</h2>
    <p class="mt-2 text-ink-2" data-km-field="text">{{text}}</p>
  </div>
</section>

TXT;

    private const I18N_TR = <<<'TXT'
{
    "kart": { "title": "{{label}} kartı", "text": "Bu blok modülle geldi; Sayfa düzenleyiciden değiştirin." }
}

TXT;

    private const I18N_EN = <<<'TXT'
{
    "kart": { "title": "{{label}} card", "text": "This block came with the module; change it in the page editor." }
}

TXT;

    private const MODULE = <<<'TXT'
<?php

namespace {{namespace}};

use App\Core\Hooks\ProvidesCapabilities;
use App\Core\Hooks\ProvidesSettings;
use App\Core\Module;
use App\Core\Settings\SettingDefinition;

/**
 * {{label}} aracının modülü: yetkileri ve ayarları. Her kanca bir arayüz (App\Core\Hooks: ProvidesEvents, Boots,
 * Schedules, ProvidesHealth…); uygulanan arayüzün yöntemi çağrılır. Araç Pazarı'nda kapatılınca hiçbiri yüklenmez,
 * uçları 404 döner.
 */
final class {{studly}}Module extends Module implements ProvidesCapabilities, ProvidesSettings
{
    public const USE = 'km_use_{{snake}}';

    public function capabilities(): array
    {
        return [self::USE => ['label' => '{{label}} aracını kullanma', 'group' => 'Araçlar']];
    }

    public function settings(): array
    {
        return [
            // Proje Ayarları'nda kendiliğinden görünür (kapsam: proje).
            new SettingDefinition('{{snake}}.greeting', 'string', 'Merhaba!', 'Karşılama metni', '{{label}}', 'Aracın sayfasında görünen metin.', scope: 'project'),
        ];
    }
}

TXT;

    private const CONTROLLER = <<<'TXT'
<?php

namespace {{namespace}};

use App\Core\Http\Controller;
use App\Core\Settings\SettingsService;

/** {{label}} aracının uçları (php/routes.php). */
final class {{studly}}Controller extends Controller
{
    public function show(): array
    {
        return ['message' => (string) SettingsService::instance()->get('{{snake}}.greeting')];
    }
}

TXT;

    private const ROUTES = <<<'TXT'
<?php

/*
 * {{label}} aracının uçları: /api/v1 altında yüklenir; araç bu projede kapalıyken 404 (`module:{{key}}`).
 * Kurallar çatınınkiyle aynı: panel ucu `auth.jwt` + `cap:`; yazma rotasının adı (->name('{{snake}}.x'))
 * modülün events()'inde tanımlı olmalı (İşlem Geçmişi).
 */

use Illuminate\Support\Facades\Route;
use {{namespace}}\{{studly}}Controller;
use {{namespace}}\{{studly}}Module;

Route::middleware(['auth.jwt', 'activity', 'cap:km_access_panel', 'cap:'.{{studly}}Module::USE])->prefix('tools/{{key}}')->group(function () {
    Route::get('/', [{{studly}}Controller::class, 'show']);
});

TXT;

    private const PANEL_SCRIPT = <<<'TXT'
/**
 * {{label}} sayfasının bileşeni (şablon: {{key}}.html; tanımdaki `panel`). Hazır ES modülü: derleme gerekmez, panelin
 * araçları SDK'dan (http, toast, confirmAction, href, navigate, fmt, pt, localSource). Uç: GET /api/v1/tools/{{key}}.
 * Sayfa büyürse kaynağı panel/src/'ye taşıyıp `npm run module:build` ile derleyin (docs/arac-paketi.md).
 */
import { http, toast } from '/panel/sdk.js';

export function km{{studly}}() {
    return {
        message: '',
        loading: true,

        async init() {
            try {
                this.message = (await http.get('/tools/{{key}}')).message;
            } catch (error) {
                toast.error(error);
            } finally {
                this.loading = false;
            }
        },
    };
}

TXT;

    private const PANEL_TEMPLATE = <<<'TXT'
<!-- {{label}} aracı (panel/{{key}}.js km{{studly}}). Düz HTML + Alpine; panelin bileşen sınıfları (pn-*, card, btn…). -->
<div class="pn-page" x-data="km{{studly}}" data-testid="tool-{{key}}">
  <div class="pn-bar">
    <div class="min-w-0 flex-1">
      <p class="pn-bar-title">{{label}}</p>
      <p class="pn-bar-meta"><span>Karşılama metni Proje Ayarları'ndan değişir.</span></p>
    </div>
  </div>
  <section class="card">
    <div class="card-body">
      <p class="text-ink" x-text="loading ? 'Yükleniyor…' : message" data-testid="tool-{{key}}-message"></p>
    </div>
  </section>
</div>

TXT;

    private const TEST = <<<'TXT'
<?php

namespace {{namespace}}\Tests;

use Tests\TestCase;

/** {{label}} aracı: uç yetkiye bağlı ve projenin ayarını okur. */
class {{studly}}Test extends TestCase
{
    public function test_greeting_needs_the_capability(): void
    {
        $this->getJson('/v1/tools/{{key}}', $this->admin())->assertOk()->assertJsonPath('message', 'Merhaba!');
        $this->getJson('/v1/tools/{{key}}', $this->as('editor'))->assertForbidden();
    }
}

TXT;

    private const README = <<<'TXT'
# {{label}}

Kodmob aracı. Ne işe yaradığını, kimin için olduğunu buraya yazın.

## Kurulum

- **Panelden:** Ayarlar › Araç Pazarı › Keşfet › Zip'ten yükle (zip: `php artisan kodmob:tool pack <bu klasör>`).
- **Komutla:** `cd kodmob-core && php artisan kodmob:add <bu paketin klasörü ya da zip'i>`

Derleme gerekmez; tabloları her projede kurulur. Kurulunca Araç Pazarı'nda görünür; her projede ayrı açılıp kapanır.

## Geliştirme

- `php/`: modül (`{{studly}}Module`: yetkiler, ayarlar, olaylar), uçlar (`routes.php`), controller'lar
- `database/migrations/`: tablolar (SQLite, MySQL ve PostgreSQL'de çalışacak biçimde)
- `panel/`: sayfalar (tanımın `panel` listesi): hazır ES modülü (panel SDK'sı `/panel/sdk.js`) ve düz HTML + Alpine
  şablon; çok dosyalı kaynak `panel/src/`'de yazılıp `npm run module:build -- <klasör>` ile derlenir
- `site/`: sitedeki sayfa (tanımın `site.routes`'u): dil başına HTML parçası (`{{key}}.tr.html`; temanın genel kabuğuna
  yerleşir, `km://route/home` sitenin adresine çevrilir) ve site SDK'sını (`/sdk/site.js`) kullanan betik; Nunjucks
  kaynağı `site/src/` + `npm run module:build`
- `blocks/`: Sayfa düzenleyicinin blokları (`block.json` + `block.html`); varsayılan metin `i18n/<dil>.json`'dan
- `tests/`: `cd kodmob-core && php artisan test --filter={{studly}}`

Kurallar ve katkı kontrol listesi: Kodmob'un `docs/arac-paketi.md` belgesi.

## Lisans

MIT, bkz. LICENSE.

TXT;

    private const COMMERCIAL_LICENSE = <<<'TXT'
{{label}} — ticari lisans
Copyright (c) {{year}} {{author}}. Tüm hakları saklıdır.

Bu yazılım bir Kodmob modülüdür. Kodmob çatısı AGPL-3.0 lisanslıdır; bu modül, çatının araç paketi ek
izniyle (Kodmob LICENSE-EXCEPTION.md) ticari lisanslıdır: AÇIK KAYNAK DEĞİLDİR.

Kullanım yalnızca LISANS-SOZLESMESI.md'deki koşullarla (ya da satın alırken kabul ettiğiniz koşullarla)
mümkündür. Özetle: satın aldığınız proje sayısı kadar kurabilir, kendi projeniz için değiştirebilirsiniz;
yeniden satamaz, dağıtamaz, herkese açık yayımlayamaz ve lisans anahtarınızı paylaşamazsınız.

This is a commercial Kodmob module. The Kodmob framework is AGPL-3.0-licensed; under its extension
permission (Kodmob LICENSE-EXCEPTION.md) this module is commercially licensed and is not open source. Use is permitted
only under the terms in LISANS-SOZLESMESI.md: install on as many projects as you purchased, modify for your own
project; no resale, redistribution, public publishing or sharing of license keys.

TXT;

    private const LICENSE = <<<'TXT'
MIT License

Copyright (c) {{year}} {{author}}

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.

TXT;
}
