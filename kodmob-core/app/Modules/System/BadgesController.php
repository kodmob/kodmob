<?php

namespace App\Modules\System;

use App\Core\Http\Controller;
use App\Core\Modules;
use Illuminate\Http\Request;

/**
 * Panel menüsünün rozetleri (`GET /me/badges`): açık modüllerin `badges()`'i, kişinin yetkisine göre.
 *
 *   { counts: { briefs: 3, domains: 1 }, pulse: ['brief', 'jarvis_job'] }
 *
 * `pulse`: canlı şeridin türleri; panel bunlardan biri değişince rozetleri yeniden ister (Modules\Live).
 */
final class BadgesController extends Controller
{
    public function index(Request $request): array
    {
        $counts = $pulse = [];
        foreach (Modules::instances() as $module) {
            foreach ($module->badges() as $page => $badge) {
                if (! $request->user()?->can($badge['can'])) {
                    continue;
                }
                $counts[$page] = max(0, (int) ($badge['count'])());
                if (! empty($badge['pulse'])) {
                    $pulse[] = (string) $badge['pulse'];
                }
            }
        }

        return ['counts' => (object) $counts, 'pulse' => array_values(array_unique($pulse))];
    }
}
