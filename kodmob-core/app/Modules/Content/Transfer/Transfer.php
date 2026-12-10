<?php

namespace App\Modules\Content\Transfer;

use App\Core\Content\PageCache;
use App\Core\Content\Types;
use App\Core\Exceptions\DomainException;
use App\Core\Http\MessageCatalog;
use App\Modules\Content\Backup;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Aktarım (docs/aktarim-raporu.md): içerik türlerinin, blogun, modül verisinin ve site düzeyindeki verinin (ayarlar,
 * sayfa düzeni, SEO, yasal metinler, sayfa metinleri) **seçerek ve birleştirerek** başka siteye taşınması. Tam yedekten
 * (Backup) farkı: yalnızca seçilen birimler; hedefte aynı anahtarlı satır güncellenir, yoksa eklenir, dosyada olmayana
 * dokunulmaz (K1); iki tarafta değişmişse dosyadaki geçer (K2), plan bunları ayrıca gösterir.
 */
final class Transfer
{
    public const FORMAT = 'kodmob-transfer';

    public const VERSION = 1;

    /** @var array<string,Closure():Unit> modüllerin birimleri (boot()'ta kaydedilir; modül kapalıyken yok) */
    private static array $registered = [];

    /** Planda birim başına gösterilen örnek anahtar sayısı. */
    private const SAMPLES = 5;

    /** Modülün aktarım birimi (modülün boot()'unda; ör. blog yazıları). */
    public static function register(string $key, Closure $make): void
    {
        self::$registered[$key] = $make;
    }

    /** @return array<string,Unit> yazılış sırasıyla: önce ayarlar ve içerik, sonra ona bağlananlar (düzen, modül verisi) */
    public static function units(): array
    {
        $units = [new SettingsUnit];
        foreach (Types::all() as $name => $type) {
            $units[] = new ContentUnit($type, (string) $name);
        }
        // Modüllerin kaydettiği birimler (ör. blog yazıları): içerikten sonra, ona bağlananlardan önce.
        foreach (self::$registered as $make) {
            $units[] = $make();
        }
        array_push($units, new LayoutsUnit, new SeoUnit, new LegalUnit, new TextsUnit);
        foreach (Backup::parts() as $part) {
            if ($part->transferable()) {
                $units[] = new PartUnit($part);
            }
        }
        $out = [];
        foreach ($units as $unit) {
            $out[$unit->key()] = $unit;
        }

        return $out;
    }

    /** Panelin seçim listesi. @return list<array{key:string,label:string,group:string,personal:bool,count:int}> */
    public static function catalog(): array
    {
        $ctx = new Context(false);

        return array_values(array_map(static fn (Unit $u) => [
            'key' => $u->key(), 'label' => MessageCatalog::text($u->label()), 'group' => $u->group(), 'personal' => $u->personal(), 'count' => count($u->rows($ctx)),
        ], self::units()));
    }

    /**
     * @param  list<string>  $only  birim anahtarları (boş: kişisel olmayan hepsi)
     * @return array<string,mixed> aktarım dosyası
     */
    public function export(array $only = [], bool $personal = false): array
    {
        $ctx = new Context(true);
        $units = [];
        foreach ($this->selected(self::units(), $only, $personal) as $key => $unit) {
            $rows = $unit->rows($ctx);
            $units[$key] = ['label' => $unit->label(), 'group' => $unit->group(), 'personal' => $unit->personal(), 'count' => count($rows), 'rows' => (object) $rows];
        }

        return [
            'format' => self::FORMAT,
            'version' => self::VERSION,
            'created' => now()->utc()->format(DATE_ATOM),
            'site' => url('/'),
            'units' => (object) $units,
            'media' => (object) $ctx->media,
        ];
    }

    /**
     * Kuru çalıştırma: birim başına eklenecek / güncellenecek / aynı; `newer`: hedefte dosyadan sonra değişmiş olanlar
     * (güncellenecekler içinde; dosyadaki geçer, K2). Bilinmeyen birim (modül bu sitede yok) `skipped`.
     *
     * @return array{units:list<array<string,mixed>>,skipped:list<string>,source:string,created:string}
     */
    public function plan(array $package, array $only = [], bool $personal = false): array
    {
        $this->validate($package);
        $created = (string) $package['created'];
        $ctx = new Context(false);
        $units = self::units();
        $out = [];
        $skipped = [];
        foreach ((array) $package['units'] as $key => $data) {
            $unit = $units[$key] ?? null;
            if (! $unit) {
                $skipped[] = (string) ($data['label'] ?? $key);

                continue;
            }
            if (($only && ! in_array($key, $only, true)) || ($unit->personal() && ! $personal)) {
                continue;
            }
            $current = $unit->rows($ctx);
            $plan = ['key' => $key, 'label' => MessageCatalog::text($unit->label()), 'group' => $unit->group(), 'add' => 0, 'update' => 0, 'same' => 0, 'newer' => 0, 'samples' => ['add' => [], 'update' => []]];
            foreach ((array) ($data['rows'] ?? []) as $rowKey => $row) {
                $kind = $this->compare($unit, (string) $rowKey, (array) $row, $current);
                $plan[$kind]++;
                if ($kind !== 'same' && count($plan['samples'][$kind]) < self::SAMPLES) {
                    $plan['samples'][$kind][] = (string) $rowKey;
                }
                // Hedefteki tarih sitenin saatiyle, dosyanınki UTC: zaman olarak karşılaştırılır.
                $changed = strtotime((string) ($current[$rowKey]['_updated'] ?? '')) ?: 0;
                if ($kind === 'update' && $changed > (strtotime($created) ?: PHP_INT_MAX)) {
                    $plan['newer']++;
                }
            }
            $out[] = $plan;
        }

        return ['units' => $out, 'skipped' => $skipped, 'source' => (string) ($package['site'] ?? ''), 'created' => $created];
    }

