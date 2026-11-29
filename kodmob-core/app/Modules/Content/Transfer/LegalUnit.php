<?php

namespace App\Modules\Content\Transfer;

use App\Core\Content\Locales;
use App\Core\Support\Clock;
use App\Core\Support\HtmlSanitizer;
use Illuminate\Support\Facades\DB;

/** Yasal belgelerin panelden özelleştirilmiş metinleri. Anahtar: `belge|dil`. */
final class LegalUnit extends Unit
{
    private const TABLE = 'legal_documents';

    public function key(): string
    {
        return 'legal';
    }

    public function label(): string
    {
        return 'Yasal belgeler';
    }

    public function rows(Context $ctx): array
    {
        $rows = [];
        foreach (DB::table(self::TABLE)->orderBy('name')->get() as $r) {
            $rows[$r->name.'|'.$r->locale] = ['body' => (string) $r->body, '_updated' => (string) $r->updated_at];
        }

        return $rows;
    }

    public function write(string $key, array $row, bool $exists, Context $ctx): void
    {
        [$name, $locale] = array_pad(explode('|', $key, 2), 2, '');
        if (! preg_match('/^[a-z][a-zA-Z0-9]{1,40}$/', $name) || ! Locales::valid($locale)) {
            return;
        }
        DB::table(self::TABLE)->updateOrInsert(['name' => $name, 'locale' => $locale], ['body' => HtmlSanitizer::clean((string) ($row['body'] ?? '')), 'updated_at' => Clock::now()]);
    }
}
