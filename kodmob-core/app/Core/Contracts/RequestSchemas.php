<?php

namespace App\Core\Contracts;

use App\Core\Http\Schema;

/**
 * İstek şeması bildirimsel tanımlanan uçlar (Core\Http\Schema): "YÖNTEM /yol" → şemayı veren statik yöntem. Şemaya
 * geçen uç buraya eklenir; OpenAPI istek gövdesini buradan alır (docs/done-sozlesme-raporu.md §4.2: dokunulan uç şemaya
 * geçer, elle doğrulama bir anda kaldırılmaz).
 */
final class RequestSchemas
{
    private const ROUTES = [
        'POST /v1/users' => 'App\Modules\Users\UserService::createSchema',
        'PUT /v1/users/{id}' => 'App\Modules\Users\UserService::updateSchema',
        'POST /v1/seo/redirects' => 'App\Modules\Seo\Services\Redirects::schema',
        'POST /v1/announcements' => 'App\Modules\Announcements\Announcements::schema',
        'PUT /v1/announcements/{id}' => 'App\Modules\Announcements\Announcements::schema',
        'POST /v1/admin/addresses/neighborhoods' => 'App\Modules\Addresses\AddressesController::neighborhoodSchema',
        'POST /v1/admin/addresses/streets' => 'App\Modules\Addresses\AddressesController::streetSchema',
        'PUT /v1/seo/redirects/{id}' => 'App\Modules\Seo\Services\Redirects::schema',
        'POST /v1/push/subscribe' => 'App\Core\Push\PushSubscriptions::schema',
        'POST /v1/content/{type}/{id}/review' => 'App\Modules\Content\Http\AdminContentController::reviewSchema',
        // 1.x boyunca eski adres (K68; 2.0'da kalkar).
        'POST /v1/admin/content/{type}/{id}/review' => 'App\Modules\Content\Http\AdminContentController::reviewSchema',
        'PUT /v1/admin/site-pages/{name}' => 'App\Modules\Site\Http\LayoutsController::switchSchema',
        'POST /v1/auth/forgot' => 'App\Modules\Auth\Http\AuthController::forgotSchema',
        'POST /v1/auth/reset' => 'App\Modules\Auth\Http\AuthController::resetSchema',
        'POST /v1/auth/passkey' => 'App\Modules\Account\Http\LoginController::passkeySchema',
        'POST /v1/auth/two-factor' => 'App\Modules\Account\Http\LoginController::twoFactorSchema',
        'POST /v1/auth/register' => 'App\Modules\Account\Http\AccountController::registerSchema',
        'POST /v1/auth/verify' => 'App\Modules\Account\Http\AccountController::verifySchema',
        'POST /v1/me/passkeys' => 'App\Modules\Auth\Http\PasskeysController::schema',
        'PUT /v1/me' => 'App\Modules\Account\Http\MeController::schema',
        'POST /v1/me/email/confirm' => 'App\Modules\Account\Http\MeController::confirmSchema',
        'PUT /v1/me/phone' => 'App\Modules\Account\Http\MeController::phoneSchema',
        'POST /v1/me/phone/confirm' => 'App\Modules\Account\Http\MeController::confirmSchema',
        'DELETE /v1/me' => 'App\Modules\Account\Http\MeController::deleteSchema',
        'POST /v1/auth/external' => 'App\Modules\Account\Http\LoginController::externalSchema',
        'PUT /v1/me/privacy' => 'App\Modules\Account\Http\MeController::privacySchema',
        'PUT /v1/me/contact' => 'App\Modules\Account\Http\MeController::contactSchema',
        'POST /v1/remote/handshake' => 'App\Modules\Remote\RemoteController::handshakeSchema',
        'POST /v1/remote/mcp' => 'App\Modules\Remote\RemoteController::mcpSchema',
        'POST /v1/remote/actions/{capability}/execute' => 'App\Modules\Remote\RemoteController::executeSchema',
        'POST /v1/remote/actions/executions/{executionId}/rollback' => 'App\Modules\Remote\RemoteController::rollbackSchema',
        'POST /v1/remote/approvals/{approvalId}/approve' => 'App\Modules\Remote\RemoteController::approvalDecisionSchema',
        'POST /v1/remote/approvals/{approvalId}/reject' => 'App\Modules\Remote\RemoteController::approvalDecisionSchema',
        'POST /v1/remote/autonomy/reset' => 'App\Modules\Remote\RemoteController::resetAutonomySchema',
    ];

    /** @return array<string,array> "YÖNTEM /yol" → JSON Schema (çatının uçları; projenin modülününkiler ProvidesSchemas ile, Contracts birleştirir) */
    public static function bodies(): array
    {
        $providers = self::ROUTES;
        ksort($providers);
        $out = [];
        foreach ($providers as $route => $provider) {
            /** @var Schema $schema */
            $schema = call_user_func($provider);
            $out[$route] = $schema->json();
        }

        return $out;
    }
}
