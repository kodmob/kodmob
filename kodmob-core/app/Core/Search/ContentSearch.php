<?php

namespace App\Core\Search;

use App\Core\Content\ContentScope;
use App\Core\Content\EditableContent;
use App\Core\Http\MessageCatalog;
use App\Core\Support\PanelUrl;
use Illuminate\Support\Facades\Auth;

/** Bir içerik türünün kayıtları (Types::editable()); sonuç düzenleyiciyi açar. */
final class ContentSearch implements SearchProvider
{
    public function __construct(private readonly EditableContent&Searchable $type, private readonly string $icon) {}

    public function key(): string
    {
        return $this->type->name();
    }

    public function label(): string
    {
        return MessageCatalog::text($this->type->labels()[0]);
    }

    public function icon(): string
    {
        return $this->icon;
    }

    public function capability(): string
    {
        return $this->type->capability();
    }

    /** Sonuçlar kişinin kapsamında (ContentScope): kendi kayıtları ya da hepsi. */
    public function search(string $term, int $limit): array
    {
        $user = Auth::user();
        $rows = array_filter($this->type->searchRecords($term, $limit), fn (array $r) => ContentScope::allows($user, $this->type, (int) $r['id']));

        return array_values(array_map(fn (array $r) => new SearchHit(
            $r['id'], $r['title'], $r['subtitle'], PanelUrl::to('editor', ['type' => $this->type->name(), 'id' => $r['id']]), $r['badge'],
        ), $rows));
    }
}
