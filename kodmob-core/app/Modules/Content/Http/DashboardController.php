<?php

namespace App\Modules\Content\Http;

use App\Core\Content\Locales;
use App\Core\Dashboard\Widgets;
use App\Core\Exceptions\ValidationException;
use App\Core\Http\Controller;
use App\Core\Http\UiLanguage;
use App\Core\Security\Capability;
use App\Modules\Auth\Services\UserPreferences;
use App\Modules\Site\Blocks\PanelZones;
use App\Modules\Site\Blocks\PreviewToken;
use Illuminate\Http\Request;

/**
 * Genel bakış kartları (Core\Dashboard\Widgets) ve kişinin düzeni. Düzen işlem geçmişine yazılmaz.
 *
 *   GET    /admin/dashboard     { widgets: [{ key, label, icon, type, size, link, data }], layout: [{ key, size, hidden }], custom }
 *   PUT    /me/dashboard        { items: [{ key, size, hidden }] } sırasıyla → GET'in yanıtı
 *   DELETE /me/dashboard        varsayılana dön → GET'in yanıtı
 *
 * Yüzey (6.0, 4e, K87): `?surface=app` app'in Genel bakış'ı (içerik ve iş kartları), yoksa yönetiminki (sistemin
 * özeti). Kişinin düzeni yüzey başına ayrı saklanır.
 *
 * App'in Genel bakış'ı sayfa düzenleyicide yayınlanmışsa (1.6) yanıtta `zone: { key, blocks: [{ id, type, widget, html }] }`
 * (kişinin rolüne ve yetkisine göre süzülmüş); `?preview=<anahtar>` düzenleyicinin çerçevesi: taslak, bütün bloklar.
 */
final class DashboardController extends Controller
{
    public const PREFERENCE = 'dashboard';

    public function show(Request $request): array
    {
        $user = $request->user();
        $surface = self::surface($request);
        $can = static fn (string $cap) => (bool) $user->can($cap);
        // App'in Genel bakış'ı yayınlanmış bölgeyse (1.6; Site\Blocks\PanelZones) herkes yöneticinin düzenini görür:
        // kişinin düzeni yok sayılır, veri yalnızca bölgedeki kartlar için (önizlemede hepsi: düzenleyici kart ekler).
        $zone = null;
        $preview = false;
        if ($surface === 'app') {
            $preview = self::preview($request);
            $zone = PanelZones::forUser((string) $user->role, array_keys(Widgets::catalog($can, 'app')), Locales::normalize(UiLanguage::current()), $preview);
        }
        if ($zone !== null) {
            $only = $preview ? null : array_values(array_filter(array_column($zone['blocks'], 'widget')));

            return Widgets::build($can, (int) $user->id, null, $surface, $only) + ['zone' => $zone];
        }
        $saved = UserPreferences::get($user, self::preference($surface));

        return Widgets::build($can, (int) $user->id, is_array($saved) ? $saved : null, $surface);
    }

    /** Sayfa düzenleyicinin çerçevesi (`?preview=<anahtar>`): anahtar bu kişinin ve düzenleme yetkisi var. */
    private static function preview(Request $request): bool
    {
        $token = (string) $request->query('preview', '');
        $user = $request->user();

        return $token !== '' && PreviewToken::user(storage_path(), $token) === (int) $user->id && $user->can(Capability::EDIT_LAYOUT);
    }

    public function save(Request $request): array
    {
        $items = Widgets::clean($this->input($request)['items'] ?? null);
        if ($items === null) {
            throw ValidationException::field('items', 'Kart düzeni geçersiz.');
        }
        UserPreferences::set($request->user(), self::preference(self::surface($request)), $items);

        return $this->show($request);
    }

    public function reset(Request $request): array
    {
        UserPreferences::forget($request->user(), self::preference(self::surface($request)));

        return $this->show($request);
    }

    private static function surface(Request $request): string
    {
        return $request->query('surface') === 'app' ? 'app' : 'manage';
    }

    /** Yönetimin düzeni eski anahtarda (5.x'ten kalan tercih bozulmasın), app'inki ayrı. */
    private static function preference(string $surface): string
    {
        return $surface === 'app' ? self::PREFERENCE.'_app' : self::PREFERENCE;
    }
}
