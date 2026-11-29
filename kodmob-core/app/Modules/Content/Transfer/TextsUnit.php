<?php

namespace App\Modules\Content\Transfer;

use App\Modules\Content\PageTexts;

/** Sayfa metinleri (panelden değiştirilen sözlük metinleri). Anahtar: `dil|metin anahtarı`. */
final class TextsUnit extends Unit
{
    public function key(): string
    {
        return 'texts';
    }

    public function label(): string
    {
        return 'Sayfa metinleri';
    }

    public function rows(Context $ctx): array
    {
        $rows = [];
        foreach (PageTexts::overrides() as $locale => $texts) {
            foreach ((array) $texts as $key => $text) {
                $rows[$locale.'|'.$key] = ['text' => (string) $text];
            }
        }

        return $rows;
    }

    public function write(string $key, array $row, bool $exists, Context $ctx): void
    {
        [$locale, $textKey] = array_pad(explode('|', $key, 2), 2, '');
        $all = PageTexts::overrides();
        $all[$locale][$textKey] = (string) ($row['text'] ?? '');
        PageTexts::replace($all);
    }
}
