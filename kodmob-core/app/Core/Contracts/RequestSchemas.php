<?php

namespace App\Core\Contracts;

use App\Core\Extensions\Extensions;
use App\Core\Extensions\ToolManifest;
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
        'PUT /v1/seo/redirects/{id}' => 'App\Modules\Seo\Services\Redirects::schema',
        'POST /v1/push/subscribe' => 'App\Core\Push\PushSubscriptions::schema',
        'POST /v1/admin/content/{type}/{id}/review' => 'App\Modules\Content\Http\AdminContentController::reviewSchema',
        'POST /v1/auth/forgot' => 'App\Modules\Auth\Http\AuthController::forgotSchema',
        'POST /v1/auth/reset' => 'App\Modules\Auth\Http\AuthController::resetSchema',
        'POST /v1/auth/passkey' => 'App\Modules\Auth\Http\AuthController::passkeySchema',
        'POST /v1/me/passkeys' => 'App\Modules\Auth\Http\PasskeysController::schema',
        'POST /v1/remote/handshake' => 'App\Modules\Remote\RemoteController::handshakeSchema',
        'POST /v1/remote/mcp' => 'App\Modules\Remote\RemoteController::mcpSchema',
        'POST /v1/remote/actions/{capability}/execute' => 'App\Modules\Remote\RemoteController::executeSchema',
        'POST /v1/remote/actions/executions/{executionId}/rollback' => 'App\Modules\Remote\RemoteController::rollbackSchema',
        'POST /v1/remote/approvals/{approvalId}/approve' => 'App\Modules\Remote\RemoteController::approvalDecisionSchema',
        'POST /v1/remote/approvals/{approvalId}/reject' => 'App\Modules\Remote\RemoteController::approvalDecisionSchema',
        'POST /v1/remote/autonomy/reset' => 'App\Modules\Remote\RemoteController::resetAutonomySchema',
        'PUT /v1/admin/license/key' => 'App\Modules\License\LicenseController::keySchema',
        'POST /v1/admin/license/lease' => 'App\Modules\License\LicenseController::leaseSchema',
    ];

    /** @return array<string,array> "YÖNTEM /yol" → JSON Schema (çatınınkiler ve resmî modüllerinkiler: Module::schemas) */
    public static function bodies(): array
    {
        $providers = self::ROUTES;
        foreach (Extensions::modules() as $module) {
            if ($module['source'] === ToolManifest::OFFICIAL) {
                $providers += (new $module['class'])->schemas();
            }
        }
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
