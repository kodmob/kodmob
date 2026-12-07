<?php

namespace App\Modules\Auth;

use App\Core\Module;

/**
 * Oturum (çekirdek): panele giriş, jeton yenileme, şifre yenileme (e-posta ya da SMS kodu), iki adımlı doğrulama,
 * geçiş anahtarı, projeler arası geçiş. Uçları routes/api.php'de; yetkisiz uçlar ArchitectureTest'in herkese açık
 * listesinde gerekçeli. Kullanıcı modeli (`Models\User`) bütün çatının kullandığı kimliktir.
 */
final class AuthModule extends Module {}
