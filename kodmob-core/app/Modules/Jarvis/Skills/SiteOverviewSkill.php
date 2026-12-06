<?php

namespace App\Modules\Jarvis\Skills;

use App\Core\Modules;
use App\Modules\Content\Http\AdminContentController;

/**
 * Site özeti: içerik sayıları, son değişenler ve açık modüllerin bölümleri (Module::aiOverview; ör. Talepler paketinin
 * yeni talep sayısı). Kişisel veri (ad, e-posta, telefon, mesaj) yapay zekâ sağlayıcısına gönderilmez: modülün
 * bölümü onu koymaz.
 */
final class SiteOverviewSkill implements Skill
{
    public function name(): string
    {
        return 'site_overview';
    }

    public function title(): string
    {
        return 'Site özeti';
    }

    public function description(): string
    {
        return (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'Sitenin').' sitesinin durumu: içerik türlerinin sayıları (yayında/taslak), '
            .'son değişen içerikler ve açık modüllerin özetleri (ör. yeni talep sayısı ve son taleplerin tarihi, hizmetleri, bütçesi). '
            .'Kişisel veri içermez; bir kaydın sahibinin kimliği sorulursa panelde ilgili ekrana yönlendir.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => ['include_recent' => ['type' => 'boolean', 'description' => 'Son değişen içerikleri de getir (varsayılan: evet).']],
            'additionalProperties' => false,
        ];
    }

    public function run(array $input): array
    {
        // Sohbetteki istek (kullanıcısıyla); zamanlanmış işte kullanıcı yok: yetki isteyen bölümler boş gelir.
        $overview = (new AdminContentController)->overview(request());
        $can = static fn (string $cap): bool => (bool) request()->user()?->can($cap);
        $modules = array_merge([], ...array_map(static fn ($module) => $module->aiOverview($can), Modules::instances()));

        return $modules + [
            'counts' => $overview['counts'],
            'recent_content' => ($input['include_recent'] ?? true) === false ? [] : array_map(static fn ($r) => array_intersect_key($r, array_flip(['type', 'title', 'status', 'modified'])), $overview['recent']),
        ];
    }
}
