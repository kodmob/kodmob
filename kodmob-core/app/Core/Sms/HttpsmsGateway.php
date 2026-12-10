<?php

namespace App\Core\Sms;

use App\Core\Exceptions\DomainException;
use App\Core\Http\MessageCatalog;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * httpSMS API'si (https://api.httpsms.com, başlık `x-api-Key`; NdoleStudio/httpsms `api/docs/swagger.json`):
 *
 *   POST /v1/messages/send       { from, to, content }      tek alıcı → { data: { id, status: "pending" } }
 *   POST /v1/messages/bulk-send  { from, to: [...], content } birden çok alıcı tek istekte
 *   GET  /v1/phones                                         hesaptaki telefonlar → { data: [{ phone_number }] }
 *
 * Numaralar uluslararası biçimde (+90…). İstek kabul edilince mesaj telefonun kuyruğuna girer ("pending"); telefon
 * kapalıysa gitmez ve bu yanıtta görünmez.
 */
final class HttpsmsGateway implements SmsGateway
{
    public const URL = 'https://api.httpsms.com';

    public function __construct(
        private readonly string $apiKey,
        private readonly string $from,
        private readonly string $url = '',
    ) {}

    public function send(array $numbers, string $text, string $encoding): string
    {
        $to = array_map(static fn (string $no) => '+90'.$no, $numbers);
        $single = count($to) === 1;
        $json = $this->call('post', $single ? '/v1/messages/send' : '/v1/messages/bulk-send', [
            'from' => $this->sender(), 'to' => $single ? $to[0] : $to, 'content' => $text,
        ]);

        return mb_substr(implode(',', $this->ids($json['data'] ?? $json)), 0, 64);
    }

    /** Hesaptaki telefonların numaraları ("Bağlantıyı dene"; gönderen numara buradan seçilir). */
    public function senders(): array
    {
        $phones = $this->call('get', '/v1/phones', ['limit' => 20])['data'] ?? [];

        return array_values(array_unique(array_filter(array_map(static fn ($p) => is_array($p) ? (string) ($p['phone_number'] ?? '') : '', is_array($phones) ? $phones : []))));
    }

    /** Gönderen numara (+90…); geçersizse yöneticiye ne yapacağını söyleyen hata. */
    private function sender(): string
    {
        $number = SmsText::number($this->from);
        if ($number === null) {
            throw new DomainException('km_sms_failed', 'httpSMS: telefon numarası geçersiz (Sistem Ayarları › SMS).', 422);
        }

        return '+90'.$number;
    }

    /** Yanıttaki mesaj kimlikleri (tek mesaj, liste ya da toplu yanıtın listesi). @return list<string> */
    private function ids(mixed $data): array
    {
        if (! is_array($data)) {
            return [];
        }
        if (isset($data['id'])) {
            return [(string) $data['id']];
        }

        $ids = [];
        foreach ($data as $item) {
            array_push($ids, ...$this->ids(is_array($item) && isset($item['data']) ? $item['data'] : $item));
        }

        return $ids;
    }

    private function call(string $method, string $path, array $data): array
    {
        $base = rtrim($this->url !== '' ? $this->url : self::URL, '/');
        try {
            $request = Http::withHeaders(['x-api-Key' => $this->apiKey])->acceptJson()->timeout(20);
            /** @var Response $response */
            $response = $method === 'get' ? $request->get($base.$path, $data) : $request->post($base.$path, $data);
        } catch (ConnectionException $e) {
            throw new DomainException('km_sms_failed', MessageCatalog::format('httpSMS\'e bağlanılamadı: {error}', ['error' => mb_substr($e->getMessage(), 0, 200)]), 502);
        }
        $json = $response->json();
        if ($response->successful() && is_array($json)) {
            return $json;
        }
        $detail = is_array($json) ? trim((string) ($json['message'] ?? '')) : '';
        $message = match (true) {
            in_array($response->status(), [401, 403], true) => 'API anahtarı geçersiz (Sistem Ayarları › SMS).',
            $response->status() === 402 => 'hesabın gönderim sınırı doldu.',
            $response->status() >= 500 => 'sunucu hatası; biraz sonra yeniden deneyin.',
            default => 'istek reddedildi'.($detail !== '' ? ': '.mb_substr($detail, 0, 200) : '.'),
        };

        throw new DomainException('km_sms_failed', MessageCatalog::format('httpSMS: {error} (HTTP {status})', ['error' => $message, 'status' => $response->status()]), 422, ['provider_status' => $response->status()]);
    }
}
