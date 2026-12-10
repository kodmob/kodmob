import { startPage } from '@/app.js';
import { AUTH_COMPONENTS } from '@/auth/pages.js';

// Giriş sayfaları (src/auth): beş rota, tek betik; kart hangi bileşeni kullanıyorsa o çalışır.
startPage({ components: AUTH_COMPONENTS });
