<?php

namespace App\Core\Content;

use Closure;

/**
 * Kayıt sahipleri (üyenin kaydı): çatı sahibin tablosunu bilmez; sahibi tanımlayan modül kaydeder (6.0'da kişi,
 * `user`: Modules\Users boot(); 6.0 öncesinin `member`'ı kişiye bulunur, LEGACY):
 *
 * - `names`: kimliklerden adlar (panel listesi ve formunda "Üye: Ayşe Y.");
 * - `key` / `find`: yedekte sahibin kimlik yerine taşınan anahtarı (e-postanın özeti) ve geri yüklemede anahtardan bu
 *   sitedeki kimlik. Kimlik taşınmaz: başka sitede (ya da üyeler geri yüklenmediyse) aynı kimlik başka üyedir.
 */
final class Owners
{
    /** Eski sahip türü → bugünkü (kaynağı kayıtlı değilse): 6.0'da üye kişi oldu (K8). */
    private const LEGACY = ['member' => 'user'];

    /** @var array<string,array{names:Closure,key:?Closure,find:?Closure}> */
    private static array $resolvers = [];

    /** Yeni açılış (AppServiceProvider): kaynakları modüllerin boot()'u yeniden yazar; kapanan modülünki kalmaz. */
    public static function reset(): void
    {
        self::$resolvers = [];
    }

    /**
     * @param  Closure(list<int>):array<int,string>  $names
     * @param  (Closure(int):?string)|null  $key
     * @param  (Closure(list<string>):array<string,int>)|null  $find  anahtarlar → bu sitedeki kimlikler (bulunanlar)
     */
    public static function register(string $type, Closure $names, ?Closure $key = null, ?Closure $find = null): void
    {
        self::$resolvers[$type] = ['names' => $names, 'key' => $key, 'find' => $find];
    }

    /**
     * @param  list<array{type:string,id:int}>  $owners
     * @return array<string,string> "tür:kimlik" → ad (bulunamayan yok)
     */
    public static function names(array $owners): array
    {
        $byType = [];
        foreach ($owners as $owner) {
            $byType[$owner['type']][$owner['id']] = true;
        }
        $out = [];
        foreach ($byType as $type => $ids) {
            $resolver = self::$resolvers[$type]['names'] ?? null;
            foreach ($resolver ? $resolver(array_keys($ids)) : [] as $id => $name) {
                $out[$type.':'.$id] = $name;
            }
        }

        return $out;
    }

    /** @return array{type:string,id:int,name:string}|null */
    public static function of(Record $record): ?array
    {
        if ($record->ownerType === null || $record->ownerId === null) {
            return null;
        }
        $name = self::names([['type' => $record->ownerType, 'id' => $record->ownerId]])[$record->ownerType.':'.$record->ownerId] ?? '';

        return ['type' => $record->ownerType, 'id' => $record->ownerId, 'name' => $name !== '' ? $name : '(silinmiş üye)'];
    }

    /** Yedekteki sahip: tür ve anahtar (sahip silinmişse ya da anahtarı yoksa null). @return array{type:string,key:string}|null */
    public static function export(Record $record): ?array
    {
        $key = $record->ownerType !== null && $record->ownerId !== null ? (self::$resolvers[$record->ownerType]['key'] ?? null) : null;
        $value = $key ? $key((int) $record->ownerId) : null;

        return $value !== null ? ['type' => (string) $record->ownerType, 'key' => $value] : null;
    }

    /**
     * Geri yüklemede yedekteki sahiplerin bu sitedeki kimlikleri (bulunamayan yok: kayıt sahipsiz kalır).
     *
     * @param  array<int,mixed>  $owners  kayıt kimliği → yedekteki sahip (['type', 'key'])
     * @return array<int,array{type:string,id:int}> kayıt kimliği → sahip
     */
    public static function find(array $owners): array
    {
        $keys = [];
        foreach ($owners as $id => $owner) {
            if (is_array($owner) && is_string($owner['type'] ?? null) && is_string($owner['key'] ?? null)) {
                // 6.0 öncesinin yedeğindeki üye (Site üyeliği paketi, 6.0'da emekli) artık kişi: anahtar biçimi aynı.
                if (! isset(self::$resolvers[$owner['type']]) && isset(self::LEGACY[$owner['type']])) {
                    $owners[$id]['type'] = $owner['type'] = self::LEGACY[$owner['type']];
                }
                $keys[$owner['type']][$owner['key']] = true;
            }
        }
        $found = [];
        foreach ($keys as $type => $wanted) {
            $find = self::$resolvers[$type]['find'] ?? null;
            $found[$type] = $find ? $find(array_keys($wanted)) : [];
        }
        $out = [];
        foreach ($owners as $id => $owner) {
            $ownerId = is_array($owner) ? ($found[$owner['type'] ?? ''][$owner['key'] ?? ''] ?? null) : null;
            if ($ownerId !== null) {
                $out[$id] = ['type' => (string) $owner['type'], 'id' => $ownerId];
            }
        }

        return $out;
    }
}
