<?php

namespace Tests\Feature;

use App\Core\Exceptions\DomainException;
use App\Core\Mail\SiteMail;
use App\Core\Sms\HttpsmsGateway;
use App\Core\Sms\LogGateway;
use App\Core\Sms\NetgsmGateway;
use App\Core\Sms\Sms;
use App\Core\Sms\SmsGateway;
use App\Core\Sms\SmsProvider;
use App\Core\Sms\SmsProviders;
use App\Core\Sms\SmsText;
use App\Core\Support\Options;
use App\Core\Support\Secret;
use App\Modules\Auth\Models\User;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** SMS (sağlayıcı kaydı, NetGSM) ve kullanıcılara SMS / e-posta. */
class SmsTest extends TestCase
{
    public function test_text_and_number_rules_match_the_shared_vectors(): void
    {
        $vectors = json_decode((string) file_get_contents(base_path('tests/fixtures/sms.json')), true);
        foreach ($vectors['texts'] as $v) {
            $text = isset($v['repeat']) ? str_repeat($v['repeat'], $v['count']) : $v['text'];
            $info = SmsText::analyze($text);
            $label = mb_substr($text, 0, 20);
            if (isset($v['clean'])) {
                $this->assertSame($v['clean'], $info['text'], "clean: $label");
                $this->assertSame($v['unsupported'], $info['unsupported'], "unsupported: $label");
            }
            $this->assertSame([$v['encoding'], $v['length'], $v['parts']], [$info['encoding'], $info['length'], $info['parts']], $label);
        }
        foreach ($vectors['numbers'] as [$raw, $expected]) {
            $this->assertSame($expected, SmsText::number($raw), "numara: $raw");
        }
        foreach ($vectors['masks'] as [$number, $expected]) {
            $this->assertSame($expected, SmsText::mask($number));
        }
    }

    public function test_settings_keep_the_password_secret(): void
    {
        $h = $this->admin();
        $view = $this->getJson('/v1/system/sms', $h)->assertOk()->assertJsonPath('provider', 'off')->assertJsonPath('fallback', 'off')->assertJsonPath('enabled', false)->json();
        $this->assertSame(['netgsm', 'httpsms', 'log'], array_column($view['providers'], 'key'), 'NetGSM ve httpSMS çatıda; deneme sağlayıcısı');
        $this->assertSame(['username', 'password', 'sender', 'iys_filter', 'app_name'], array_column($view['providers'][0]['fields'], 'key'));
        $this->putJson('/v1/system/sms', ['provider' => 'netgsm', 'values' => ['netgsm' => ['username' => '']]], $h)->assertStatus(422)
            ->assertJsonPath('details.fields', fn ($f) => $f['netgsm.username'] === 'NetGSM kullanıcı adını (abone numarası ya da alt kullanıcı) yazın.'
                && $f['netgsm.sender'] === 'Onaylı gönderici başlığını yazın.');

        $view = $this->putJson('/v1/system/sms', ['provider' => 'netgsm', 'values' => ['netgsm' => ['username' => '8503020000', 'password' => 'çok-gizli', 'sender' => 'KODMOB', 'iys_filter' => '0']]], $h)->assertOk()->json();
        $netgsm = $view['providers'][0];
        $this->assertTrue($netgsm['secrets']['password']);
        $this->assertTrue($view['enabled']);
        $this->assertSame(['netgsm'], $view['chain']);
        $this->assertArrayNotHasKey('password', $netgsm['values']);
        $this->assertStringStartsWith('enc:', Options::get('sms_settings')['values']['netgsm']['password']);
        $this->assertStringNotContainsString('çok-gizli', (string) DB::table('events')->get()->toJson());

        $this->putJson('/v1/system/sms', ['values' => ['netgsm' => ['password' => '']]], $h)->assertJsonPath('providers.0.secrets.password', true);
        $this->putJson('/v1/system/sms', ['clear' => ['netgsm' => ['password']]], $h)->assertJsonPath('providers.0.secrets.password', false)->assertJsonPath('enabled', false)
            ->assertJsonPath('problem', 'NetGSM api şifresi eksik (Sistem Ayarları › SMS).');
        $this->putJson('/v1/system/sms', ['values' => ['netgsm' => ['iys_filter' => '99']]], $h)->assertStatus(422)->assertJsonPath('details.fields', fn ($f) => isset($f['netgsm.iys_filter']));
        $this->putJson('/v1/system/sms', ['provider' => 'yok'], $h)->assertStatus(422);
        $this->getJson('/v1/system/sms', $this->as('editor'))->assertForbidden();
    }

