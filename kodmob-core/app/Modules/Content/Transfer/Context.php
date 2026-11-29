<?php

namespace App\Modules\Content\Transfer;

use App\Core\Content\ContentType;
use App\Core\Content\Locales;
use App\Core\Content\Types;
use App\Modules\Media\MediaLibrary;
use Illuminate\Support\Facades\DB;

/**
 * Aktarımın ortak bağlamı: kimlikleri iki sitede de aynı olan **taşınabilir** biçime çevirir ve geri çevirir.
 *
 * - Görsel: kimlik ↔ dosya adı (`ref`). Dışa aktarmada kullanılan görseller pakete (adres, dosya, alt metinler) girer;
 *   içe aktarmada aynı dosya adı hedefte varsa o, yoksa paketteki adresten indirilir.
 * - Gövdedeki görseller (`<img src>`): `km-media:<dosya>` işaretiyle; hedefte o görselin adresine çevrilir.
 * - İçerik bağı: kimlik ↔ `<tür>:<anahtar>` (ContentUnit::keyOf). Bağlanan kayıt hedefte yoksa bağ boş kalır.
 *
 * Dosya ile hedefteki satırlar aynı biçimde olduğu için plan (eklenecek / güncellenecek / aynı) görsel indirmeden kesin
 * çıkar.
 */
final class Context
{
    /** @var array<string,array{url:string,file:string,alts?:array<string,string>}> paketteki (yüklenen dosyadan: alanlar eksik olabilir) görseller (dosya adı → bilgi) */
    public array $media = [];

    /** @var array<string,int> içe aktarmada çözülen görseller */
    private array $resolved = [];

    /** @var array<string,array<string,int>> tür adı → anahtar → hedefteki kimlik */
    private array $contentIds = [];

    /** @var array{reused:int,downloaded:int,failed:list<string>} */
    public array $mediaReport = ['reused' => 0, 'downloaded' => 0, 'failed' => []];

    /** Dışa aktarmada görseli pakete ekler (false: yalnızca karşılaştırma, pakete eklemez). */
    public function __construct(public readonly bool $collect = true) {}

    // ------------------------------------------------------------------ görsel

    public function mediaRef(int $id): string
    {
        if ($id <= 0 || ! ($row = MediaLibrary::find($id))) {
            return '';
        }
        $file = (string) $row['file'];
        if ($this->collect && ! isset($this->media[$file])) {
            $this->media[$file] = ['url' => url(MediaLibrary::url($row, $file)), 'file' => $file, 'alts' => $row['alts']];
        }

        return $file;
    }

    public function mediaId(string $ref): int
    {
        if ($ref === '') {
            return 0;
        }
        if (isset($this->resolved[$ref])) {
            return $this->resolved[$ref];
        }
        $id = (int) DB::table('media')->where('file', $ref)->orderBy('id')->value('id');
        if ($id) {
            $this->mediaReport['reused']++;
        } elseif (isset($this->media[$ref]['url'])) {
            try {
                $id = (new MediaLibrary)->storeUrl($this->media[$ref]['url'], 'transfer');
                $alts = array_filter((array) ($this->media[$ref]['alts'] ?? []));
                if ($alts) {
                    MediaLibrary::saveAlts($id, $alts);
                }
                $this->mediaReport['downloaded']++;
            } catch (\Throwable) {
                $this->mediaReport['failed'][] = $ref;
            }
        }

        return $this->resolved[$ref] = $id;
    }

    /** Gövdedeki görsellerin adresi → `km-media:<dosya>` (kitaplıktaki bir görselse). */
    public function portableHtml(string $html): string
    {
        return (string) preg_replace_callback('/(<img\b[^>]*\bsrc=")([^"]+)(")/i', function ($m) {
            $file = basename((string) parse_url(html_entity_decode($m[2]), PHP_URL_PATH));
            $id = $file !== '' ? (int) DB::table('media')->where('file', $file)->value('id') : 0;

            return $id ? $m[1].'km-media:'.$this->mediaRef($id).$m[3] : $m[0];
        }, $html);
    }

    /** `km-media:<dosya>` → bu sitedeki görselin adresi (indirilemezse işaret kalkar, görsel boş). */
    public function restoreHtml(string $html): string
    {
        return (string) preg_replace_callback('/km-media:([^"\s]+)/', function ($m) {
            $id = $this->mediaId($m[1]);
            $row = $id ? MediaLibrary::find($id) : null;

            return $row ? MediaLibrary::url($row, (string) $row['file']) : '';
        }, $html);
    }

    // ------------------------------------------------------------------ içerik bağı

    /** Kayıt türü (`km_project`) + kimlik → `projects:ana-sayfa-projesi`. */
    public function contentRef(string $postType, int $id): string
    {
        $type = self::typeOf($postType);
        if (! $type || $id <= 0) {
            return '';
        }
        $key = array_search($id, $this->idsOf($type), true);

        return $key === false ? '' : self::typeName($type).':'.$key;
    }

    public function contentId(string $ref): int
    {
        [$name, $key] = array_pad(explode(':', $ref, 2), 2, '');
        $type = Types::all()[$name] ?? null;

        return $type ? ($this->idsOf($type)[$key] ?? 0) : 0;
    }

    /** İçe aktarmada yeni yazılan kaydı bağ çözümüne ekler. */
    public function remember(ContentType $type, string $key, int $id): void
    {
        $this->idsOf($type);
        $this->contentIds[self::typeName($type)][$key] = $id;
    }

    /** @return array<string,int> anahtar → kimlik (hedefteki, çöpte olmayan) */
    public function idsOf(ContentType $type): array
    {
        $name = self::typeName($type);
        if (! isset($this->contentIds[$name])) {
            $this->contentIds[$name] = [];
            foreach ($type->records(false) as $record) {
                $this->contentIds[$name][ContentUnit::keyOf($type, $record->data, $record->id)] = $record->id;
            }
        }

        return $this->contentIds[$name];
    }

    public static function typeOf(string $postType): ?ContentType
    {
        foreach (Types::all() as $type) {
            if ($type->postType() === $postType || $type->postType() === 'km_'.$postType) {
                return $type;
            }
        }

        return null;
    }

    public static function typeName(ContentType $type): string
    {
        return (string) array_search($type, Types::all(), true);
    }

    public static function defaultLocale(): string
    {
        return Locales::default();
    }
}
