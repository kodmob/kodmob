<?php

namespace Tests\Unit;

use App\Modules\Site\Legal\LegalParts;
use PHPUnit\Framework\TestCase;

/**
 * Yasal belgenin yerleri (Site\Legal\LegalParts): açık modüllerin parçaları sırayla, şablonun dilinden (yoksa
 * İngilizcesi), belgenin verisiyle; parçanın içindeki yer; döngü boş kalır.
 */
class LegalPartsTest extends TestCase
{
    private const SOURCES = [
        'stripe' => ['order' => 60, 'docs' => ['privacy' => ['payment' => ['tr' => ' Stripe.', 'en' => ' Stripe (en).'], 'recipients' => ['en' => '<li>Stripe</li>']]]],
        'commerce' => ['order' => 30, 'docs' => ['privacy' => ['sections' => ['tr' => '<h2>Alışveriş</h2><p>Kart{{{parts.payment}}}</p>'], 'recipients' => ['tr' => '<li>Kargo</li>']]]],
        'briefs' => ['order' => 10, 'docs' => ['privacy' => ['sections' => ['tr' => '<h2>Formlar</h2><p>{{retention.briefs}} ay.</p>']], 'kvkk' => ['scope' => ['tr' => ', formlarla yazan']]]],
        'loop' => ['order' => 90, 'docs' => ['privacy' => ['a' => ['tr' => 'A{{{parts.b}}}'], 'b' => ['tr' => 'B{{{parts.a}}}']]]],
    ];

    private function render(array $enabled, string $doc = 'privacy', string $lang = 'tr'): array
    {
        return LegalParts::render(self::SOURCES, $doc, $lang, ['retention' => ['briefs' => 12]], $enabled);
    }

    public function test_parts_join_in_order_with_the_documents_data(): void
    {
        $parts = $this->render(['commerce', 'briefs', 'stripe']);
        $this->assertSame('<h2>Formlar</h2><p>12 ay.</p><h2>Alışveriş</h2><p>Kart Stripe.</p>', $parts['sections']);
        // O dilde parçası olmayan modülün İngilizcesi.
        $this->assertSame('<li>Kargo</li><li>Stripe</li>', $parts['recipients']);
        $this->assertSame(['scope' => ', formlarla yazan'], $this->render(['briefs'], 'kvkk'));
    }

    public function test_closed_module_gives_nothing_even_inside_another_part(): void
    {
        $parts = $this->render(['commerce']);
        $this->assertSame('<h2>Alışveriş</h2><p>Kart</p>', $parts['sections']);
        $this->assertArrayNotHasKey('payment', $parts);
        // Mağaza kapalı: Stripe'ın ödeme cümlesi tek başına yer bulamaz (yeri Mağaza'nın parçasında).
        $this->assertArrayNotHasKey('sections', $this->render(['stripe']));
        $this->assertSame([], $this->render([]));
    }

    public function test_english_document_takes_english_parts_and_a_loop_stays_empty(): void
    {
        $this->assertSame(' Stripe (en).', $this->render(['stripe'], 'privacy', 'en')['payment']);
        $loop = $this->render(['loop']);
        $this->assertSame(['AB', 'B'], [$loop['a'], $loop['b']]);
    }
}
