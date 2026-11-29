<?php

namespace Tests\Feature;

use App\Core\Settings\SettingsService;
use App\Modules\Site\SiteModule;
use Tests\TestCase;

/** Sitenin iletişim verisi (SiteModule::payload): hafta sonu çalışma saatleri ve Facebook. */
class SiteContactTest extends TestCase
{
    public function test_weekend_hours_and_facebook_reach_the_site(): void
    {
        $s = SettingsService::instance();
        $hours = SiteModule::payload()['hours'];
        $this->assertSame([1, 2, 3, 4, 5], $hours['days'], 'varsayılan: hafta sonu kapalı');

        $s->set(SiteModule::HOURS_SAT_START, 10);
        $s->set(SiteModule::HOURS_SAT_END, 16);
        $s->set(SiteModule::FACEBOOK, 'https://facebook.com/ornek');
        $payload = SiteModule::payload();
        $this->assertSame([1, 2, 3, 4, 5, 6], $payload['hours']['days']);
        $this->assertSame(['start' => 10, 'end' => 16], ((array) $payload['hours']['byDay'])['6']);
        $this->assertArrayNotHasKey('7', (array) $payload['hours']['byDay'], 'pazar kapalı');
        $this->assertSame('https://facebook.com/ornek', ((array) $payload['social'])['facebook']);
    }
}
