<?php

namespace App\Core\Extensions;

/**
 * Araç paketinin kurallara uyumu (`kodmob:tool check`; docs/arac-paketi.md): tanımın geçerliliğinin (ToolManifest)
 * ötesinde, bozmayan ama ileride sorun çıkaran şeyler. Uyarıdır; `--strict` hata sayar.
 *
 * - Tablo adı paketin anahtarıyla (tire → alt çizgi; tekili de olur: `licenses` → `license_…`) ya da tanımın
 *   `table_prefix`'iyle başlar: çatının ya da başka paketin tablosuyla çakışmasın (`products`, `reports`…).
 * - Tablo kuran paket `backup()` tanımlar: yoksa verisi Sistem Ayarları › Yedekleme'ye ve aktarıma girmez.
 * - 5.x'in `account` / `portal` bölümleri 6.0'dan beri okunmaz: sayfalar `app` listesine.
 */
final class ToolLint
{
    /** @return list<string> Türkçe uyarılar */
    public static function warnings(ToolManifest $tool): array
    {
        $warnings = [];
        $tables = self::tables($tool);
        $prefixes = self::prefixes($tool);
        $loose = array_values(array_filter($tables, static fn (string $t) => ! self::prefixed($t, $prefixes)));
        if ($loose !== []) {
            $warnings[] = 'Paketin önekiyle ('.implode(' | ', $prefixes).') başlamayan tablolar: "'.implode('", "', $loose).'". Başka bir tabloyla çakışabilir; yeniden adlandırın ya da kodmob-tool.json\'a "table_prefix" yazın.';
        }
        if ($old = self::retiredSections($tool)) {
            $warnings[] = 'Tanımın "'.implode('", "', $old).'" bölümü 6.0\'dan beri okunmuyor (Hesabım ve portal kalktı): kişinin sayfaları "app" listesine (docs/arac-paketi.md › App sayfaları).';
        }
        if ($tables !== [] && ! self::definesBackup($tool)) {
            $warnings[] = 'Paket tablo kuruyor ama modülü backup() tanımlamıyor: verisi yedeğe ve aktarıma girmez (Core\\Database\\BackupPart; kişisel veri personal: true).';
        }

        return $warnings;
    }

    /**
     * Tanımda kalan, 6.0'dan beri okunmayan bölümler (Core\Support\Deprecations da sayar).
     *
     * @return list<string>
     */
    public static function retiredSections(ToolManifest $tool): array
    {
        $raw = json_decode((string) @file_get_contents($tool->dir.'/'.ToolManifest::FILE), true);

        return array_values(array_intersect(['account', 'portal'], array_keys(is_array($raw) ? $raw : [])));
    }

    /**
     * Migration'lar sırayla çalışınca kalan tablolar: `up()`'taki `Schema::create`, `Schema::rename` (eski ad gider,
     * yenisi gelir) ve `Schema::drop`/`dropIfExists`; `down()` geri alır, sayılmaz. Ad düz metin olmalı (sabit ya
     * da değişkenle verilen ad görülmez).
     *
     * @return list<string>
     */
    public static function tables(ToolManifest $tool): array
    {
        $dir = $tool->migrations();
        if ($dir === null) {
            return [];
        }
        $files = glob($dir.'/*.php') ?: [];
        sort($files);
        $tables = [];
        foreach ($files as $file) {
            $up = preg_split('/function\s+down\s*\(/', (string) file_get_contents($file))[0] ?? '';
            preg_match_all('/Schema::(create|rename|dropIfExists|drop)\(\s*[\'"]([A-Za-z0-9_]+)[\'"](?:\s*,\s*[\'"]([A-Za-z0-9_]+)[\'"])?/', $up, $hits, PREG_SET_ORDER);
            foreach ($hits as $hit) {
                if ($hit[1] !== 'create') {
                    unset($tables[$hit[2]]);
                }
                if ($hit[1] === 'create' || ($hit[1] === 'rename' && ($hit[3] ?? '') !== '')) {
                    $tables[$hit[1] === 'create' ? $hit[2] : $hit[3]] = true;
                }
            }
        }

        return array_map('strval', array_keys($tables));
    }

    /** @return list<string> kabul edilen önekler: anahtar, tekili, tanımın table_prefix'i */
    public static function prefixes(ToolManifest $tool): array
    {
        $key = str_replace('-', '_', $tool->data['key']);
        $out = [$key];
        if (str_ends_with($key, 's') && strlen($key) > 3) {
            $out[] = substr($key, 0, -1);
        }
        if ($tool->data['table_prefix'] !== '') {
            $out[] = rtrim($tool->data['table_prefix'], '_');
        }

        return array_values(array_unique($out));
    }

    /** @param  list<string>  $prefixes */
    private static function prefixed(string $table, array $prefixes): bool
    {
        foreach ($prefixes as $prefix) {
            if ($table === $prefix || str_starts_with($table, $prefix.'_')) {
                return true;
            }
        }

        return false;
    }

    private static function definesBackup(ToolManifest $tool): bool
    {
        $file = $tool->dir.'/php/'.$tool->data['module'].'.php';

        return is_file($file) && preg_match('/function\s+backup\s*\(/', (string) file_get_contents($file)) === 1;
    }
}
