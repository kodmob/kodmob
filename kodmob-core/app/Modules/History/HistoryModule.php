<?php

namespace App\Modules\History;

use App\Core\Hooks\ProvidesWidgets;
use App\Core\Http\MessageCatalog;
use App\Core\Module;
use Illuminate\Support\Facades\DB;

/**
 * İşlem geçmişi (çekirdek): kim neyi ne zaman değiştirdi (`events` tablosu; okunur adlar Core\Activity\ActivityCatalog
 * ve modüllerin `events()`'i). Herkes yetkisinin elverdiği kadarını görür (HistoryScope); kaydın panel bağlantısı
 * SubjectLinks'te. Genel bakışta kişinin son işlemleri.
 */
final class HistoryModule extends Module implements ProvidesWidgets
{
    public function widgets(): array
    {
        return [
            ['key' => 'activity', 'surface' => 'both', 'label' => 'Son işlemlerim', 'icon' => 'history', 'type' => 'list', 'size' => 'md', 'order' => 70,
                'link' => ['route' => 'history', 'label' => 'Tümü'],
                'data' => static function (array $ctx) {
                    // Kartın yüzeyinde yapılanlar (İşlemlerim gibi; K89).
                    $query = HistoryScope::onSurface(DB::table('events')->where('user_id', $ctx['user']), $ctx['surface'] ?? null);
                    $rows = $query->orderByDesc('id')->limit(6)->get()->map(static fn ($r) => (array) $r)->all();

                    return ['empty' => MessageCatalog::text('Henüz işleminiz yok.'), 'items' => array_map(static fn ($e) => [
                        'title' => (string) $e['title'], 'meta' => (string) ($e['subject']['label'] ?? ''), 'time' => $e['at'], 'url' => $e['subject']['url'] ?? null,
                    ], HistoryRepository::present($rows))];
                }],
        ];
    }
}
