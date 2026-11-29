<?php

namespace Tests\Feature;

use App\Core\Security\OneTimeCode;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * Tek kullanımlık anahtar ve kodların ortak parçaları. Saklanan özetlerin biçimi sabit: yükseltmeden önce gönderilmiş
 * bağlantı ve kodlar yükseltmeden sonra da geçerli kalmalı.
 */
class OneTimeCodeTest extends TestCase
{
    public function test_tokens_are_url_safe_and_hex_tokens_keep_their_length(): void
    {
        $token = OneTimeCode::token();
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $token);
        $this->assertNotSame($token, OneTimeCode::token());
        $this->assertMatchesRegularExpression('/^[0-9a-f]{48}$/', OneTimeCode::hex());
        $this->assertSame(hash('sha256', 'abc'), OneTimeCode::hash('abc'));
    }

    public function test_digits_keep_leading_zeros_and_clean_strips_separators(): void
    {
        for ($i = 0; $i < 50; $i++) {
            $this->assertMatchesRegularExpression('/^\d{6}$/', OneTimeCode::digits());
        }
        $this->assertMatchesRegularExpression('/^\d{8}$/', OneTimeCode::digits(8));
        $this->assertSame('012345', OneTimeCode::clean(' 012-345 '));
        $this->assertSame('', OneTimeCode::clean('12345'));
        $this->assertSame('', OneTimeCode::clean('1234567'));
    }

    public function test_bound_hash_matches_the_stored_formats(): void
    {
        $key = (string) config('app.key');
        // Panel şifre yenileme (user_tokens, sms): "kişi|kod"
        $this->assertSame(hash_hmac('sha256', '7|123456', $key), OneTimeCode::bound('123456', 7));
        // Üyenin telefon kodu (member_tokens): "üye|telefon|amaç|kod"
        $this->assertSame(hash_hmac('sha256', '3|+905551112233|phone|000042', $key), OneTimeCode::bound('000042', 3, '+905551112233', 'phone'));
    }

    public function test_send_limit_counts_all_keys_and_stops_at_the_first_full_one(): void
    {
        $a = 'km-test-send|a';
        $b = 'km-test-send|b';
        RateLimiter::clear($a);
        RateLimiter::clear($b);

        $this->assertTrue(OneTimeCode::allowSend([$a, $b], 2));
        $this->assertTrue(OneTimeCode::allowSend([$a], 2));
        // a doldu: b sayılmaz
        $this->assertFalse(OneTimeCode::allowSend([$a, $b], 2));
        $this->assertSame(1, RateLimiter::attempts($b));
        $this->assertTrue(OneTimeCode::allowSend([$b], 2));
        $this->assertFalse(OneTimeCode::allowSend([$b], 2));
    }
}
