<?php

namespace App\Modules\Content\Http;

use App\Core\Activity\Activity;
use App\Core\Content\Locales;
use App\Core\Exceptions\ValidationException;
use App\Core\Http\Controller;
use App\Core\Support\Paths;
use App\Core\Support\Text;
use App\Modules\Content\EstimateConfig;
use App\Modules\Content\PageData;
use App\Modules\Content\PageTexts;
use App\Modules\I18n\ContentTranslator;
use App\Modules\Site\Render\Router;
use App\Modules\Site\Render\Suggestions;
use Illuminate\Http\Request;

/**
 * Sayfa metinleri, teklif hesaplayıcı (panel) ve ziyaretçi sayfa verisi.
 *
 *   GET /admin/texts       { texts: { anahtar: { on, tr, en, de } }, values: { dil: { anahtar: metin } } }
 *   PUT /admin/texts       { values: { dil: { anahtar: metin } } } — boş metin sözlüğe döner
 *   GET /admin/estimate    { value, defaults, labels: { types, designs, features } }
 *   PUT /admin/estimate    { value } → { value }
 *
 *   GET /page-data?route=project&locale=tr&slug=harman&needs=projects,posts   (herkese açık)
 *   GET /page-data?route=listings&locale=tr&page=2&term=meyve&filter[city]=konya   (sayfalı liste)
 *   GET /search-index?locale=tr                                                  (Ctrl+K arama dizini)
 *   GET /site-search?q=elma&locale=tr&types=ads                                  (sunucu araması; dizine sığmayan türler)
 *
 * Canlıda sayfa verisi render.php ile sayfaya gömülür; /page-data yedektir ve
 * geliştirme sunucusunda kullanılır.
 */
final class PagesController extends Controller
{
    public function texts(): array
    {
        return ['texts' => (object) PageTexts::definitions(), 'values' => (object) PageTexts::overrides()];
    }

    public function saveTexts(Request $request): array
    {
        $values = (array) ($this->input($request)['values'] ?? []);
        Activity::with(['count' => count($values), 'fields' => []]);

        return ['values' => (object) PageTexts::save($values)];
    }

    /**
     * Sayfa metinlerini Jarvis ile çevirir (kaydetmez): { from, to, texts: { anahtar: metin } } →
     * { texts }. Gönderilen yalnızca bu metinlerdir.
     */
    public function translateTexts(Request $request): array
    {
        ContentTranslator::ensureAvailable();
        $in = $this->input($request);
        $texts = array_filter(array_map(static fn ($v) => is_string($v) ? mb_substr($v, 0, 2000) : null, (array) ($in['texts'] ?? [])), static fn ($v) => $v !== null && trim($v) !== '');
        if (count($texts) > 200) {
            throw ValidationException::field('texts', 'Bir seferde en fazla 200 metin çevrilir.');
        }

        return ['texts' => (object) (new ContentTranslator)->translate($texts, (string) ($in['from'] ?? ''), (string) ($in['to'] ?? ''))];
    }

    public function estimate(): array
    {
        return ['value' => EstimateConfig::get(), 'defaults' => EstimateConfig::DEFAULTS, 'labels' => $this->labels()];
    }

    public function saveEstimate(Request $request): array
    {
        Activity::with(['fields' => []]);

        return ['value' => EstimateConfig::save((array) ($this->input($request)['value'] ?? []))];
    }

    public function pageData(Request $request): array
    {
        $route = Text::key($request->query('route', ''));
        $locale = Text::key($request->query('locale', ''));
        // Sayfalı liste (rotanın `list`'i): `page`, `term` (kategori adresi), `filter[alan]=değer` (render.php'nin sorgusu gibi).
        $list = Router::load(Paths::siteRoot())?->route($route, Locales::normalize($locale))['list'] ?? null;
        $filter = $request->query('filter');

        // Modülün verdiği sayfanın iç anahtarları (`_head`, `_tags`…; PageData::provide) ziyaretçiye gitmez.
        return array_filter(PageData::build(
            $route,
            $locale,
            // Çok parçalı adres (`deep` rota) de: parça parça sadeleşir.
            Text::path($request->query('slug', '')),
            // `ad` ya da `ad:sayı` (PageData::NEED_PATTERN; biçime uymayan atılır), en çok 12 ihtiyaç.
            array_slice(array_map('trim', explode(',', strtolower(mb_substr((string) $request->query('needs', ''), 0, 300)))), 0, 12),
            is_array($list) ? ['page' => max(1, (int) $request->query('page', 1)), 'term' => Text::slug($request->query('term', '')), 'query' => is_array($filter) ? $filter : []] + $list : null
        ), static fn ($key) => ! str_starts_with((string) $key, '_'), ARRAY_FILTER_USE_KEY);
    }

    /** 404 sayfası: bulunamayan adrese benzeyen adresler (Site\Render\Suggestions). */
    public function suggest(Request $request): array
    {
        $router = Router::load(Paths::siteRoot());
        $path = mb_substr((string) $request->query('path', ''), 0, 300);

        return ['items' => $router && $path !== '' ? (new Suggestions($router))->for($path) : []];
    }

    public function search(Request $request): array
    {
        $types = array_values(array_filter(explode(',', (string) $request->query('types', '')), static fn ($t) => preg_match('/^[a-z0-9_-]{1,40}$/', $t) === 1));

        return ['items' => PageData::searchRecords(mb_substr((string) $request->query('q', ''), 0, 200), Text::key($request->query('locale', '')), array_slice($types, 0, 10))];
    }

    public function searchIndex(Request $request): array
    {
        return PageData::search(Text::key($request->query('locale', '')));
    }

    /** Seçeneklerin Türkçe adları (sayfa metinlerindeki haliyle). */
    private function labels(): array
    {
        $definitions = PageTexts::definitions();
        $d = EstimateConfig::DEFAULTS;
        $groups = ['types' => array_keys($d['weeks']), 'designs' => array_keys($d['design']), 'features' => array_keys($d['featureWeeks'])];
        $labels = [];
        foreach ($groups as $group => $keys) {
            foreach ($keys as $key) {
                $labels[$group][$key] = PageTexts::get("estimate.{$group}.{$key}", Locales::default(), $definitions) ?: $key;
            }
        }

        return $labels;
    }
}
