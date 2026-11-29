<?php

namespace Tests\Feature;

use App\Core\Content\ContentRepository;
use App\Core\Content\Types;
use App\Modules\Content\Backup;
use Illuminate\Support\Facades\DB;
use Tests\Support\Portfolio\ProjectType;
use Tests\Support\Portfolio\ReferenceType;
use Tests\Support\Portfolio\ServiceType;
use Tests\Support\Taxonomy\NoteType;
use Tests\Support\Taxonomy\TagType;
use Tests\Support\Taxonomy\TopicType;
use Tests\TestCase;

/**
 * Kategori (taksonomi): kategori bir içerik türüdür, başka tür onu `terms` alanıyla bağlar. Bağlar `content_terms`'e
 * türetilir; liste kategoriye göre (alt kategorileriyle) süzülür, kategori başına kayıt sayılır.
 */
class TaxonomyTest extends TestCase
{
    // Kategoriler bağlanan türden önce: yedekten geri yüklemede kimlik eşlemesi bu sırayla.
    protected const CONTENT_TYPES = [ProjectType::class, ServiceType::class, ReferenceType::class, TopicType::class, TagType::class, NoteType::class];

    public function test_terms_field_links_filters_and_counts(): void
    {
        $h = $this->admin();
        $meyve = $this->topic('Meyve');
        $elma = $this->topic('Elma', $meyve);
        $sebze = $this->topic('Sebze');
        [$a, $b, $c] = [$this->tag('Organik'), $this->tag('Yerli'), $this->tag('Taze')];

        // Var olmayan kategori atılır; `max` (2) aşılmaz.
        $note = $this->postJson('/v1/admin/content/notes', ['status' => 'publish', 'topics' => [$elma, 999999], 'tags' => [$a, $b, $c], 'i18n' => ['tr' => ['title' => 'Elma notu']]], $h)
            ->assertCreated()->assertJsonPath('topics', [$elma])->assertJsonPath('tags', [$a, $b])->json('id');
        $this->postJson('/v1/admin/content/notes', ['status' => 'publish', 'topics' => [$sebze], 'tags' => [$a], 'i18n' => ['tr' => ['title' => 'Sebze notu']]], $h)->assertCreated();
        $this->assertSame(3, DB::table('content_terms')->where('content_id', $note)->count());

        $notes = Types::get('notes');
        $titles = fn (array $terms) => array_column($notes->publicList('tr', null, 0, $terms), 'title');
        // Üst kategori alt kategorilerinin kayıtlarını da kapsar.
        $this->assertSame(['Elma notu'], $titles(['topics' => [$meyve]]));
        $this->assertSame(['Sebze notu'], $titles(['topics' => [$sebze]]));
        // Alan içinde biri, alanlar arasında hepsi; türde olmayan alan yok sayılır.
        $this->assertEqualsCanonicalizing(['Elma notu', 'Sebze notu'], $titles(['topics' => [$meyve, $sebze], 'yok' => [1]]));
        $this->assertSame([], $titles(['topics' => [$sebze], 'tags' => [$b]]));
        $this->assertSame(1, $notes->publicCount('tr', ['tags' => [$b]]));

        // Sayım: üst kategori alt kategorinin kaydını sayar; öteki alanın seçimine göre.
        $this->assertSame($this->sorted([$elma => 1, $meyve => 1, $sebze => 1]), $this->sorted($notes->termCounts('tr', 'topics')));
        $this->assertSame($this->sorted([$elma => 1, $meyve => 1]), $this->sorted($notes->termCounts('tr', 'topics', ['tags' => [$b]])));
        $this->assertSame($this->sorted([$a => 2, $b => 1]), $this->sorted($notes->termCounts('tr', 'tags')));

        // Ziyaretçi çıktısı: kategorinin bu dildeki adı ve adresi.
        $entry = $this->getJson('/v1/page-data?route=home&locale=tr&needs=notes')->json('notes.0');
        $this->assertSame([['id' => $elma, 'slug' => 'elma', 'title' => 'Elma']], $entry['topics']);

        // Çöp: bağlar gider, sayım düşer; geri alınca döner.
        $notes->delete($note);
        $this->assertSame(0, DB::table('content_terms')->where('content_id', $note)->count());
        $this->assertSame([$sebze => 1], $notes->termCounts('tr', 'topics'));
        $notes->untrash($note);
        $this->assertSame(3, DB::table('content_terms')->where('content_id', $note)->count());
    }

