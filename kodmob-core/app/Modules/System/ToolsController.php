<?php

namespace App\Modules\System;

use App\Core\Activity\Activity;
use App\Core\Content\PageCache;
use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\ValidationException;
use App\Core\Extensions\Extensions;
use App\Core\Extensions\Marketplace;
use App\Core\Extensions\PackageLicenses;
use App\Core\Extensions\ToolInstaller;
use App\Core\Extensions\ToolManifest;
use App\Core\Http\Controller;
use App\Core\ModuleDescriptor;
use App\Core\Modules;
use App\Core\ModuleState;
use App\Core\Sites\Sites;
use App\Core\Support\SiteManifest;
use App\Modules\Site\Blocks\BlockLibrary;
use App\Modules\Site\Blocks\ModuleBlocks;
use App\Modules\Site\Render\ModulePages;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * Araç Pazarı (panel/tools.js; docs/done-panel-yapisi-raporu.md §6):
 *
 *   GET /system/tools         isteğe bağlı modüller ve araç paketleri: kurulu mu, bu projede açık mı; topluluk
 *                             kataloğundan kurulu olmayanlar; yüklenemeyen paketler
 *   PUT /system/tools/{key}   kurulu aracı bu projede açar / kapatır (çalışma anında, Core\ModuleState); takıldığı
 *                             modül (`requires`) kapalıyken açılmaz; kapatılınca ona takılı olanlar da çalışmaz
 *                             (kendi durumları korunur, yeniden açılınca döner)
 *   PUT /system/tools/{key}/install   { installed } çatının aracını bu projeye ekler / çıkarır (derleme değişmez;
 *                             aracın kodu her kurulumda, site sayfaları her derlemede kapalı durur)
 *   PUT    /system/tools/{key}/package   { license? } paketi katalogdan kurar ya da günceller (derlemesiz; K11); ücretli
 *                                 paket lisans anahtarıyla (ilk kurulumda; sonra kurulumda saklanan kullanılır)
 *   DELETE /system/tools/{key}/package   paketi kaldırır (klasörü silinir; tabloları ve verisi kalır)
 *
 *   POST   /system/tools/upload   (multipart `file`, `update`) zip'ten paket kurar (WordPress'teki gibi; K14): önce tanım
 *                                 okunur; paket kuruluysa `update` olmadan 409 (sürümleriyle), panel sorar
 *
 * Paket katalogdan (github.com/kodmob/kodmob-explore; indirilenin `sha256` özeti tutmalı) ya da zip'ten (`.env`
 * KODMOB_PACKAGE_UPLOAD=false kapatır) ve yalnızca ana projede kurulur: paket kurulumun tamamınındır, her proje Araç
 * Pazarı'ndan ayrıca kapatabilir (docs/modul-sozlesmesi-raporu.md).
 */
final class ToolsController extends Controller
{
    /** Yüklenen paket zip'inin en büyük boyutu. */
    private const UPLOAD_MAX = 20 * 1024 * 1024;

    public function index(): array
    {
        $name = (string) (SiteManifest::profile()['name'] ?? '');

        $optional = Modules::optional();
        $version = (string) config('kodmob.version');

        // Keşfet deposunun kataloğu (eskiyse okunur; okunamazsa son kopya).
        $source = Marketplace::refresh();
        // Klasörde olup yüklenemeyen paketler ve modüllerin yüklenemeyen blokları (`<modül>/<blok>`).
        $problems = Extensions::problems() + ModuleBlocks::problems(BlockLibrary::data(false)['blocks']);

        return [
            'items' => Modules::catalog(),
            'catalog_source' => $source,
            // Keşfet'teki yönerge: aracın ekleneceği yer.
            'profile' => Sites::isMain() ? ($name !== '' ? "kodmob-frontend/src/profiles/{$name}/site.config.js" : 'site.config.js') : 'ana projenin Projeler sayfası',
            // Topluluk kataloğundan bu kurulumda olmayanlar (Keşfet › Kur; yalnızca ana projede).
            'catalog' => array_values(array_map(
                static fn ($tool) => [
                    'compatible' => ToolManifest::satisfies($tool['kodmob'], $version),
                    // Ücretli paket katalogdan değil, lisans sunucusundan iner (anahtarla).
                    'downloadable' => $tool['download'] !== '' || PackageLicenses::required($tool),
                    'licensed' => PackageLicenses::required($tool),
                ] + array_diff_key($tool, array_flip(['download', 'sha256'])),
                array_filter(Marketplace::tools(), static fn ($tool) => ! isset($optional[$tool['key']]))
            )),
            // Paket PHP kodu taşır (sunucuda çalışır): kurma, yükleme, kaldırma yalnızca Yönetici'nin.
            'installable' => Sites::isMain() && self::isAdmin(),
            // Ana projede kurma Yönetici'nin (panel "Yönetici kurar" yazar; alt projede "Ana projeden kurulur").
            'admin_only' => Sites::isMain() && ! self::isAdmin(),
            'uploadable' => Sites::isMain() && self::isAdmin() && (bool) config('kodmob.package_upload'),
            // Kurulu paketlerin katalogdaki yeni sürümleri (Kurulu › Güncelle).
            'updates' => self::updates($optional),
            'problems' => array_map(static fn ($key, $message) => ['key' => $key, 'message' => $message], array_keys($problems), $problems),
        ];
    }

