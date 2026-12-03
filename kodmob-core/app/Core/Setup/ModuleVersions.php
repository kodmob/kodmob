<?php

namespace App\Core\Setup;

use Symfony\Component\Process\Process;

/**
 * Resmî modüllerin sürümü (kodmob-core/modules/<anahtar>/kodmob-tool.json `version`) değişiklikle artar: çatının
 * paketinden önce (`kodmob:pack`) son sürüm etiketinden (`v4.7.0`) bu yana dosyası değişip sürümü aynı kalan modül
 * bulunur. Araç Pazarı'nın "güncelle"si ve uyum aralıkları sürüme bakar; 4.7.1'e kadar hepsi 1.0.0'da kalmıştı.
 */
final class ModuleVersions
{
    /**
     * @return list<array{key:string,version:string,changed:int}> sürümü artmamış değişmiş modüller
     *
     * @throws \RuntimeException git yoksa ya da etiket bulunamazsa
     */
    public static function stale(string $root, ?string $since = null): array
    {
        $since ??= self::lastTag($root);
        $out = [];
        foreach (glob($root.'/kodmob-core/modules/*/kodmob-tool.json') ?: [] as $file) {
            $key = basename(dirname($file));
            $dir = "kodmob-core/modules/{$key}";
            $changed = array_filter(explode("\n", trim(self::git($root, ['diff', '--name-only', $since, '--', $dir]))));
            if ($changed === []) {
                continue;
            }
            $now = (string) (json_decode((string) file_get_contents($file), true)['version'] ?? '');
            $old = self::git($root, ['show', "{$since}:{$dir}/kodmob-tool.json"], false);
            $then = $old === '' ? null : (string) (json_decode($old, true)['version'] ?? '');
            // Etikette olmayan (yeni) modül kendi ilk sürümüyle gelir.
            if ($then !== null && $then === $now) {
                $out[] = ['key' => $key, 'version' => $now, 'changed' => count($changed)];
            }
        }

        return $out;
    }

    /** Son sürüm etiketi (v<x.y.z>). */
    public static function lastTag(string $root): string
    {
        $tag = trim(self::git($root, ['describe', '--tags', '--abbrev=0', '--match', 'v[0-9]*']));
        if ($tag === '') {
            throw new \RuntimeException('Sürüm etiketi yok (v<x.y.z>): modül sürümleri denetlenemedi.');
        }

        return $tag;
    }

    /** @param  list<string>  $args */
    private static function git(string $root, array $args, bool $strict = true): string
    {
        $process = new Process(['git', ...$args], $root);
        $process->run();
        if (! $process->isSuccessful()) {
            if ($strict) {
                throw new \RuntimeException('git '.implode(' ', $args).': '.trim($process->getErrorOutput()));
            }

            return '';
        }

        return $process->getOutput();
    }
}