    /** Filtre indeksi (`filter: true` → content_values): aralık, eşitlik, çoklu seçim, sıra, sayımlar. */
    public function test_filter_fields_narrow_sort_and_count(): void
    {
        $notes = Types::get('notes');
        $save = fn (string $title, int $price, string $city, array $features) => $notes->save(null, ['status' => 'publish', 'price' => $price, 'city' => $city, 'features' => $features, 'i18n' => ['tr' => ['title' => $title]]]);
        $save('Ucuz', 100000, 'konya', ['organik']);
        $save('Pahalı', 500000, 'izmir', ['organik', 'yerli']);
        $save('Orta', 250000, 'konya', ['yerli']);
        $titles = fn (array $filter, ?string $sort = null) => array_column($notes->publicList('tr', null, 0, $filter, $sort), 'title');

        // Aralık (para kuruş), eşitlik, çoklu seçimde biri; alanlar arasında hepsi.
        $this->assertEqualsCanonicalizing(['Pahalı', 'Orta'], $titles(['price' => ['min' => 200000]]));
        $this->assertSame(['Orta'], $titles(['price' => ['min' => 200000, 'max' => 300000]]));
        $this->assertEqualsCanonicalizing(['Ucuz', 'Orta'], $titles(['city' => 'konya']));
        $this->assertEqualsCanonicalizing(['Ucuz', 'Pahalı', 'Orta'], $titles(['city' => ['konya', 'izmir']]));
        $this->assertSame(['Orta'], $titles(['city' => 'konya', 'features' => 'yerli']));
        // Boş seçim süzmez; filtre olmayan alan ve bilinmeyen alan yok sayılır.
        $this->assertCount(3, $titles(['city' => '', 'features' => [], 'note' => 'x', 'yok' => 1]));
        $this->assertSame(2, $notes->publicCount('tr', ['features' => 'yerli']));

        // Sıra: filtre alanına göre artan / azalan; çoklu seçime ve bilinmeyen alana göre sıralanmaz (sitedeki sıra).
        $this->assertSame(['Ucuz', 'Orta', 'Pahalı'], $titles([], 'price'));
        $this->assertSame(['Pahalı', 'Orta', 'Ucuz'], $titles([], '-price'));
        $this->assertSame(['Ucuz', 'Pahalı', 'Orta'], $titles([], 'features'), 'sitedeki sıra (panelin sırası)');
        $this->assertSame(['Orta', 'Ucuz'], $titles(['city' => 'konya'], '-price'));

        // Sayımlar: değer → kayıt, sayıda en küçük / en büyük; öteki alanların seçimi geçerli.
        $this->assertSame(['izmir' => 1, 'konya' => 2], $notes->valueStats('tr', 'city')['values']);
        $this->assertSame(['izmir' => 1, 'konya' => 1], $notes->valueStats('tr', 'city', ['features' => 'yerli'])['values']);
        $this->assertSame(['values' => [], 'min' => 100000, 'max' => 500000], $notes->valueStats('tr', 'price'));
        $this->assertSame(['organik' => 2, 'yerli' => 2], $notes->valueStats('tr', 'features')['values']);

        // Yeniden kurma aynı satırları üretir (filtre sonradan eklenen alanda: kodmob:reindex).
        $before = DB::table('content_values')->orderBy('content_id')->orderBy('field')->orderBy('str')->get(['content_id', 'field', 'num', 'str'])->map(fn ($r) => (array) $r)->all();
        $this->artisan('kodmob:reindex')->assertSuccessful();
        $after = DB::table('content_values')->orderBy('content_id')->orderBy('field')->orderBy('str')->get(['content_id', 'field', 'num', 'str'])->map(fn ($r) => (array) $r)->all();
        $this->assertSame($before, $after);
        $this->assertCount(3 * 2 + 4, $after, 'fiyat ve il kayıt başına bir, özellikler değer başına');
    }

    public function test_backup_maps_terms_and_parents_to_new_ids(): void
    {
        $meyve = $this->topic('Meyve');
        $elma = $this->topic('Elma', $meyve);
        // Üst kategori yedekte alt kategoriden sonra gelsin (sıra): ikinci geçiş eşler.
        Types::get('topics')->reorder([$elma, $meyve]);
        Types::get('notes')->save(null, ['status' => 'publish', 'topics' => [$elma], 'i18n' => ['tr' => ['title' => 'Not']]]);

        (new Backup)->import((new Backup)->export());
        ContentRepository::forget();

        $topics = Types::get('topics')->records(false);
        $byTitle = array_column(array_map(fn ($r) => ['t' => $r->data['i18n']['tr']['title'], 'id' => $r->id, 'parent' => $r->data['parent']], $topics), null, 't');
        $this->assertNotSame($meyve, $byTitle['Meyve']['id'], 'yeni kimlik');
        $this->assertSame($byTitle['Meyve']['id'], $byTitle['Elma']['parent']);
        $note = Types::get('notes')->records(false)[0];
        $this->assertSame([$byTitle['Elma']['id']], $note->data['topics']);
        $this->assertSame(['Not'], array_column(Types::get('notes')->publicList('tr', null, 0, ['topics' => [$byTitle['Meyve']['id']]]), 'title'));
    }

    private function topic(string $title, int $parent = 0): int
    {
        return Types::get('topics')->save(null, ['status' => 'publish', 'parent' => $parent, 'i18n' => ['tr' => ['title' => $title]]]);
    }

    private function tag(string $title): int
    {
        return Types::get('tags')->save(null, ['status' => 'publish', 'i18n' => ['tr' => ['title' => $title]]]);
    }

    /** @param array<int,int> $counts @return array<int,int> */
    private function sorted(array $counts): array
    {
        ksort($counts);

        return $counts;
    }
}