    public function test_a_fallback_provider_is_kept_and_both_are_validated(): void
    {
        $h = $this->admin();
        $netgsm = ['username' => '8503020000', 'password' => 'api-sifre', 'sender' => 'KODMOB'];
        $this->putJson('/v1/system/sms', ['provider' => 'httpsms', 'fallback' => 'netgsm', 'values' => ['httpsms' => ['api_key' => 'anahtar'], 'netgsm' => $netgsm]], $h)
            ->assertStatus(422)->assertJsonPath('details.fields', fn ($f) => isset($f['httpsms.from']) && ! isset($f['netgsm.username']));
        $this->putJson('/v1/system/sms', ['provider' => 'netgsm', 'fallback' => 'netgsm', 'values' => ['netgsm' => $netgsm]], $h)
            ->assertStatus(422)->assertJsonPath('details.fields.fallback', 'Yedek sağlayıcı birincilden farklı olmalı.');
        $this->putJson('/v1/system/sms', ['provider' => 'netgsm', 'fallback' => 'yok', 'values' => ['netgsm' => $netgsm]], $h)->assertStatus(422)->assertJsonPath('details.fields', fn ($f) => isset($f['fallback']));

        $view = $this->putJson('/v1/system/sms', ['provider' => 'httpsms', 'fallback' => 'netgsm', 'values' => ['httpsms' => ['api_key' => 'http-anahtar', 'from' => '0532 000 00 01'], 'netgsm' => $netgsm]], $h)->assertOk()->json();
        $this->assertSame(['httpsms', 'netgsm', ['httpsms', 'netgsm'], true], [$view['provider'], $view['fallback'], $view['chain'], $view['enabled']]);
        $this->assertTrue($view['providers'][1]['secrets']['api_key']);
        $this->assertSame('https://api.httpsms.com', $view['providers'][1]['values']['url'], 'sunucu adresi varsayılanı');
        $this->assertStringStartsWith('enc:', Options::get('sms_settings')['values']['httpsms']['api_key']);

        // Birincilin anahtarı silinince yedek tek başına çalışır; sorun birincil için yazılır.
        $view = $this->putJson('/v1/system/sms', ['clear' => ['httpsms' => ['api_key']]], $h)->assertOk()->json();
        $this->assertSame([['netgsm'], true], [$view['chain'], $view['enabled']]);
        $this->assertStringContainsString('httpSMS', (string) $view['problem']);
        // Birincil kapanınca yedek de kapanır.
        $this->putJson('/v1/system/sms', ['provider' => 'off'], $h)->assertOk()->assertJsonPath('fallback', 'off')->assertJsonPath('enabled', false);
    }

    public function test_sending_falls_back_to_the_second_provider(): void
    {
        $this->providers();
        Options::set('sms_settings', ['provider' => 'bir', 'fallback' => 'iki', 'values' => []]);
        $result = Sms::send([['to' => '05321234567', 'name' => 'Ayşe']], 'Kodunuz 123456', 'member.enter');
        $this->assertSame(['iki', 1], [$result['provider'], $result['sent']]);
        $this->assertSame([['bir', 'failed', 'Birinci: telefon çevrim dışı.'], ['iki', 'sent', null]],
            DB::table('sms_log')->orderBy('id')->get()->map(fn ($r) => [$r->provider, $r->status, $r->error])->all());

        // Yedek önce (kod yeniden istendi): birinci hiç denenmez.
        DB::table('sms_log')->delete();
        $this->assertSame('iki', Sms::send([['to' => '05321234567']], 'Kodunuz 654321', 'member.enter', fallbackFirst: true)['provider']);
        $this->assertSame(['iki'], DB::table('sms_log')->pluck('provider')->all());

        // İkisi de gönderemezse ikisinin hatası birlikte.
        Options::set('sms_settings', ['provider' => 'bir', 'fallback' => 'uc', 'values' => []]);
        try {
            Sms::send([['to' => '05321234567']], 'Kod', 'member.enter');
            $this->fail('hata beklenirdi');
        } catch (DomainException $e) {
            $this->assertSame('km_sms_failed', $e->errorCode());
            $this->assertStringContainsString('Birinci: telefon çevrim dışı.', $e->getMessage());
            $this->assertStringContainsString('Üçüncü: kredi bitti.', $e->getMessage());
        }
        SmsProviders::reset();
    }

