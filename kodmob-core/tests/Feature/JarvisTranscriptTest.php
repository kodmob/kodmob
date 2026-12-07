<?php

namespace Tests\Feature;

use App\Modules\Jarvis\Assistant\Transcript;
use App\Modules\Jarvis\Skills\PresentsResult;
use App\Modules\Jarvis\Skills\Skill;
use App\Modules\Jarvis\Skills\SkillRegistry;
use Tests\TestCase;

/**
 * Sohbetin araç kartı becerinin görünümünden (PresentsResult): simge, özet, kayıt ve satırlar sunucuda üretilir;
 * Jarvis'in ekranı beceri adı bilmez. Görünüm vermeyen ya da hata dönen araçta `view` boş.
 */
class JarvisTranscriptTest extends TestCase
{
    private function skill(string $name, ?array $view): Skill
    {
        return $view === null
            ? new class($name) implements Skill
            {
                public function __construct(private string $name) {}

                public function name(): string
                {
                    return $this->name;
                }

                public function title(): string
                {
                    return 'Düz araç';
                }

                public function description(): string
                {
                    return '';
                }

                public function inputSchema(): array
                {
                    return ['type' => 'object'];
                }

                public function run(array $input): array
                {
                    return [];
                }
            }
        : new class($name, $view) implements PresentsResult, Skill
        {
            public function __construct(private string $name, private array $view) {}

            public function name(): string
            {
                return $this->name;
            }

            public function title(): string
            {
                return 'Görünümlü araç';
            }

            public function description(): string
            {
                return '';
            }

            public function inputSchema(): array
            {
                return ['type' => 'object'];
            }

            public function run(array $input): array
            {
                return [];
            }

            public function icon(): string
            {
                return 'layers';
            }

            public function present(array $result): array
            {
                return $this->view + ['summary' => count($result['items'] ?? []).' kayıt'];
            }
        };
    }

    /** Asistanın araç çağrısı ve kullanıcının araç sonucu (API'nin blok biçimi). */
    private function turn(string $tool, string $id, mixed $result, bool $error = false): array
    {
        return [
            ['id' => 1, 'role' => 'user', 'content' => 'Dene', 'created_at' => '2026-12-07 10:00:00', 'meta' => []],
            ['id' => 2, 'role' => 'assistant', 'content' => [['type' => 'tool_use', 'id' => $id, 'name' => $tool, 'input' => []]], 'created_at' => '2026-12-07 10:00:01', 'meta' => []],
            ['id' => 3, 'role' => 'user', 'content' => [['type' => 'tool_result', 'tool_use_id' => $id, 'content' => is_string($result) ? $result : json_encode($result), 'is_error' => $error]], 'created_at' => '2026-12-07 10:00:02', 'meta' => []],
        ];
    }

    public function test_tool_card_comes_from_the_skills_view(): void
    {
        $rows = array_map(static fn ($i) => ['text' => "ad{$i}.si"], range(1, 120));
        SkillRegistry::register(
            $this->skill('deneme_gorunum', ['card' => ['title' => 'İş #3', 'badge' => ['label' => 'Bitti', 'tone' => 'success'], 'link' => ['route' => 'history', 'label' => 'Aç']], 'rows' => $rows]),
            $this->skill('deneme_duz', null),
        );

        $part = Transcript::build($this->turn('deneme_gorunum', 't1', ['items' => [1, 2]]))[1]['parts'][0];
        $this->assertSame(['layers', 'Görünümlü araç', '2 kayıt', 'İş #3'], [$part['icon'], $part['title'], $part['view']['summary'], $part['view']['card']['title']]);
        $this->assertCount(100, $part['view']['rows'], 'satırlar en çok 100');

        $plain = Transcript::build($this->turn('deneme_duz', 't2', ['x' => 1]))[1]['parts'][0];
        $this->assertSame([null, null, ['x' => 1]], [$plain['icon'], $plain['view'], $plain['result']]);

        // Hata dönen araç: görünüm yok, metin olduğu gibi.
        $failed = Transcript::build($this->turn('deneme_gorunum', 't3', 'Bağlantı kurulamadı.', true))[1]['parts'][0];
        $this->assertSame([true, null, 'Bağlantı kurulamadı.'], [$failed['is_error'], $failed['view'], $failed['result']]);
    }

    public function test_framework_tools_bring_their_icons(): void
    {
        $this->assertSame('bar-chart', SkillRegistry::get('site_overview')->icon());
        $this->assertSame('search', SkillRegistry::get('seo_overview')->icon());
        $summary = SkillRegistry::get('site_overview')->present(['counts' => ['posts' => ['published' => 3, 'draft' => 1], 'pages' => ['published' => 2, 'draft' => 0]]]);
        $this->assertSame('5 içerik yayında · 1 taslak', $summary['summary']);
    }
}
