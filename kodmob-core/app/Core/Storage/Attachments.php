<?php

namespace App\Core\Storage;

use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Settings\SettingsService;
use App\Core\Support\Clock;
use App\Core\Support\UserNames;
use App\Modules\Auth\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Dosya ekleri: bir kayda bağlı dosyalar (PDF, çizim, ölçüm, tablo…). Dosya bağlanabilen kaydı modül kaydeder:
 *
 *     Attachments::subject('task', 'Görev',
 *         view: fn (User $u, int $id) => …görebilir mi…,
 *         edit: fn (User $u, int $id) => …ekleyip silebilir mi…);
 *
 * Kurallar: uzantı izin listesinde (Ayarlar › Dosyalar `files.extensions`; çalıştırılabilir ve tarayıcıda betik
 * çalıştırabilen türler her zaman yasak), boyut `files.max_mb`; dosya web kökünün dışında rastgele adla saklanır, indirme
 * her zaman `attachment` (tarayıcı içinde açılmaz) ve yetkiyle. Kayıt silinince modül `purge($type, $id)` çağırır.
 */
final class Attachments
{
    public const EXTENSIONS = 'extensions';

    public const MAX_MB = 'max_mb';

    public const DEFAULT_EXTENSIONS = 'pdf,jpg,jpeg,png,webp,dwg,dxf,ncn,txt,csv,xlsx,xls,docx,doc,kml,kmz,geojson,json,gpx,shp,dbf,shx,prj,zip';

    /** Hiçbir ayarla açılmayan uzantılar (sunucuda ya da tarayıcıda çalışabilir). */
    public const BLOCKED = ['php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'php8', 'pht', 'cgi', 'pl', 'py', 'sh', 'exe', 'bat', 'cmd', 'com',
        'js', 'mjs', 'html', 'htm', 'xhtml', 'shtml', 'svg', 'svgz', 'xml', 'hta', 'htaccess', 'jar', 'msi', 'dll', 'vbs', 'ps1', 'asp', 'aspx', 'jsp'];

    /** @var array<string,array{label:string,view:\Closure,edit:\Closure}> */
    private static array $subjects = [];

    public static function subject(string $type, string $label, \Closure $view, \Closure $edit): void
    {
        self::$subjects[$type] = compact('label', 'view', 'edit');
    }

    public static function reset(): void
    {
        self::$subjects = [];
    }

    public static function has(string $type): bool
    {
        return isset(self::$subjects[$type]);
    }

    public static function root(): string
    {
        return storage_path('app/attachments');
    }

    /** @return list<string> izinli uzantılar (ayardan; yasaklılar düşer) */
    public static function extensions(): array
    {
        $raw = (string) (SettingsService::instance()->get('files.'.self::EXTENSIONS) ?: self::DEFAULT_EXTENSIONS);
        $list = array_filter(array_map(static fn ($e) => strtolower(trim($e, " .\t")), explode(',', $raw)));

        return array_values(array_diff(array_unique($list), self::BLOCKED));
    }

    public static function maxBytes(): int
    {
        return max(1, (int) SettingsService::instance()->get('files.'.self::MAX_MB)) * 1024 * 1024;
    }

    public static function authorize(User $user, string $type, int $id, bool $edit = false): void
    {
        $subject = self::$subjects[$type] ?? throw NotFoundException::message('Bu kayda dosya eklenemez.');
        if (! ($subject[$edit ? 'edit' : 'view'])($user, $id)) {
            throw new DomainException('km_forbidden', $edit ? 'Bu kayda dosya ekleme ya da silme yetkiniz yok.' : 'Bu kaydın dosyalarını görme yetkiniz yok.', 403);
        }
    }

    /** @return list<array<string,mixed>> */
    public static function list(string $type, int $id): array
    {
        $rows = DB::table('attachments')->where('subject_type', $type)->where('subject_id', $id)->orderByDesc('id')->limit(500)->get()->map(static fn ($r) => (array) $r)->all();
        $names = UserNames::map(array_column($rows, 'user_id'));

        return array_map(static fn (array $r) => self::present($r, $names), $rows);
    }