    public function test_httpsms_request_and_errors(): void
    {
        $h = $this->admin();
        $this->putJson('/v1/system/sms', ['provider' => 'httpsms', 'values' => ['httpsms' => ['api_key' => 'http-anahtar', 'from' => '0532 000 00 01']]], $h)->assertOk();
        Http::fake([
            HttpsmsGateway::URL.'/v1/phones*' => Http::response(['data' => [['phone_number' => '+905320000001'], ['phone_number' => '+905320000002']], 'message' => 'ok', 'status' => 'success']),
            HttpsmsGateway::URL.'/v1/messages/send' => Http::sequence()
                ->push(['data' => ['id' => 'm-1', 'status' => 'pending'], 'message' => 'ok', 'status' => 'success'])
                ->push(['data' => 'Make sure your API key is set', 'message' => 'You are not authorized', 'status' => 'error'], 401)
                ->push(['message' => 'limit', 'status' => 'error'], 402),
            HttpsmsGateway::URL.'/v1/messages/bulk-send' => Http::response(['data' => [['id' => 'm-2'], ['id' => 'm-3']], 'message' => 'ok', 'status' => 'success']),
        ]);

        $this->postJson('/v1/system/sms/senders', ['provider' => 'httpsms'], $h)->assertOk()->assertJsonPath('senders', ['+905320000001', '+905320000002']);
        $this->postJson('/v1/system/sms/test', ['to' => '0532 123 45 67', 'message' => 'Kodunuz 123456'], $h)
            ->assertOk()->assertJsonPath('provider', 'httpsms')->assertJsonPath('log.0.provider', 'httpsms')->assertJsonPath('log.0.job', 'm-1');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v1/messages/send') && $r->method() === 'POST'
            && $r->hasHeader('x-api-Key', 'http-anahtar')
            && $r['from'] === '+905320000001' && $r['to'] === '+905321234567' && $r['content'] === 'Kodunuz 123456');

