<?php

namespace App\Core\Setup;

/**
 * Geliştiricinin kişisel yerel ayarı: her yeni projenin yerel kurulumunda (`kodmob:install`) aynı yönetici adı,
 * e-postası ve şifresi. Dosya hiçbir projenin içinde değil, kullanıcının ev klasöründe; depoya girmez.
 *
 *   %USERPROFILE%\.kodmob\yerel.json   (macOS / Linux: ~/.kodmob/yerel.json; başka yer: KODMOB_YEREL ortam değişkeni)
 *   { "admin": "ayse", "email": "ayse@ornek.com", "password": "en-az-10-karakter" }
 *
 * Komut satırındaki `--admin`, `--email`, `--password` bunun üstündedir. Dosya yoksa ya da bozuksa boş dizi.
 */
final class LocalDefaults
{
    public static function path(): ?string
    {
        $explicit = trim((string) getenv('KODMOB_YEREL'));
        if ($explicit !== '') {
            return $explicit;
        }
        $home = (string) (getenv('USERPROFILE') ?: getenv('HOME') ?: '');

        return $home === '' ? null : rtrim($home, '/\\').DIRECTORY_SEPARATOR.'.kodmob'.DIRECTORY_SEPARATOR.'yerel.json';
    }

    /** @return array{admin?:string,email?:string,password?:string} */
    public static function read(): array
    {
        $file = self::path();
        if ($file === null || ! is_file($file)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($file), true);
        if (! is_array($data)) {
            return [];
        }
        $out = [];
        foreach (['admin', 'email', 'password'] as $key) {
            if (isset($data[$key]) && is_string($data[$key]) && trim($data[$key]) !== '') {
                $out[$key] = trim($data[$key]);
            }
        }

        return $out;
    }
}
