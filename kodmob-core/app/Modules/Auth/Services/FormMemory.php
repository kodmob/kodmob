<?php

namespace App\Modules\Auth\Services;

use App\Modules\Auth\Models\User;

/**
 * Form belleği (kişiye özel; `users.preferences`, anahtar `form_memory`): panelin formları kişinin daha önce yazdıklarını
 * hatırlar. Her form (`cad.bilgi`, `briefs.reply`…) için iki şey:
 *
 *   values   formun "kişinin varsayılanı" sayılan alanlarının son değeri (yeni kayıtta kendiliğinden dolar; ör. büro adı,
 *            mühendis, koordinat sistemi): yalnızca `defaults`'ta adı geçen alanlar
 *   history  alan başına son HISTORY farklı değer (yeniden yazarken öneri listesi; ör. il, ilçe, mahalle)
 *
 * Kişiye özeldir ve her cihazda aynıdır; projeye / kayda ait bilgi değil (o kaydın kendisinde saklanır). Gizli değer
 * (şifre, anahtar) belleğe yazılmamalı: çağıran alanları seçer.
 *
 *   FormMemory::get($user, 'cad.bilgi');                                  // { values: {...}, history: {...} }
 *   FormMemory::remember($user, 'cad.bilgi', ['il' => 'Adana', 'buro' => 'X'], defaults: ['buro']);
 *   FormMemory::forget($user, 'cad.bilgi');
 */
final class FormMemory
{
    public const KEY = 'form_memory';

    public const FORM = '/^[a-z0-9][a-z0-9._-]{0,59}$/';

    public const FIELD = '/^[A-Za-z0-9_.-]{1,60}$/';

    /** Alan başına geçmiş, form başına alan, kişi başına form, değer boyu. */
    public const HISTORY = 8;

    public const FIELDS = 60;

    public const FORMS = 30;

    public const LENGTH = 300;

    /** @return array{values: array<string,string>, history: array<string,list<string>>} */
    public static function get(User $user, string $form): array
    {
        $f = self::all($user)[$form] ?? [];

        return ['values' => (array) ($f['values'] ?? []), 'history' => (array) ($f['history'] ?? [])];
    }

    /**
     * Değerleri hatırlar: boş olmayan her değer alanın geçmişinin başına (tekrar etmez), `defaults`'taki alanların son
     * değeri varsayılan olur (boş gönderilen varsayılan silinir). Döner: formun yeni belleği.
     *
     * @param  array<array-key,mixed>  $values  istekten (JSON'da "1" gibi alan adı PHP'de tam sayı anahtar olur)
     * @param  list<string>  $defaults
     * @return array{values: array<string,string>, history: array<string,list<string>>}
     */
    public static function remember(User $user, string $form, array $values, array $defaults = []): array
    {
        $all = self::all($user);
        $f = $all[$form] ?? ['values' => [], 'history' => []];
        $varsayilan = array_flip($defaults);
        foreach ($values as $field => $value) {
            if (! is_string($field) || ! preg_match(self::FIELD, $field) || ! (is_string($value) || is_numeric($value))) {
                continue;
            }
            $value = mb_substr(trim((string) $value), 0, self::LENGTH);
            if (isset($varsayilan[$field])) {
                if ($value === '') {
                    unset($f['values'][$field]);
                } else {
                    $f['values'][$field] = $value;
                }
            }
            if ($value === '') {
                continue;
            }
            $gecmis = array_values(array_filter((array) ($f['history'][$field] ?? []), static fn ($v) => $v !== $value));
            array_unshift($gecmis, $value);
            $f['history'][$field] = array_slice($gecmis, 0, self::HISTORY);
        }
        // sınırlar: en son kullanılan alanlar ve formlar kalır
        $f['history'] = array_slice((array) $f['history'], -self::FIELDS, null, true);
        $f['values'] = array_slice((array) $f['values'], -self::FIELDS, null, true);
        unset($all[$form]);
        $all[$form] = $f;
        UserPreferences::set($user, self::KEY, array_slice($all, -self::FORMS, null, true));

        return ['values' => $f['values'], 'history' => $f['history']];
    }

    public static function forget(User $user, string $form): void
    {
        $all = self::all($user);
        unset($all[$form]);
        $all ? UserPreferences::set($user, self::KEY, $all) : UserPreferences::forget($user, self::KEY);
    }

    /** @return array<string,array> */
    private static function all(User $user): array
    {
        $v = UserPreferences::get($user, self::KEY);

        return is_array($v) ? $v : [];
    }
}
