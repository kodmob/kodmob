<?php

namespace App\Modules\Auth\Http;

use App\Core\Http\Controller;
use App\Core\Http\Field;
use App\Core\Http\Schema;
use App\Modules\Auth\Services\Passkeys;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Hesabım › Giriş yöntemleri › Geçiş anahtarları (app; K55) (kişi yalnızca kendininkini yönetir; docs/done-giris-kurtarma-raporu.md):
 *
 *   GET    /me/passkeys            liste
 *   POST   /me/passkeys/options    kayıt seçenekleri (navigator.credentials.create)
 *   POST   /me/passkeys            kayıt { id, clientDataJSON, authenticatorData, publicKey, alg, transports?, name? }
 *   DELETE /me/passkeys/{id}       sil
 */
final class PasskeysController extends Controller
{
    public static function schema(): Schema
    {
        return Schema::object([
            'id' => Field::string('Geçiş anahtarı eksik.')->max(255)->describe('Anahtarın kimliği (base64url).'),
            'clientDataJSON' => Field::string('Geçiş anahtarı eksik.')->max(4000)->describe('İstemci verisi (base64url).'),
            'authenticatorData' => Field::string('Geçiş anahtarı eksik.')->max(4000)->describe('Doğrulayıcı verisi (base64url).'),
            'publicKey' => Field::string('Cihazınız genel anahtarı vermedi; tarayıcınızı güncelleyin.')->max(4000)->describe('Genel anahtar, SPKI (base64url; getPublicKey()).'),
            'alg' => Field::integer('Geçiş anahtarının türü eksik.')->describe('COSE algoritması: -7 ES256, -257 RS256.'),
            'name' => Field::string()->optional()->max(80)->describe('Ad (ör. Dizüstü, telefon); boşsa cihazın adı.'),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        return $this->noStore(['items' => Passkeys::list($request->user())]);
    }

    public function options(Request $request): JsonResponse
    {
        return $this->noStore(Passkeys::registerOptions($request->user(), $request));
    }

    public function store(Request $request): JsonResponse
    {
        $input = $this->input($request);
        $body = self::schema()->validate($input) + ['transports' => (array) ($input['transports'] ?? [])];

        return $this->noStore(Passkeys::register($request->user(), $body, $request), 201);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        return $this->noStore(Passkeys::delete($request->user(), $id));
    }
}