    /** @param array<int,string> $names */
    private static function present(array $r, array $names = []): array
    {
        return [
            'id' => (int) $r['id'],
            'name' => (string) $r['name'],
            'mime' => (string) $r['mime'],
            'size' => (int) $r['size'],
            'ext' => strtolower(pathinfo((string) $r['name'], PATHINFO_EXTENSION)),
            'sha256' => (string) $r['sha256'],
            'user' => $r['user_id'] !== null ? ($names[(int) $r['user_id']] ?? UserNames::of((int) $r['user_id'])) : null,
            'created_at' => Clock::local((string) $r['created_at']),
        ];
    }

    /** Dosyayı doğrular, saklar, kaydeder. */
    public static function store(User $user, string $type, int $id, ?UploadedFile $file): array
    {
        if (! $file || ! $file->isValid()) {
            throw ValidationException::field('file', 'Dosya yüklenemedi (boyut sunucunun sınırını aşmış olabilir).');
        }
        $name = self::cleanName($file->getClientOriginalName());
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($ext === '' || ! in_array($ext, self::extensions(), true)) {
            throw ValidationException::field('file', 'Bu dosya türüne izin verilmiyor. İzinli türler Ayarlar › Dosyalar\'da.');
        }
        if ((int) $file->getSize() > self::maxBytes()) {
            throw ValidationException::field('file', 'Dosya çok büyük. En büyük boyut Ayarlar › Dosyalar\'da.');
        }
        $dir = Clock::moment()->format('Y/m');
        $stored = $dir.'/'.Str::random(40).'.'.$ext;
        @mkdir(self::root().'/'.$dir, 0775, true);
        $file->move(self::root().'/'.$dir, basename($stored));
        $path = self::root().'/'.$stored;
        $row = [
            'subject_type' => $type, 'subject_id' => $id, 'name' => $name, 'path' => $stored,
            'mime' => mb_substr((string) ($file->getClientMimeType() ?: 'application/octet-stream'), 0, 120),
            'size' => (int) filesize($path), 'sha256' => (string) hash_file('sha256', $path),
            'user_id' => (int) $user->id, 'created_at' => Clock::now(),
        ];
        $row['id'] = (int) DB::table('attachments')->insertGetId($row);

        return self::present($row, [(int) $user->id => $user->display_name ?: $user->username]);
    }

    /** @return array<string,mixed> satır (path dahil; yalnızca sunucuda kullanılır) */
    public static function find(int $attachmentId): array
    {
        $row = DB::table('attachments')->where('id', $attachmentId)->first();
        if (! $row) {
            throw NotFoundException::for('attachment', $attachmentId, 'Dosya bulunamadı.');
        }

        return (array) $row;
    }

    public static function absolute(array $row): string
    {
        $path = self::root().'/'.ltrim((string) $row['path'], '/');
        // Yol kökün dışına çıkamaz (kayıt elle bozulduysa).
        if (str_contains((string) $row['path'], '..') || ! is_file($path)) {
            throw NotFoundException::message('Dosya diskte bulunamadı.');
        }

        return $path;
    }

    public static function delete(array $row): void
    {
        DB::table('attachments')->where('id', (int) $row['id'])->delete();
        $path = self::root().'/'.ltrim((string) $row['path'], '/');
        if (! str_contains((string) $row['path'], '..') && is_file($path)) {
            @unlink($path);
        }
    }

    /** Kayıt silinince bütün dosyaları (modül çağırır). @return int silinen */
    public static function purge(string $type, int $id): int
    {
        $rows = DB::table('attachments')->where('subject_type', $type)->where('subject_id', $id)->get()->map(static fn ($r) => (array) $r)->all();
        foreach ($rows as $row) {
            self::delete($row);
        }

        return count($rows);
    }

    /** Görünen ad: yol, denetim karakteri ve tırnak yok; en çok 190 karakter (uzantı korunur). */
    public static function cleanName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F"<>:|?*]+/u', '', $name), ' .');
        if ($name === '') {
            $name = 'dosya';
        }
        if (mb_strlen($name) > 190) {
            $ext = pathinfo($name, PATHINFO_EXTENSION);
            $name = mb_substr(pathinfo($name, PATHINFO_FILENAME), 0, 180 - mb_strlen($ext)).($ext !== '' ? '.'.$ext : '');
        }

        return $name;
    }
}