    /**
     * Yazar: önce anlık yedek (geri alınabilir), sonra tek işlemde birim birim; önbellek temizlenir.
     *
     * @return array{units:array<string,array{add:int,update:int,same:int}>,media:array<string,mixed>,snapshot:string,skipped:list<string>}
     */
    public function import(array $package, array $only = [], bool $personal = false): array
    {
        $this->validate($package);
        $snapshot = (new Backup)->snapshot('aktarım öncesi');
        $ctx = new Context(false);
        $ctx->media = array_map(static fn ($m) => (array) $m, (array) ($package['media'] ?? []));
        $result = [];
        $skipped = [];
        DB::transaction(function () use ($package, $only, $personal, $ctx, &$result, &$skipped) {
            $data = (array) $package['units'];
            foreach ($data as $key => $u) {
                if (! isset(self::units()[$key])) {
                    $skipped[] = (string) ($u['label'] ?? $key);
                }
            }
            // Sitenin sırasıyla (bağlananlar bağlandıklarından sonra).
            foreach (self::units() as $key => $unit) {
                if (! isset($data[$key]) || ($only && ! in_array($key, $only, true)) || ($unit->personal() && ! $personal)) {
                    continue;
                }
                $current = $unit->rows(new Context(false));
                $counts = ['add' => 0, 'update' => 0, 'same' => 0];
                foreach ((array) ($data[$key]['rows'] ?? []) as $rowKey => $row) {
                    $kind = $this->compare($unit, (string) $rowKey, (array) $row, $current);
                    $counts[$kind]++;
                    if ($kind !== 'same') {
                        $unit->write((string) $rowKey, (array) $row, $kind === 'update', $ctx);
                    }
                }
                $unit->finish($ctx);
                $result[$key] = $counts;
            }
        });
        PageCache::flush();

        return ['units' => $result, 'media' => $ctx->mediaReport, 'snapshot' => $snapshot, 'skipped' => $skipped];
    }

    /** Dosyayı okur (JSON). */
    public static function decode(string $json): array
    {
        $package = json_decode($json, true);
        if (! is_array($package)) {
            throw new DomainException('transfer_invalid', 'Dosya okunamadı: aktarım dosyası (JSON) değil.');
        }

        return $package;
    }

    /** @return 'add'|'update'|'same' */
    private function compare(Unit $unit, string $key, array $row, array $current): string
    {
        if (! array_key_exists($key, $current)) {
            return 'add';
        }

        return self::canonical($unit->comparable($row)) === self::canonical($unit->comparable((array) $current[$key])) ? 'same' : 'update';
    }

    /** Karşılaştırma için kararlı JSON (anahtar sırası, sayı / metin farkı yok). */
    private static function canonical(mixed $value): string
    {
        $normalize = static function ($v) use (&$normalize) {
            if (is_array($v)) {
                if (! array_is_list($v)) {
                    ksort($v);
                }

                return array_map($normalize, $v);
            }

            return is_bool($v) ? (int) $v : (is_scalar($v) ? (string) $v : $v);
        };

        return (string) json_encode($normalize($value), JSON_UNESCAPED_UNICODE);
    }

    /** @param array<string,Unit> $units */
    private function selected(array $units, array $only, bool $personal): array
    {
        return array_filter($units, static fn (Unit $u, string $key) => ($only ? in_array($key, $only, true) : ! $u->personal()) && (! $u->personal() || $personal), ARRAY_FILTER_USE_BOTH);
    }

    private function validate(array $package): void
    {
        if (($package['format'] ?? '') !== self::FORMAT) {
            throw new DomainException('transfer_format', 'Bu bir aktarım dosyası değil (tam yedek ise Yedekler\'den geri yükleyin).');
        }
        if ((int) ($package['version'] ?? 0) > self::VERSION) {
            throw new DomainException('transfer_version', 'Aktarım dosyası bu sürümden yeni: önce Kodmob\'u güncelleyin.');
        }
        if (! is_array($package['units'] ?? null)) {
            throw new DomainException('transfer_invalid', 'Aktarım dosyasında birim yok.');
        }
    }
}