    /** Keşfet › Kur (ücretliyse Anahtarla kur) ya da Kurulu › Güncelle: katalogdaki paket (derlemesiz). */
    public function installPackage(Request $request, string $key): array
    {
        self::mainOnly();
        self::adminOnly();
        $license = trim((string) $request->input('license', ''));
        $installed = isset(Extensions::loaded()[$key]);
        $result = ToolInstaller::fromCatalog($key, $installed, $license !== '' ? $license : null);
        PageCache::flush();
        ModulePages::syncAll();
        $failed = array_values(array_filter($result['migrations'], static fn ($m) => ! $m['ok']));
        Activity::subject('tool', 0, (string) (Marketplace::find($key)['label'] ?? $key));
        Activity::with(['tool' => $key, 'version' => $result['version'], 'updated' => $result['updated']]);

        return $this->index() + ['installed' => ['key' => $key, 'version' => $result['version'], 'updated' => $result['updated'], 'failed' => array_column($failed, 'site')]];
    }

    /** Keşfet › Zip'ten yükle: paketi okur; kuruluysa onaysız üstüne yazmaz (409), uyumsuzsa kurmaz. */
    public function uploadPackage(Request $request): array
    {
        self::mainOnly();
        self::adminOnly();
        if (! config('kodmob.package_upload')) {
            throw ValidationException::field('file', 'Zip\'ten paket yükleme bu kurulumda kapalı (.env KODMOB_PACKAGE_UPLOAD).');
        }
        $file = $request->file('file');
        if (! $file instanceof UploadedFile || ! $file->isValid() || strtolower($file->getClientOriginalExtension()) !== 'zip') {
            throw ValidationException::field('file', 'Bir paket zip\'i seçin.');
        }
        if ($file->getSize() > self::UPLOAD_MAX) {
            throw ValidationException::field('file', 'Paket en çok 20 MB olabilir.');
        }
        $package = ToolInstaller::inspect($file->getRealPath());
        if (! $package['compatible']) {
            throw ValidationException::field('file', "{$package['label']} bu çatı sürümüyle uyumsuz.");
        }
        $update = $request->boolean('update');
        if ($package['installed'] !== null && ! $update) {
            throw new DomainException('km_package_installed', "{$package['label']} zaten kurulu (v{$package['installed']}).", 409, ['package' => $package]);
        }
        $result = ToolInstaller::fromZip($file->getRealPath(), $package['installed'] !== null);
        PageCache::flush();
        ModulePages::syncAll();
        $failed = array_values(array_filter($result['migrations'], static fn ($m) => ! $m['ok']));
        Activity::subject('tool', 0, $package['label']);
        Activity::with(['tool' => $package['key'], 'version' => $result['version'], 'updated' => $result['updated'], 'source' => 'zip']);

        return $this->index() + ['installed' => ['key' => $package['key'], 'version' => $result['version'], 'updated' => $result['updated'], 'failed' => array_column($failed, 'site')]];
    }

    /** Kurulu › Kaldır: paketin klasörü silinir; tabloları ve verisi kalır. */
    public function removePackage(string $key): array
    {
        self::mainOnly();
        self::adminOnly();
        $label = (string) (Extensions::loaded()[$key]->data['label'] ?? $key);
        ToolInstaller::remove($key);
        PageCache::flush();
        ModulePages::syncAll();
        Activity::subject('tool', 0, $label);
        Activity::with(['tool' => $key]);

        return $this->index();
    }

    /**
     * @param  array<string,ModuleDescriptor>  $optional
     * @return array<string,string> kurulu paket → katalogdaki daha yeni sürüm
     */
    private static function updates(array $optional): array
    {
        $out = [];
        foreach (Marketplace::tools() as $tool) {
            $installed = $optional[$tool['key']] ?? null;
            if ($installed !== null && ! $installed->framework() && version_compare((string) $tool['version'], $installed->version ?: '0', '>')) {
                $out[$tool['key']] = (string) $tool['version'];
            }
        }

        return $out;
    }

    private static function isAdmin(): bool
    {
        return (bool) request()->user()?->isAdmin();
    }

    /** Paket kurmak sunucuda kod çalıştırmaktır: ayar yetkisi yetmez (özel rol), yalnızca Yönetici. */
    private static function adminOnly(): void
    {
        if (! self::isAdmin()) {
            throw new DomainException('km_forbidden', 'Paketleri yalnızca Yönetici kurar, günceller ve kaldırır (paket sunucuda kod çalıştırır).', 403);
        }
    }

