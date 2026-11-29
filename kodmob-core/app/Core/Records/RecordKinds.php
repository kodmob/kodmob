<?php

namespace App\Core\Records;

use App\Core\Modules;

/**
 * Modüllerin kayıt türleri (içerik türü olmayan kayıtlar; ör. talep): modül `boot()`'unda bir kez tanımlar, çekirdeğin
 * genel ekranları bu kayıttan okur, modülün adını bilmez:
 *
 * - Silinenler ve genel "Sil" (Modules\Records): tablo, silme yetkisi, kalıcı silme (`purge`);
 * - canlı tablo güncellemesi (Modules\Live\Changes): görme yetkisi, yeni kayıt doğuran olaylar (`created`);
 * - İşlem Geçmişi'nin "Kayıt" bağlantısı (Modules\History\SubjectLinks): etiket, panel sayfası ve kimlik parametresi.
 *
 *   RecordKinds::define('brief', 'Talep', table: 'briefs', view: 'km_view_briefs', delete: 'km_delete_briefs',
 *       purge: static fn (int $id) => (new PurgeBriefs)->one($id), route: 'briefs', created: ['brief.received'], module: 'briefs');
 *
 * Modül kapalıyken türü yoktur (`module`).
 */
final class RecordKinds
{
    /** @var array<string,array{label:string,table:string,view:string,delete:string,purge:?\Closure,route:?string,id:string,created:list<string>,module:?string,aliases:list<string>,title:string,note:string,deleted:string}> */
    private static array $kinds = [];

    /**
     * @param  \Closure(int):bool|null  $purge  kalıcı siler (Silinenler'e düşmez); null: kayıt çöpe gitmez, silinemez
     * @param  list<string>  $created  yeni kayıt doğuran olay türleri (canlı güncellemede "yeni satır")
     * @param  list<string>  $aliases  panel adresindeki ad (`briefs` → `brief`)
     * @param  string  $title  kaydın adının sütunu (silme penceresi, Silinenler)
     * @param  string  $note  silme penceresinin notu (ör. "Kişisel veri silinir (KVKK silme talebi).")
     * @param  string  $deleted  kalıcı silinince gösterilen mesaj
     */
    public static function define(string $kind, string $label, string $table, string $view, string $delete, ?\Closure $purge = null, ?string $route = null, string $id = 'id', array $created = [], ?string $module = null, array $aliases = [], string $title = 'title', string $note = '', string $deleted = 'Kayıt kalıcı olarak silindi.'): void
    {
        self::$kinds[$kind] = compact('label', 'table', 'view', 'delete', 'purge', 'route', 'id', 'created', 'module', 'aliases', 'title', 'note', 'deleted');
    }

    /** @return array<string,array{label:string,table:string,view:string,delete:string,purge:?\Closure,route:?string,id:string,created:list<string>,module:?string,aliases:list<string>,title:string,note:string,deleted:string}> */
    public static function all(): array
    {
        return array_filter(self::$kinds, static fn (array $k) => $k['module'] === null || Modules::enabled($k['module']));
    }

    public static function get(string $kind): ?array
    {
        return self::all()[$kind] ?? null;
    }

    /** Panel adresindeki ad (`briefs`) → kayıt türü (`brief`); bilinmiyorsa olduğu gibi. */
    public static function resolve(string $name): string
    {
        foreach (self::all() as $kind => $def) {
            if (in_array($name, $def['aliases'], true)) {
                return $kind;
            }
        }

        return $name;
    }

    /** Uygulama açılırken (modüller yeniden tanımlar). */
    public static function reset(): void
    {
        self::$kinds = [];
    }
}
