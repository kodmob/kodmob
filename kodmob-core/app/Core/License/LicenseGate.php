<?php

namespace App\Core\License;

use Illuminate\Http\Request;

/**
 * Lisans kilidi: açık depodaki suret (Licenses'a bakın). Kilit yok: panel istekleri lisanstan etkilenmez.
 */
final class LicenseGate
{
    public static function project(Request $request): void {}

    public static function module(Request $request, string $module): void {}
}