        $this->postJson('/v1/system/sms/test', ['to' => '05321234567'], $h)
            ->assertStatus(422)->assertJsonPath('code', 'km_sms_failed')->assertJsonPath('message', fn ($m) => str_contains($m, 'httpSMS') && str_contains($m, 'API anahtarı'));
        $this->postJson('/v1/system/sms/test', ['to' => '05321234567'], $h)
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'sınır'));

        // Birden çok alıcı tek istekte (toplu): yedeğe geçilirse aynı kişiye iki kez gitmez.
        $result = Sms::send([['to' => '05321111111'], ['to' => '05322222222']], 'Duyuru', 'user.message');
        $this->assertSame('m-2,m-3', $result['job']);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v1/messages/bulk-send') && $r['to'] === ['+905321111111', '+905322222222']);
    }

    public function test_settings_from_3_0_are_read_and_a_removed_provider_is_explained(): void
    {
        $h = $this->admin();
        // 3.0: NetGSM alanları düz saklanıyordu.
        Options::set('sms_settings', ['provider' => 'netgsm', 'username' => '8503020000', 'password' => Secret::seal('eski'), 'sender' => 'KODMOB', 'iys_filter' => '0', 'app_name' => '']);
        $this->getJson('/v1/system/sms', $h)->assertJsonPath('enabled', true)->assertJsonPath('providers.0.values.username', '8503020000')->assertJsonPath('providers.0.secrets.password', true);

        // Kayıtta olmayan (paketi kaldırılmış) sağlayıcı: ne yapılacağı söylenir.
        Options::set('sms_settings', ['provider' => 'ileti', 'values' => ['ileti' => ['key' => 'x']]]);
        $this->getJson('/v1/system/sms', $h)->assertJsonPath('provider', 'off')->assertJsonPath('problem', fn ($m) => str_contains($m, 'kodmob:add ileti'));
        $this->postJson('/v1/system/sms/test', ['to' => '05321234567'], $h)->assertStatus(422)->assertJsonPath('code', 'km_sms_off');
    }

    public function test_a_package_can_register_its_own_provider(): void
    {
        $h = $this->admin();
        SmsProviders::register(new class implements SmsProvider
        {
            public function key(): string
            {
                return 'deneme';
            }

            public function label(): string
            {
                return 'Deneme sağlayıcı';
            }

            public function help(): string
            {
                return '';
            }

            public function fields(): array
            {
                return [['key' => 'token', 'label' => 'Anahtar', 'type' => 'secret', 'required' => true]];
            }

            public function gateway(array $values): SmsGateway
            {
                return new LogGateway('PAKET');
            }
        });
        $this->putJson('/v1/system/sms', ['provider' => 'deneme', 'values' => ['deneme' => ['token' => 'gizli-anahtar']]], $h)->assertOk()->assertJsonPath('enabled', true);
        $this->postJson('/v1/system/sms/test', ['to' => '05321234567'], $h)->assertOk()->assertJsonPath('sent', 1);
        SmsProviders::reset();
    }

    public function test_netgsm_request_and_errors(): void
    {
        $h = $this->admin();
        $this->netgsm($h);
        Http::fake([
            NetgsmGateway::URL.'/sms/rest/v2/msgheader*' => Http::response(['code' => '00', 'msgheaders' => ['KODMOB', 'KODMOB AS']]),
            NetgsmGateway::URL.'/sms/rest/v2/send' => Http::sequence()
                ->push(['code' => '00', 'jobid' => '17377215342605050417149344', 'description' => 'queued'])
                ->push(['code' => '40', 'description' => 'header'], 406),
        ]);

        $this->postJson('/v1/system/sms/senders', [], $h)->assertOk()->assertJsonPath('senders', ['KODMOB', 'KODMOB AS']);

        $this->postJson('/v1/system/sms/test', ['to' => '0532 123 45 67', 'message' => 'Toplantı “yarın” 15:00’te…'], $h)
            ->assertOk()->assertJsonPath('sent', 1)->assertJsonPath('parts', 1)->assertJsonPath('encoding', 'tr')
            ->assertJsonPath('log.0.recipient', '532*****67')->assertJsonPath('log.0.status', 'sent')->assertJsonPath('log.0.job', '17377215342605050417149344');
        Http::assertSent(function (HttpRequest $r) {
            if (! str_ends_with($r->url(), '/sms/rest/v2/send')) {
                return false;
            }

            return $r->method() === 'POST'
                && $r->hasHeader('Authorization', 'Basic '.base64_encode('8503020000:api-sifre'))
                && $r['msgheader'] === 'KODMOB' && $r['encoding'] === 'tr' && $r['iysfilter'] === '0'
                && $r['messages'] === [['msg' => 'Toplantı "yarın" 15:00\'te...', 'no' => '5321234567']];
        });

        // NetGSM hata kodu: Türkçe açıklama, kayıtta "gitmedi".
        $this->postJson('/v1/system/sms/test', ['to' => '05321234567'], $h)
            ->assertStatus(422)->assertJsonPath('code', 'km_sms_failed')->assertJsonPath('message', fn ($m) => str_contains($m, 'başlığı') && str_contains($m, '40'));
        $this->assertSame('failed', DB::table('sms_log')->orderByDesc('id')->value('status'));

        // Gönderilmeden reddedilenler: geçersiz numara, emoji, uzun metin.
        $this->postJson('/v1/system/sms/test', ['to' => '0212 123 45 67'], $h)->assertStatus(422)->assertJsonPath('details.fields.to', fn ($m) => str_contains($m, 'cep'));
        $this->postJson('/v1/system/sms/test', ['to' => '05321234567', 'message' => 'Selam 😀'], $h)->assertStatus(422)->assertJsonPath('details.fields.message', fn ($m) => str_contains($m, '😀'));
        $this->postJson('/v1/system/sms/test', ['to' => '05321234567', 'message' => str_repeat('a', 919)], $h)->assertStatus(422);
        Http::assertSentCount(3);
        $this->assertStringNotContainsString('Toplantı', (string) DB::table('sms_log')->get()->toJson(), 'metin saklanmaz');
    }

    public function test_users_sms(): void
    {
        $h = $this->admin();
        $this->getJson('/v1/users/options', $h)->assertJsonPath('messaging.sms', false);
        $ids = $this->people();
        $this->postJson('/v1/users/sms', ['ids' => $ids, 'message' => 'Merhaba'], $h)->assertStatus(422)->assertJsonPath('code', 'km_sms_off');

        $this->netgsm($h);
        $this->getJson('/v1/users/options', $h)->assertJsonPath('messaging.sms', true);
        Http::fake([NetgsmGateway::URL.'/*' => Http::response(['code' => '00', 'jobid' => 'j1'])]);
        $res = $this->postJson('/v1/users/sms', ['ids' => $ids, 'message' => 'Sunucu bakımı 22:00\'de.'], $h)->assertOk()->json();
        $this->assertSame(2, $res['sent'], 'aynı numara bir kez gider');
        $this->assertEqualsCanonicalizing(['Telefonu yok', 'Telefon numarası geçersiz (0212 000 00 00)'], array_column($res['skipped'], 'reason'));
        Http::assertSent(fn (HttpRequest $r) => array_column($r['messages'], 'no') === ['5321111111', '5322222222'] || array_column($r['messages'], 'no') === ['5322222222', '5321111111']);

        $event = DB::table('events')->where('event_type', 'users.sms_sent')->first();
        $this->assertNotNull($event);
        $this->assertStringNotContainsString('bakımı', (string) $event->payload, 'mesaj işlem geçmişine yazılmaz');

        // Yetki: km_message_users (Editör'de yok).
        $this->postJson('/v1/users/sms', ['ids' => $ids, 'message' => 'x'], $this->as('editor'))->assertForbidden();
        $this->postJson('/v1/users/sms', ['ids' => [], 'message' => 'x'], $h)->assertStatus(422)->assertJsonPath('details.fields.ids', 'Alıcı seçin.');
    }

    public function test_users_mail(): void
    {
        Mail::fake();
        $h = $this->admin();
        $ids = $this->people();
        $this->postJson('/v1/users/mail', ['ids' => $ids, 'subject' => '', 'message' => ''], $h)->assertStatus(422)->assertJsonStructure(['details' => ['fields' => ['subject', 'message']]]);

        // Tek kişi: hemen; yanıt gönderene gider.
        $one = $this->userId('ayse');
        $this->postJson('/v1/users/mail', ['ids' => [$one], 'subject' => 'Yeni rol', 'message' => "Merhaba Ayşe,\n\nArtık editörsün."], $h)
            ->assertOk()->assertJsonPath('sent', 1)->assertJsonPath('queued', false);
        Mail::assertSent(SiteMail::class, fn (SiteMail $m) => $m->hasTo('ayse@kodmob.test') && $m->hasReplyTo('yonetici@kodmob.test') && $m->subjectLine === 'Yeni rol' && end($m->lines) === '— Yönetici');

        // Çok kişi: arka planda (testte kuyruk eşzamanlı), e-postası olmayan atlanır.
        $res = $this->postJson('/v1/users/mail', ['ids' => $ids, 'subject' => 'Duyuru', 'message' => 'Panel yarın kapalı.'], $h)->assertOk()->json();
        $this->assertSame([4, true], [$res['sent'], $res['queued']]);
        $this->assertSame(['E-postası yok'], array_column($res['skipped'], 'reason'));
        $this->assertSame(4, DB::table('mail_log')->where('kind', 'user.message')->where('subject', 'Duyuru')->where('status', 'sent')->count());
        $this->assertSame(1, DB::table('events')->where('event_type', 'users.mail_sent')->where('subject_id', $one)->count());
    }

    /** NetGSM ayarı (deneme hesabı). */
    private function netgsm(array $h): void
    {
        $this->putJson('/v1/system/sms', ['provider' => 'netgsm', 'values' => ['netgsm' => ['username' => '8503020000', 'password' => 'api-sifre', 'sender' => 'KODMOB']]], $h)->assertOk();
    }

    /** Deneme sağlayıcıları: "bir" ve "uc" gönderemez, "iki" gönderir. */
    private function providers(): void
    {
        foreach (['bir' => 'Birinci: telefon çevrim dışı.', 'iki' => null, 'uc' => 'Üçüncü: kredi bitti.'] as $key => $error) {
            SmsProviders::register(new class($key, $error) implements SmsProvider
            {
                public function __construct(private string $name, private ?string $error) {}

                public function key(): string
                {
                    return $this->name;
                }

                public function label(): string
                {
                    return ucfirst($this->name);
                }

                public function help(): string
                {
                    return '';
                }

                public function fields(): array
                {
                    return [];
                }

                public function gateway(array $values): SmsGateway
                {
                    $error = $this->error;

                    return $error === null ? new LogGateway('DENEME') : new class($error) implements SmsGateway
                    {
                        public function __construct(private string $error) {}

                        public function send(array $numbers, string $text, string $encoding): string
                        {
                            throw new DomainException('km_sms_failed', $this->error, 422);
                        }

                        public function senders(): array
                        {
                            return [];
                        }
                    };
                }
            });
        }
    }

    /** Beş kullanıcı: iki geçerli telefon (biri iki kişide), biri telefonsuz, biri sabit hat; biri e-postasız. */
    private function people(): array
    {
        $rows = [
            ['ayse', 'Ayşe', '0532 111 11 11', 'ayse@kodmob.test'],
            ['ali', 'Ali', '+90 532 222 22 22', 'ali@kodmob.test'],
            ['can', 'Can', '05322222222', 'can@kodmob.test'],
            ['ece', 'Ece', '', 'ece@kodmob.test'],
            ['naz', 'Naz', '0212 000 00 00', ''],
        ];
        $ids = [];
        foreach ($rows as [$username, $name, $phone, $email]) {
            $ids[] = (int) User::query()->create(['username' => $username, 'display_name' => $name, 'phone' => $phone, 'email' => $email, 'password' => 'gizli-sifre-123', 'role' => 'editor', 'status' => User::ACTIVE])->id;
        }

        return $ids;
    }
}