    private static function mainOnly(): void
    {
        if (! Sites::isMain()) {
            throw ValidationException::field('key', 'Paketler ana projede kurulur; bu projede Araç Pazarı\'ndan açılıp kapanır.');
        }
    }

    /** Keşfet › Yenile: topluluk kataloğunu hemen okur. */
    public function refreshCatalog(): array
    {
        Marketplace::refresh(true);

        return $this->index();
    }

    public function toggle(Request $request, string $key): array
    {
        $item = collect(Modules::catalog())->firstWhere('key', $key);
        if ($item === null) {
            throw ValidationException::field('key', 'Böyle bir araç yok.');
        }
        if (! $item['installed']) {
            throw ValidationException::field('key', "{$item['label']} bu projede kurulu değil; önce Keşfet'ten ekleyin.");
        }
        if ($item['kind'] === 'base') {
            throw ValidationException::field('key', "{$item['label']} temel bir yapı: projede hep açıktır (çatınınki profilden, paketinki kurulumla gelir).");
        }
        $enabled = (bool) ($this->input($request)['enabled'] ?? false);
        // Modülün modülü: takıldığı modül açık değilse açılamaz (önce o açılır).
        $catalog = collect(Modules::catalog())->keyBy('key');
        $missing = array_values(array_filter($item['requires'], static fn ($req) => ! ($catalog[$req]['enabled'] ?? false)));
        if ($enabled && $missing) {
            $labels = implode(', ', array_map(static fn ($req) => $catalog[$req]['label'] ?? $req, $missing));
            throw ValidationException::field('key', "{$item['label']} için önce {$labels} açılmalı.");
        }
        ModuleState::set($key, $enabled);
        // Kapalı aracın site sayfası 404 olur (Renderer::moduleOff): önbellekteki kopyası silinir.
        PageCache::flush();
        ModulePages::syncAll();
        Activity::subject('tool', 0, $item['label']);
        Activity::with(['tool' => $key, 'enabled' => $enabled]);

        return collect(Modules::catalog())->firstWhere('key', $key);
    }

    /**
     * Çatının aracını ekler (açık gelir; takıldığı kurulu olmayan modüller de) ya da panelden eklenmişse çıkarır.
     * Profilde (derlemede) olan araç çıkarılamaz, kapatılır; ona takılı kurulu araç varsa önce o çıkarılır.
     */
    public function install(Request $request, string $key): array
    {
        $catalog = collect(Modules::catalog())->keyBy('key');
        $item = $catalog[$key] ?? throw ValidationException::field('key', 'Böyle bir araç yok.');
        if ($item['source'] !== ModuleDescriptor::FRAMEWORK) {
            throw ValidationException::field('key', "{$item['label']} bir topluluk paketi: Keşfet'ten kurulur, Kurulu'dan kaldırılır.");
        }
        $add = filter_var($this->input($request)['installed'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $with = [];
        if ($add) {
            // Takıldığı modüller önce (zincir: Oteller → Rezervasyon → Mağaza).
            $chain = [];
            $walk = static function (string $k) use (&$walk, &$chain, $catalog): void {
                foreach ((array) ($catalog[$k]['requires'] ?? []) as $req) {
                    $walk($req);
                }
                if (! ($catalog[$k]['installed'] ?? false) && ! in_array($k, $chain, true)) {
                    $chain[] = $k;
                }
            };
            $walk($key);
            foreach ($chain as $k) {
                ModuleState::add($k, true);
            }
            // Kurulu ama kapatılmış takıldığı modül de açılır (yoksa araç çalışmaz).
            foreach ((array) $item['requires'] as $req) {
                if (! in_array($req, $chain, true) && ! ($catalog[$req]['enabled'] ?? false)) {
                    ModuleState::set($req, true);
                }
            }
            if (! in_array($key, $chain, true)) {
                ModuleState::set($key, true);
            }
            $with = array_values(array_map(static fn ($k) => $catalog[$k]['label'], array_diff($chain, [$key])));
        } else {
            if (! $item['added']) {
                throw ValidationException::field('key', "{$item['label']} projenin derlemesinde (profil); panelden çıkarılamaz, kapatılabilir.");
            }
            $blocking = array_values(array_filter($item['dependents'], static fn ($d) => $catalog[$d]['installed'] ?? false));
            if ($blocking) {
                $labels = implode(', ', array_map(static fn ($d) => $catalog[$d]['label'], $blocking));
                throw ValidationException::field('key', "{$item['label']} çıkarılamaz: önce {$labels} çıkarılmalı.");
            }
            ModuleState::add($key, false);
        }
        // Aracın site sayfaları açılır ya da 404 olur: önbellekteki kopyalar silinir.
        PageCache::flush();
        ModulePages::syncAll();
        Activity::subject('tool', 0, $item['label']);
        Activity::with(['tool' => $key, 'installed' => $add, 'with' => $with]);

        return ['items' => Modules::catalog(), 'with' => $with];
    }
}
