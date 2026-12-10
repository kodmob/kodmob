<?php

namespace App\Modules\System;

use App\Core\Content\ContentType;
use App\Core\Content\Types;
use App\Core\Http\MessageCatalog;
use App\Core\Security\Capability;
use Illuminate\Support\Facades\DB;

/**
 * Çekirdeğin Genel bakış kartları (SystemModule::widgets): içerik durumu (yayında, taslak, incelemede, diğer; halka
 * grafik), hızlı taslak, proje modülleri. Tür başına sayılar (`counts`) İçerik kartının da (SiteModule `content`)
 * kaynağıdır. Kart türleri panel/overview.js'te: shortcuts, chart, draft, modules.
 * Sayılar tek sorguda (tür × durum); kayıtları belleğe almaz.
 */
final class DashboardWidgets
{
    /** @return array<string,array<string,int>> tür adı → durum → sayı (kişinin düzenleyebildiği türler) */
    public static function counts(callable $can): array
    {
        $byPostType = [];
        foreach (DB::table('contents')->whereNull('deleted_at')->groupBy('type', 'status')->selectRaw('type, status, count(*) as n')->get() as $r) {
            $byPostType[(string) $r->type][(string) $r->status] = (int) $r->n;
        }
        $out = [];
        foreach (Types::editable() as $name => $type) {
            if (! $can($type->capability())) {
                continue;
            }
            if ($type instanceof ContentType) {
                $out[$name] = $byPostType[$type->postType()] ?? [];
            } elseif ($name === 'posts') {
                $out[$name] = DB::table('posts')->whereNull('deleted_at')->groupBy('status')->selectRaw('status, count(*) as n')->pluck('n', 'status')
                    ->map(static fn ($n) => (int) $n)->all();
            }
        }

        return $out;
    }

    public static function widgets(): array
    {
        $can = static fn (array $ctx) => $ctx['can'];

        return [
            ['key' => 'content-status', 'surface' => 'app', 'label' => 'İçerik durumu', 'icon' => 'pie-chart', 'type' => 'chart', 'size' => 'sm', 'order' => 40,
                'description' => 'Bu projedeki içeriklerin yayın durumları.',
                'data' => static function (array $ctx) use ($can) {
                    $sum = ['publish' => 0, 'draft' => 0, 'pending' => 0, 'other' => 0];
                    foreach (self::counts($can($ctx)) as $statuses) {
                        foreach ($statuses as $status => $n) {
                            $sum[array_key_exists($status, $sum) ? $status : 'other'] += $n;
                        }
                    }
                    $total = array_sum($sum);

                    return ['chart' => [
                        'type' => 'donut', 'label' => MessageCatalog::text('İçerik durumu'), 'center' => ['value' => $total, 'label' => MessageCatalog::text('İçerik')],
                        'items' => [
                            ['label' => MessageCatalog::text('Yayında'), 'value' => $sum['publish'], 'tone' => 'success'],
                            ['label' => MessageCatalog::text('Taslak'), 'value' => $sum['draft'], 'tone' => 'primary'],
                            ['label' => MessageCatalog::text('İncelemede'), 'value' => $sum['pending'], 'tone' => 'warning'],
                            ['label' => MessageCatalog::text('Arşivde'), 'value' => $sum['other'], 'tone' => 'muted'],
                        ],
                    ], 'empty' => $total ? '' : MessageCatalog::text('Henüz içerik yok.')];
                }],
            ['key' => 'quick-draft', 'surface' => 'app', 'label' => 'Hızlı taslak', 'icon' => 'zap', 'type' => 'draft', 'size' => 'md', 'order' => 80,
                'description' => 'Başlığı yazın, türü seçin: düzenleyici taslak olarak açılır.',
                'data' => static fn (array $ctx) => ['types' => array_keys(self::counts($can($ctx)))]],
            ['key' => 'modules', 'label' => 'Proje modülleri', 'icon' => 'grid', 'type' => 'modules', 'size' => 'md', 'order' => 85, 'can' => Capability::ACCESS_PANEL,
                'description' => 'Bu projede açık içerik türleri ve araçlar; hızlı erişim.'],
        ];
    }
}
