<?php

namespace App\Core\Http;

use App\Core\Exceptions\DomainException;
use App\Core\Support\ErrorJournal;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException as LaravelValidation;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Bütün hataları tek biçime çevirir: `{ code, message, details }` (tv-core'daki
 * ResourceController ile aynı). Kodlar ön yüzün hata haritasındaki `km_*`
 * anahtarlarıdır. Beklenmeyen hatalar günlüğe yazılır, istemciye genel metin ve
 * hata kodu gider (`details.ref`; ayrıntısı ErrorJournal'da); ayrıntı yalnızca
 * APP_DEBUG açıkken `details.debug` altındadır.
 */
final class ErrorRenderer
{
    public static function register(Exceptions $exceptions): void
    {
        $exceptions->dontReport([DomainException::class]);
        $exceptions->shouldRenderJsonWhen(fn () => true);
        $exceptions->render(fn (Throwable $e) => self::render($e));
    }

    public static function render(Throwable $e): JsonResponse
    {
        [$status, $code, $message, $details] = match (true) {
            $e instanceof DomainException => [$e->status(), $e->errorCode(), $e->getMessage(), $e->details()],
            $e instanceof LaravelValidation => [422, 'km_validation_failed', 'Formdaki hatalı alanları düzeltin.', ['fields' => array_map(fn (array $m) => $m[0], $e->errors())]],
            $e instanceof AuthenticationException => [401, 'km_unauthenticated', 'Oturumunuz kapanmış. Lütfen yeniden giriş yapın.', []],
            $e instanceof ThrottleRequestsException => [429, 'km_rate_limited', 'Çok fazla istek gönderildi. Biraz bekleyip tekrar deneyin.', ['retry_after' => (int) ($e->getHeaders()['Retry-After'] ?? 60)]],
            $e instanceof PostTooLargeException => [413, 'km_upload_too_large', 'Gönderilen dosya sunucunun izin verdiği boyuttan büyük.', []],
            $e instanceof ModelNotFoundException, $e instanceof NotFoundHttpException => [404, 'km_not_found', 'İstenen kayıt ya da adres bulunamadı.', []],
            $e instanceof MethodNotAllowedHttpException => [405, 'km_method_not_allowed', 'Bu adres bu istek türünü desteklemiyor.', []],
            $e instanceof QueryException => self::database($e),
            $e instanceof HttpExceptionInterface => [$e->getStatusCode(), 'http_'.$e->getStatusCode(), $e->getMessage() ?: 'İstek işlenemedi.', []],
            default => [500, 'km_internal_error', 'Beklenmeyen bir hata oluştu. İşlem kaydedilmedi, tekrar deneyin.', []],
        };

        // Mesajın kodu (çeviri bununla bulunur; MessageCatalog), hata kaydı numarası eklenmeden önce. Mesaj ve alan
        // hataları isteğin dilinde (K41; UiLanguage).
        $messageCode = MessageCatalog::code($message);
        $message = MessageCatalog::translate($messageCode, $message);
        if (is_array($details['fields'] ?? null) && is_array($details['codes'] ?? null)) {
            foreach ($details['fields'] as $field => $text) {
                $fieldCode = $details['codes'][$field] ?? null;
                if (is_string($text) && is_string($fieldCode)) {
                    $details['fields'][$field] = MessageCatalog::translate($fieldCode, $text);
                }
            }
        }
        // Beklenmeyen hata: kod alır, mesajda yazar; ayrıntısı Sistem Sağlığı › Hata kodları'nda (ErrorJournal).
        if (in_array($code, ['km_database_error', 'km_database_unavailable', 'km_database_outdated', 'km_internal_error'], true)) {
            $request = request();
            $details['ref'] = ErrorJournal::record($e, $request->user()?->getAuthIdentifier(), $request->method().' '.$request->path());
            $message .= (UiLanguage::current() === 'tr' ? ' Hata kodu: ' : ' Error code: ').$details['ref'];
        }

        if ($status >= 500 && config('app.debug')) {
            $details['debug'] = ['exception' => $e::class, 'message' => $e->getMessage(), 'at' => $e->getFile().':'.$e->getLine()];
        }

        $headers = $e instanceof HttpExceptionInterface ? $e->getHeaders() : [];

        return new JsonResponse(['code' => $code, 'message' => $message, 'message_code' => $messageCode, 'details' => (object) $details], $status, $headers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Veritabanı hatası duruma göre: sunucuya ulaşılamıyor (503; MySQL 2002 / 2006, PostgreSQL 08xxx), tablolar yeni
     * sürüme göre güncel değil (eksik tablo / sütun: kurulum adresi), öteki (değişiklik yapılmadı). Hata kodu her birinde.
     *
     * @return array{0:int,1:string,2:string,3:array<string,mixed>}
     */
    public static function database(QueryException $e): array
    {
        $text = $e->getMessage();
        if (preg_match('/SQLSTATE\[08|\[(2002|2003|2006)\]|could not connect|Connection refused/i', $text)) {
            return [503, 'km_database_unavailable', 'Veritabanına ulaşılamıyor; işlem yapılmadı. Biraz sonra tekrar deneyin, sürerse yöneticiye bildirin.', []];
        }
        if (preg_match('/SQLSTATE\[(42S02|42S22|42P01|42703)\]|no such (table|column)/i', $text)) {
            return [500, 'km_database_outdated', 'Bu işlem şu an yapılamıyor: veritabanı tabloları yeni sürüme göre güncel değil. Yönetici kurulum adresini bir kez açmalı (Sistem Sağlığı).', []];
        }

        return [500, 'km_database_error', 'Veritabanı işlemi tamamlanamadı; değişiklik yapılmadı. Sürerse bu kodu yöneticiye iletin.', []];
    }
}
