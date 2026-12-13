<?php

namespace App\Core\Extensions\Manifest;

/**
 * Paketin uyumlu çatı sürümü (`"kodmob": ">=1.0 <2"`): boşlukla ya da virgülle ayrılmış koşullar (>=, >, <=, <, =, ^).
 * `^2.5` → >=2.5.0 <3.0.0. Ön sürüm ve yapı eki (`-beta`, `+git`) karşılaştırmada atılır.
 */
final class VersionConstraint
{
    /** Sürüm koşulu sağlanıyor mu ("<sürüm>" koşulun bütün parçalarına uyar). */
    public static function satisfies(string $constraint, string $version): bool
    {
        $parts = self::parse($constraint);
        if ($parts === null) {
            return false;
        }
        $version = self::normalize(preg_replace('/[-+].*$/', '', $version) ?? $version);
        foreach ($parts as [$op, $target]) {
            if (! version_compare($version, $target, $op)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Koşulun parçaları: [[işleç, x.y.z], …]; geçersizse null.
     *
     * @return list<array{0:string,1:string}>|null
     */
    public static function parse(string $constraint): ?array
    {
        $tokens = preg_split('/[\s,]+/', trim($constraint), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (! $tokens) {
            return null;
        }
        $out = [];
        foreach ($tokens as $token) {
            if (! preg_match('/^(>=|<=|>|<|==|=|\^)?v?(\d+(?:\.\d+){0,2})$/', $token, $m)) {
                return null;
            }
            $version = self::normalize($m[2]);
            if ($m[1] === '^') {
                $out[] = ['>=', $version];
                $out[] = ['<', ((int) explode('.', $version)[0] + 1).'.0.0'];

                continue;
            }
            $out[] = [in_array($m[1], ['', '='], true) ? '==' : $m[1], $version];
        }

        return $out;
    }

    private static function normalize(string $version): string
    {
        return implode('.', array_slice([...explode('.', $version), '0', '0'], 0, 3));
    }
}
