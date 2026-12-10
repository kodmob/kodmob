<?php

namespace App\Modules\History;

use App\Core\Content\Types;
use App\Core\Extensions\Extensions;
use App\Core\Http\MessageCatalog;
use App\Core\Modules;
use App\Core\Records\RecordKinds;
use App\Core\Support\PanelUrl;

/**
 * Olay kaydının türü → okunur adı ve paneldeki adresi (İşlem Geçmişi'nde
 * "Kayıt" sütunu ve detaydaki bağlantı). Adresler panel rota tablosundan gelir
 * (PanelUrl); `id: true` olan rotaya kaydın kimliği eklenir.
 */
final class SubjectLinks
{
    private const TYPES = [
        'redirect' => ['label' => 'Yönlendirme', 'route' => ['seo', ['tab' => 'redirects']]],
        'seo_page' => ['label' => 'Sayfa SEO\'su', 'route' => ['seo', ['tab' => 'pages']]],
        'seo' => ['label' => 'SEO', 'route' => ['seo', []]],
        'user' => ['label' => 'Kullanıcı', 'route' => ['users', []], 'id' => 'id'],
        'role' => ['label' => 'Rol', 'route' => ['roles', []]],
        'announcement' => ['label' => 'Duyuru', 'route' => ['announcements', []]],
        'conversation' => ['label' => 'Sohbet', 'route' => ['jarvis', []], 'id' => 'id'],
        'media' => ['label' => 'Görsel', 'route' => null],
        'settings' => ['label' => 'Ayarlar', 'route' => ['projectSettings', []]],
        // Sayfa metinleri (eski kayıtlar): 6.0'dan beri metinler Sayfa düzenleyicide.
        'texts' => ['label' => 'Sayfa metinleri', 'route' => ['builder', []]],
        'language' => ['label' => 'Dil', 'route' => ['languages', ['tab' => 'list']]],
        'tool' => ['label' => 'Araç', 'route' => ['tools', []]],
        'backup' => ['label' => 'Yedek', 'route' => ['settings', ['tab' => 'backup']]],
        'session' => ['label' => 'Oturum', 'route' => ['security', ['tab' => 'sessions']]],
        'ip_block' => ['label' => 'IP engeli', 'route' => ['security', ['tab' => 'blocks']]],
        'security' => ['label' => 'Güvenlik', 'route' => ['security', []]],
        'profile' => ['label' => 'Profil', 'route' => ['profile', []]],
    ];

    /**
     * İçerik türü (kayıttan, Types) düzenleyiciye; modülün kayıt türü (RecordKinds) kendi sayfasına bağlanır. Kaydı
     * olmayan tek sayfalık iş (ör. `estimate.updated`): açık paketin aynı anahtarlı panel sayfası.
     */
    private static function content(string $kind): ?array
    {
        $content = Types::byKind($kind);
        if ($content !== null) {
            return ['label' => $content->labels()[1], 'route' => ['editor', ['type' => $content->name()]], 'id' => 'id'];
        }
        $record = RecordKinds::get($kind);
        if ($record) {
            return ['label' => $record['label'], 'route' => $record['route'] !== null ? [$record['route'], []] : null, 'id' => $record['id']];
        }
        foreach (Extensions::loaded() as $key => $tool) {
            foreach (Modules::enabled($key) ? $tool->panelPages : [] as $page) {
                if (($page['key'] ?? null) === $kind) {
                    return ['label' => (string) $page['label'], 'route' => [$kind, []]];
                }
            }
        }

        return null;
    }

    /** @return array{type:string,id:int,label:string,type_label:string,url:?string} */
    public static function of(string $type, int $id, string $label): array
    {
        $def = self::TYPES[$type] ?? self::content($type);
        $url = null;
        if (! empty($def['route'])) {
            [$name, $params] = $def['route'];
            // Kayda bağlı adres kimliksiz üretilmez (silinmiş ya da genel kayıt).
            if (! isset($def['id']) || $id > 0) {
                $url = PanelUrl::to($name, isset($def['id']) ? $params + [$def['id'] => $id] : $params);
            }
        }

        return [
            'type' => $type,
            'id' => $id,
            'label' => $label !== '' ? $label : ($id > 0 ? '#'.$id : ''),
            'type_label' => MessageCatalog::text($def['label'] ?? $type),
            'url' => $url,
        ];
    }
}
