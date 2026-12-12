<?php

namespace App\Core\Http;

use App\Core\Exceptions\ValidationException;
use Illuminate\Http\Request;

/**
 * Kronolojik akışların (`cursor` ara katmanı) ortak sorgusu: `cursor` (bir önceki yanıtın `next`'i; yoksa baştan) ve
 * `limit` (bir yanıtta en çok kaç satır). İmleç istemci için opaktır: son satırın sıralama değerleri, base64url JSON
 * (CursorResult üretir ve çözer). Değerler yalnızca kişinin zaten süzülmüş sorgusunda karşılaştırmaya girer; imzası
 * gerekmez.
 */
final class CursorQuery
{
    public const MAX_LIMIT = 100;

    /** @param  list<scalar|null>|null  $after  son görülen satırın sıralama değerleri (null: baştan) */
    public function __construct(
        public readonly ?array $after = null,
        public readonly int $limit = 20,
    ) {}

    /**
     * İsteğin sorgusu. `cursor` ara katmanından geçen uçta onun doğrulayıp bağladığı sorgu döner (varsayılan boyu rota
     * verir, `cursor:30`); geçmeyende istekten okunur (çözülemeyen imleç baştan sayılır).
     */
    public static function fromRequest(Request $request, int $defaultLimit = 20): self
    {
        $bound = $request->attributes->get(self::class);
        if ($bound instanceof self) {
            return $bound;
        }
        $token = $request->query('cursor');

        return new self(
            is_string($token) && $token !== '' ? self::decode($token) : null,
            min(self::MAX_LIMIT, max(1, (int) ($request->query('limit') ?? $defaultLimit))),
        );
    }

    /** `cursor` ara katmanı: sayı olmayan `limit` ve çözülemeyen imleç 422; sınırı aşan boy MAX_LIMIT'e iner. */
    public static function strict(Request $request, int $defaultLimit = 20): self
    {
        $errors = [];
        $limit = $request->query('limit');
        if ($limit !== null && (! is_string($limit) || ! ctype_digit($limit) || (int) $limit < 1 || strlen($limit) > 9)) {
            $errors['limit'] = 'Pozitif bir tam sayı olmalı.';
        }
        $token = $request->query('cursor');
        if ($token !== null && $token !== '' && (! is_string($token) || self::decode($token) === null)) {
            $errors['cursor'] = 'Geçersiz imleç.';
        }
        if ($errors !== []) {
            throw ValidationException::fields($errors);
        }

        return self::fromRequest($request, $defaultLimit);
    }

    /** @param  list<scalar|null>  $values */
    public static function encode(array $values): string
    {
        return rtrim(strtr(base64_encode((string) json_encode(array_values($values), JSON_UNESCAPED_UNICODE)), '+/', '-_'), '=');
    }

    /** @return list<scalar|null>|null çözülemezse null */
    public static function decode(string $token): ?array
    {
        if (strlen($token) > 512 || preg_match('/^[A-Za-z0-9_-]+$/', $token) !== 1) {
            return null;
        }
        $json = base64_decode(strtr($token, '-_', '+/'), true);
        $values = is_string($json) ? json_decode($json, true) : null;
        if (! is_array($values) || $values === [] || count($values) > 5 || ! array_is_list($values)) {
            return null;
        }
        foreach ($values as $value) {
            if ($value !== null && ! is_scalar($value)) {
                return null;
            }
        }

        return $values;
    }
}
