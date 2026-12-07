<?php

namespace App\Core;

use App\Core\Extensions\ToolManifest;

/**
 * Bir modülün kaydı (Core\Modules): çatının modülü de paket de aynı tanım dosyasından (`kodmob-tool.json`;
 * Extensions\ToolManifest okur ve denetler) kurulur. Aradaki fark yalnızca tanımın okunuşunda
 * (`ToolManifest::framework()`); kayıt ikisinde de aynıdır. Salt okunur.
 */
final class ModuleDescriptor
{
    /** Kaynak: çatıyla gelir (`app/Modules/<Klasör>/`). Paketinki ToolManifest::COMMUNITY. */
    public const FRAMEWORK = 'framework';

    /**
     * @param  class-string<Module>  $class
     * @param  list<string>  $requires  takıldığı modüller: onlar açık değilken bu da kapalı
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $description,
        public readonly ModuleKind $kind,
        public readonly string $class,
        public readonly array $requires = [],
        public readonly string $source = self::FRAMEWORK,
        public readonly string $version = '',
        public readonly string $author = '',
        public readonly string $license = '',
        public readonly string $homepage = '',
    ) {}

    /** Denetlenmiş tanımdan (çatının ya da paketin). Paketin türü yazılmamışsa araçtır. */
    public static function of(ToolManifest $manifest): self
    {
        /** @var class-string<Module> $class */
        $class = $manifest->moduleClass();

        return new self(
            key: $manifest->key(),
            label: $manifest->data['label'],
            description: $manifest->data['description'],
            kind: ModuleKind::tryFrom($manifest->data['kind']) ?? ModuleKind::Tool,
            class: $class,
            requires: $manifest->requires,
            source: $manifest->source,
            version: $manifest->data['version'],
            author: $manifest->data['author'],
            license: $manifest->data['license'],
            homepage: $manifest->data['homepage'],
        );
    }

    /** Çatıyla geliyor (paket değil): projeye Araç Pazarı'ndan eklenir, çıkarılır. */
    public function framework(): bool
    {
        return $this->source === self::FRAMEWORK;
    }
}
