<?php

namespace App\Modules\Jarvis\Assistant;

use App\Core\Support\Text;
use App\Modules\Jarvis\Skills\PresentsResult;
use App\Modules\Jarvis\Skills\SkillRegistry;

/**
 * Saklanan API mesajlarını panelin çizdiği konuşmaya çevirir:
 *
 *     [{ role: 'user', text }, { role: 'assistant', parts: [
 *         { type: 'text', text },
 *         { type: 'tool', id, name, title, input, result, is_error },
 *         { type: 'search', query, results: [{ title, url }] },
 *         { type: 'notice', tone, text },
 *     ] }]
 *
 * Art arda gelen asistan turları (araç → yanıt) tek balonda birleşir; araç
 * sonuçları (kullanıcı rolündeki tool_result) ilgili araç parçasına bağlanır.
 * Düşünme blokları gösterilmez.
 */
final class Transcript
{
    public static function build(array $messages): array
    {
        $items = [];
        $tools = []; // tool_use_id → [item index, part index]
        $searches = [];
        foreach ($messages as $message) {
            if ($message['role'] === 'user') {
                self::userTurn($message, $items, $tools);
            } else {
                self::assistantTurn($message, $items, $tools, $searches);
            }
        }

        return $items;
    }

    /**
     * Kullanıcı turu: metin yeni balon olur; araç sonuçları (tool_result) ilgili araç parçasına bağlanır.
     *
     * @param  array<string,array{0:int,1:int}>  $tools
     */
    private static function userTurn(array $message, array &$items, array $tools): void
    {
        $content = $message['content'];
        if (is_string($content)) {
            $items[] = ['id' => $message['id'], 'role' => 'user', 'text' => $content, 'at' => $message['created_at']];

            return;
        }
        $texts = [];
        foreach ((array) $content as $block) {
            if (($block['type'] ?? '') === 'tool_result' && isset($tools[$block['tool_use_id'] ?? ''])) {
                [$i, $p] = $tools[$block['tool_use_id']];
                $raw = is_string($block['content'] ?? null) ? $block['content'] : Text::json($block['content'] ?? '');
                $decoded = json_decode((string) $raw, true);
                $items[$i]['parts'][$p]['result'] = $decoded ?? $raw;
                $items[$i]['parts'][$p]['is_error'] = ! empty($block['is_error']);
                $items[$i]['parts'][$p]['view'] = empty($block['is_error']) && is_array($decoded) ? self::view($items[$i]['parts'][$p]['name'], $decoded) : null;
            } elseif (($block['type'] ?? '') === 'text') {
                $texts[] = (string) $block['text'];
            }
        }
        if ($texts) {
            $items[] = ['id' => $message['id'], 'role' => 'user', 'text' => implode("\n\n", $texts), 'at' => $message['created_at']];
        }
    }

    /**
     * Asistan turu: bir önceki öğe de asistansa aynı balona eklenir. Metin, araç çağrısı, web araması ve sonuçları
     * parça olur; ret ya da uzunluk sınırı uyarıyla biter.
     *
     * @param  array<string,array{0:int,1:int}>  $tools
     * @param  array<string,array{0:int,1:int}>  $searches
     */
    private static function assistantTurn(array $message, array &$items, array &$tools, array &$searches): void
    {
        $last = count($items) - 1;
        if ($last < 0 || $items[$last]['role'] !== 'assistant') {
            $items[] = ['id' => $message['id'], 'role' => 'assistant', 'parts' => [], 'at' => $message['created_at'], 'model' => $message['meta']['model'] ?? null];
            $last = count($items) - 1;
        }
        foreach ((array) $message['content'] as $block) {
            $type = $block['type'] ?? '';
            if ($type === 'text' && trim((string) $block['text']) !== '') {
                $items[$last]['parts'][] = ['type' => 'text', 'text' => (string) $block['text']];
            } elseif ($type === 'tool_use') {
                $name = (string) $block['name'];
                $skill = SkillRegistry::has($name) ? SkillRegistry::get($name) : null;
                $items[$last]['parts'][] = [
                    'type' => 'tool',
                    'id' => (string) $block['id'],
                    'name' => $name,
                    'title' => $skill?->title() ?? $name,
                    'icon' => $skill instanceof PresentsResult ? $skill->icon() : null,
                    'input' => $block['input'] ?? new \stdClass,
                    'result' => null,
                    'is_error' => false,
                    'view' => null,
                ];
                $tools[(string) $block['id']] = [$last, count($items[$last]['parts']) - 1];
            } elseif ($type === 'server_tool_use' && ($block['name'] ?? '') === 'web_search') {
                $items[$last]['parts'][] = ['type' => 'search', 'query' => (string) ($block['input']['query'] ?? ''), 'results' => []];
                $searches[(string) $block['id']] = [$last, count($items[$last]['parts']) - 1];
            } elseif ($type === 'web_search_tool_result' && isset($searches[$block['tool_use_id'] ?? ''])) {
                [$i, $p] = $searches[$block['tool_use_id']];
                $results = [];
                // Başarıda liste, hatada tek nesne döner.
                foreach (is_array($block['content'] ?? null) && array_is_list($block['content']) ? $block['content'] : [] as $hit) {
                    if (($hit['type'] ?? '') === 'web_search_result') {
                        $results[] = ['title' => (string) ($hit['title'] ?? ''), 'url' => (string) ($hit['url'] ?? '')];
                    }
                }
                $items[$i]['parts'][$p]['results'] = array_slice($results, 0, 8);
            }
        }
        $stop = $message['meta']['stop_reason'] ?? null;
        if ($stop === 'refusal') {
            $items[$last]['parts'][] = ['type' => 'notice', 'tone' => 'warning', 'text' => 'Jarvis bu isteği güvenlik kuralları nedeniyle yanıtlayamadı. İsteği farklı ifade edin.'];
        } elseif ($stop === 'max_tokens') {
            $items[$last]['parts'][] = ['type' => 'notice', 'tone' => 'warning', 'text' => 'Yanıt uzunluk sınırında kesildi. "Devam et" yazarak sürdürebilirsiniz.'];
        }
    }

    /** Becerinin sonucunun görünümü (PresentsResult); beceri yoksa ya da görünüm vermiyorsa null. Satırlar en çok 100. */
    private static function view(string $name, array $result): ?array
    {
        $skill = SkillRegistry::has($name) ? SkillRegistry::get($name) : null;
        if (! $skill instanceof PresentsResult) {
            return null;
        }
        $view = $skill->present($result);
        if (isset($view['rows'])) {
            $view['rows'] = array_slice($view['rows'], 0, 100);
        }

        return $view ?: null;
    }
}
