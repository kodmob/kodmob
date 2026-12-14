<?php

namespace App\Core\Planning;

use App\Core\Http\MessageCatalog;

/**
 * Planlanabilir iş (1.1; Core\Hooks\ProvidesPlannedActions). Planlayıcı (ör. Görevler paketi) işi ayarlarıyla saklar, vakti
 * gelince PlannedActions::run() ile çalıştırır.
 *
 *   key          tek anahtar, modülün önekiyle: `sosyal-studyo.share`
 *   label        planlayıcının seçicisindeki adı (Türkçe; isteğin dilinde döner)
 *   run          fn (array $params, array $state): PlannedResult. Uzun iş `running` döner ve durumunu (`state`) verir;
 *                planlayıcı sonraki turda (dakikada bir) aynı durumla yeniden çağırır, `done` ya da `failed` gelene dek
 *   description  kısa açıklama
 *   can          işi planlamak için gereken yetki ('': panel erişimi yeter)
 *   fields       planlayıcının formundaki ayarlar: [{key, label, type: text|textarea|number|select|checkbox|date,
 *                options?: [{value, label}], required?: bool, help?: string}]
 *   local        yalnızca bu bilgisayarda çalışan kurulumda (masaüstü uygulaması ya da localhost); webde çalışmaz
 *   icon         simge adı
 */
final readonly class PlannedAction
{
    public const FIELD_TYPES = ['text', 'textarea', 'number', 'select', 'checkbox', 'date'];

    /** @param  list<array<string, mixed>>  $fields */
    public function __construct(
        public string $key,
        public string $label,
        public \Closure $run,
        public string $description = '',
        public string $can = '',
        public array $fields = [],
        public bool $local = false,
        public string $icon = 'clock',
    ) {
        if (! preg_match('/^[a-z0-9][a-z0-9-]*\.[a-z0-9][a-z0-9.-]*$/', $key)) {
            throw new \InvalidArgumentException('İşin anahtarı modülün önekiyle yazılır, ör. "sosyal-studyo.share": '.$key);
        }
        foreach ($fields as $field) {
            if (! is_string($field['key'] ?? null) || ! in_array($field['type'] ?? 'text', self::FIELD_TYPES, true)) {
                throw new \InvalidArgumentException('İşin ayar alanı {key, label, type} olmalı: '.$key);
            }
        }
    }

    /** @return array<string, mixed> planlayıcının paneline */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => MessageCatalog::text($this->label),
            'description' => $this->description !== '' ? MessageCatalog::text($this->description) : '',
            'icon' => $this->icon,
            'local' => $this->local,
            'fields' => array_map(static fn (array $f) => array_merge(['type' => 'text', 'required' => false], $f,
                ['label' => MessageCatalog::text((string) ($f['label'] ?? $f['key']))]), $this->fields),
        ];
    }
}
