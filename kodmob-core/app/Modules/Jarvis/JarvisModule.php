<?php

namespace App\Modules\Jarvis;

use App\Core\Hooks\Boots;
use App\Core\Hooks\ErasesPersonalData;
use App\Core\Hooks\ProvidesCapabilities;
use App\Core\Hooks\ProvidesEvents;
use App\Core\Hooks\ProvidesPersonalData;
use App\Core\Hooks\ProvidesSearch;
use App\Core\Hooks\ProvidesWidgets;
use App\Core\Module;
use App\Core\Security\Capability;
use App\Modules\Jarvis\Assistant\ConversationSearch;
use App\Modules\Jarvis\Skills\AiNativeTools;
use App\Modules\Jarvis\Skills\ContractTools;
use App\Modules\Jarvis\Skills\PeriodReportSkill;
use App\Modules\Jarvis\Skills\SiteOverviewSkill;
use App\Modules\Jarvis\Skills\SkillRegistry;
use Illuminate\Support\Facades\DB;

/**
 * Jarvis: yönetim panelinin yapay zekâ asistanı (etkin sağlayıcıyla: Core\Ai). İki katman:
 *
 * - Beceriler (Skills/): tek işi yapan, şemalı birimler. Panelden doğrudan ya da modelin aracı
 *   olarak çağrılır. Modüller kendi becerilerini yetkisi ve sohbet kurallarıyla kaydeder:
 *   `SkillRegistry::requires(Capability::…, new MySkill)`, `SkillRegistry::guide('modül', '…')`.
 * - Asistan (Assistant/): sohbet; açık modüllerin becerilerini araç olarak kullanır.
 *
 * Domain arama ayrı pakettir (Kodmob\Domains): açıksa araçlarını buraya ekler.
 */
final class JarvisModule extends Module implements Boots, ErasesPersonalData, ProvidesCapabilities, ProvidesEvents, ProvidesPersonalData, ProvidesSearch, ProvidesWidgets
{
    public function capabilities(): array
    {
        return [Capability::USE_JARVIS => ['label' => 'Jarvis asistanıyla sohbet', 'group' => 'Jarvis']];
    }

    public function search(): array
    {
        return [new ConversationSearch];
    }

    public function boot(): void
    {
        SkillRegistry::requires(Capability::VIEW_OVERVIEW, new SiteOverviewSkill, new PeriodReportSkill);
        // Sözleşmedeki panel uçlarından araçlar (okuma hemen, yazma onaylı: Operatör); ilk kullanımda üretilir.
        SkillRegistry::provide(static fn () => ContractTools::all());
        // 5 katmanlı AI-Native çekirdek yetenekleri ve nedensellik araçları (CapabilityRegistry; tüm açık modüller dahil).
        SkillRegistry::provide(static fn () => AiNativeTools::all());
        SkillRegistry::guide('ai_native', <<<'TXT'
            AI-Native çekirdek kuralları: `ai_cap_*` araçları 5 katmanlı güvenli yürütme motorundan (dry-run, politika,
            oracle, rollback, nedensellik günlüğü) geçer. Tier 2 ve Tier 3 işlemlerde önce `mode: "dry_run"` veya onay
            kartı üretip kullanıcıya etki özetini (diff) göster; onaylanmadan uygulanmaz. Bir işlemde sorun çıkarsa
            `ai_native_status` ile kök neden grafiğini inceleyip `ai_native_rollback` ile geri alabilirsin.
            TXT);
        SkillRegistry::guide('operator', <<<'TXT'
            Operatör kuralları: Yazma araçları (redirect_create, post_translate) hemen çalışmaz; çağırdığında kullanıcıya
            panelde onay kartı çıkar, onaylarsa uygulanır ve İşlem Geçmişi'ne onun adıyla yazılır. Bir turda en çok bir
            yazma aracı çağır; çağırmadan önce ne yapacağını ve nedenini bir cümleyle söyle. Okuma araçlarıyla (seo_not_found,
            seo_broken_links, content_list…) önce durumu gör, sonra öner. Kişisel veri (talepler, siparişler, aboneler)
            araçlarda yoktur; isteme.
            Rapor istenince (geçen ay, bu hafta…) period_report'u çağır; raporu başlıklarla yaz: özet (önceki dönemle farkı
            yüzdeyle), işlemler, içerik, en çok görüntülenenler, dikkat çeken noktalar. Veride olmayanı uydurma; scope
            "limited" ise raporun yalnızca kullanıcının görebildiği işlemleri kapsadığını belirt.
            TXT);
    }

    /** Genel bakış: Jarvis kartı (sohbete kısayol; panel/overview.js `jarvis` türü). */
    public function widgets(): array
    {
        return [
            ['key' => 'jarvis', 'label' => 'Jarvis', 'icon' => 'sparkles', 'type' => 'jarvis', 'size' => 'sm', 'order' => 90, 'can' => Capability::USE_JARVIS,
                'description' => 'İçerik üretimi, özetleme, rapor ve SEO önerileri için yapay zekâ asistanı.'],
        ];
    }

    /** @return array<string,array{0:string,1?:string,2?:callable}> */
    public function events(): array
    {
        return [
            'jarvis.action_approved' => ['Jarvis önerisi onaylandı', 'primary', static fn ($p) => (string) ($p['summary'] ?? '')],
            'jarvis.action_rejected' => ['Jarvis önerisi reddedildi', 'neutral', static fn ($p) => (string) ($p['summary'] ?? '')],
        ];
    }

    /** Kişinin Jarvis konuşmaları (başlık, tarih, mesaj sayısı; KVKK, K58). */
    public function personalData(int $userId): array
    {
        $rows = DB::table('jarvis_conversations')->where('user_id', $userId)->orderBy('id')->get(['id', 'title', 'created_at', 'updated_at']);

        return ['jarvis_conversations' => $rows->map(static fn ($row) => [
            'title' => (string) $row->title, 'created_at' => $row->created_at, 'updated_at' => $row->updated_at,
            'messages' => DB::table('jarvis_messages')->where('conversation_id', $row->id)->count(),
        ])->all()];
    }

    public function erasePersonalData(int $userId): void
    {
        $ids = DB::table('jarvis_conversations')->where('user_id', $userId)->pluck('id')->all();
        foreach (array_chunk($ids, 500) as $chunk) {
            DB::table('jarvis_messages')->whereIn('conversation_id', $chunk)->delete();
        }
        DB::table('jarvis_actions')->where('user_id', $userId)->delete();
        DB::table('jarvis_conversations')->where('user_id', $userId)->delete();
    }
}
