<?php

namespace Tests\Feature;

use App\Modules\Auth\Services\FormMemory;
use Tests\TestCase;

/**
 * Form belleği (Auth\Services\FormMemory, /me/form-memory/{form}): kişiye özel; varsayılan alanların son değeri,
 * alan başına öneri geçmişi (yeni değer başa, tekrar etmez, sınırlı); başka kişi görmez; unutulur.
 */
class FormMemoryTest extends TestCase
{
    public function test_remembers_defaults_and_history_per_person(): void
    {
        $ayse = $this->as('editor', 'ayse');
        $url = '/v1/me/form-memory/cad.bilgi';

        $this->getJson($url, $ayse)->assertOk()->assertExactJson(['values' => [], 'history' => []]);

        $this->putJson($url, ['values' => ['buro' => 'Örnek Harita', 'il' => 'Adana', 'ilce' => ''], 'defaults' => ['buro']], $ayse)->assertOk();
        $this->putJson($url, ['values' => ['buro' => 'Örnek Harita', 'il' => 'Mersin'], 'defaults' => ['buro']], $ayse)->assertOk();
        $this->putJson($url, ['values' => ['il' => 'Adana']], $ayse)->assertOk();

        $m = $this->getJson($url, $ayse)->assertOk()->json();
        // varsayılan yalnızca `defaults`'taki alan; geçmiş yeni başta, tekrarsız, boş değer girmez
        $this->assertSame(['buro' => 'Örnek Harita'], $m['values']);
        $this->assertSame(['Adana', 'Mersin'], $m['history']['il']);
        $this->assertSame(['Örnek Harita'], $m['history']['buro']);
        $this->assertArrayNotHasKey('ilce', $m['history']);

        // başka kişi görmez
        $this->getJson($url, $this->admin())->assertOk()->assertExactJson(['values' => [], 'history' => []]);

        // varsayılan boş gönderilirse silinir
        $this->putJson($url, ['values' => ['buro' => ''], 'defaults' => ['buro']], $ayse)->assertOk()->assertJsonPath('values', []);

        // unut
        $this->deleteJson($url, [], $ayse)->assertOk();
        $this->getJson($url, $ayse)->assertExactJson(['values' => [], 'history' => []]);
    }

    public function test_history_is_limited_and_input_validated(): void
    {
        $h = $this->admin();
        $url = '/v1/me/form-memory/denetim.form';
        for ($i = 1; $i <= FormMemory::HISTORY + 3; $i++) {
            $this->putJson($url, ['values' => ['mahalle' => "Mahalle {$i}"]], $h)->assertOk();
        }
        $gecmis = $this->getJson($url, $h)->json('history.mahalle');
        $this->assertCount(FormMemory::HISTORY, $gecmis);
        $this->assertSame('Mahalle '.(FormMemory::HISTORY + 3), $gecmis[0]);

        $this->putJson($url, ['values' => ['a b' => 'x']], $h)->assertStatus(422);
        $this->putJson($url, ['values' => ['alan' => ['dizi']]], $h)->assertStatus(422);
        $this->putJson($url, ['values' => ['alan' => 'x'], 'defaults' => 'alan'], $h)->assertStatus(422);
        $this->putJson('/v1/me/form-memory/Geçersiz', ['values' => []], $h)->assertNotFound();
        $this->getJson($url)->assertUnauthorized();
    }
}
