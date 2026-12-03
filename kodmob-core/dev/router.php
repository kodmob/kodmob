<?php

/*
 * Yerel geliştirme: PHP'nin yerleşik sunucusu için yönlendirici. Site kökündeki
 * ve api/ klasöründeki .htaccess kurallarının karşılığıdır (Apache gerekmez):
 *
 *   php -S 127.0.0.1:8090 -t <kök>/public_html kodmob-core/dev/router.php
 *
 * (kodmob-frontend: `npm run serve:local` bunu çalıştırır.)
 */

// Ayrı depolama (uçtan uca test ortamı, kodmob-frontend/e2e): süreç ortamındaki değer Laravel'in okuduğu yere.
if (($storage = getenv('LARAVEL_STORAGE_PATH')) !== false && $storage !== '') {
    $_SERVER['LARAVEL_STORAGE_PATH'] = $_ENV['LARAVEL_STORAGE_PATH'] = $storage;
}

$root = $_SERVER['DOCUMENT_ROOT'];
$uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$path = rawurldecode((string) (parse_url($uri, PHP_URL_PATH) ?: '/'));

// Sunucu havuzunun yoklaması (kodmob-frontend/scripts/php-pool.mjs): cevap veren süreç havuzun kendisi mi.
if ($path === '/km-pool-ping') {
    header('X-Km-Pool: '.(getenv('KM_POOL_TOKEN') ?: ''));
    http_response_code(204);

    return true;
}

$run = static function (string $file, string $scriptName) use ($root): bool {
    $_SERVER['SCRIPT_FILENAME'] = $root.$scriptName;
    $_SERVER['SCRIPT_NAME'] = $scriptName;
    $_SERVER['PHP_SELF'] = $scriptName;
    chdir(dirname($root.$scriptName));
    require $root.$scriptName;

    return true;
};

// /api/… : var olan dosya (render.php gibi) doğrudan, gerisi Laravel.
if (preg_match('#^/api(/|$)#', $path)) {
    if (str_starts_with($path, '/api/_core')) {
        http_response_code(403);

        return true;
    }
    $file = $root.$path;
    if ($path !== '/api/' && is_file($file)) {
        return str_ends_with($file, '.php') ? $run($file, $path) : false;
    }

    return $run($root.'/api/index.php', '/api/index.php');
}

// Görsel klasöründe betik yok.
if (preg_match('#^/media/.*\.(php\d?|phtml|phar)$#i', $path)) {
    http_response_code(403);

    return true;
}

// Medya kökü site kökünün dışındaysa (masaüstü kurulum: veri klasörü; MEDIA_ROOT) /media/… oradan verilir.
$mediaRoot = getenv('MEDIA_ROOT') ?: '';
if ($mediaRoot !== '' && preg_match('#^/media/(.+)$#', $path, $m) && ! str_contains($m[1], '..')) {
    $file = rtrim($mediaRoot, '/\\').'/'.$m[1];
    if (is_file($file)) {
        $types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif', 'avif' => 'image/avif', 'svg' => 'image/svg+xml', 'pdf' => 'application/pdf'];
        header('Content-Type: '.($types[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
        header('Content-Length: '.filesize($file));
        readfile($file);

        return true;
    }
}

// Silinmiş görsel: dosyası olmayan görsel adresi "resim yok" görseline (.htaccess'teki kural).
if (preg_match('#^/media/.+\.(jpe?g|png|webp|gif|avif)$#i', $path) && ! is_file($root.$path) && is_file($root.'/assets/img/resim-yok.svg')) {
    header('Content-Type: image/svg+xml');
    readfile($root.'/assets/img/resim-yok.svg');

    return true;
}

// Panel tek sayfa: /panel/ altında dosyası olmayan, uzantısız her adres panel/index.html (.htaccess'teki kural).
if (str_starts_with($path, '/panel/') && ! preg_match('#\.[a-z0-9]+$#i', $path) && ! is_file($root.$path) && is_file($root.'/panel/index.html')) {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    readfile($root.'/panel/index.html');

    return true;
}
// 3. Arayüz Portalı tek sayfa: yalnızca app/index.html derlenmişse /app/* SPA olarak sunulur.
if (is_file($root.'/app/index.html') && ($path === '/app' || str_starts_with($path, '/app/')) && ! preg_match('#\.[a-z0-9]+$#i', $path) && ! is_file($root.$path)) {
    if ($path === '/app') {
        header('Location: /app/', true, 301);

        return true;
    }
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    readfile($root.'/app/index.html');

    return true;
}
// Mobil uygulamanın doğrulama dosyaları (.htaccess'teki ForceType): uzantısız apple-app-site-association da JSON.
if (preg_match('#^/\.well-known/(assetlinks\.json|apple-app-site-association)$#', $path) && is_file($root.$path)) {
    header('Content-Type: application/json');
    readfile($root.$path);

    return true;
}
// Yalnızca render.php içindir: rota tablosu ve sayfa kabukları (alt sitelerinki _sites/<anahtar>/).
if (in_array($path, ['/km-manifest.json', '/km-blocks.json'], true) || preg_match('#^/_(pages|sites)(/|$)#', $path)) {
    http_response_code(403);

    return true;
}
// Gerçek klasörler (assets, media, panel, _ui ve derlendiyse app) ve dosyalar doğrudan; eğik çizgisiz gelirse tamamlanır.
$static = (bool) preg_match('#^/(assets|media|panel|_ui)(/|$)#', $path) || (is_file($root.'/app/index.html') && (bool) preg_match('#^/app(/|$)#', $path));
if ($static && is_dir($root.$path) && ! str_ends_with($path, '/')) {
    header('Location: '.$path.'/', true, 301);

    return true;
}
// Kök adres, site haritası, robots/llms, eski kabukların index.html'leri ve dosyası olmayan her adres
// (klasör olsa da: eski sürümden kalan tr/, en/…) render.php'ye. Varsayılan dil öneksizdir.
if ($path === '/'
    || in_array($path, ['/sitemap.xml', '/robots.txt', '/llms.txt', '/llms-full.txt'], true)
    || (! $static && str_ends_with($path, '/index.html'))
    || (! $static && ! is_file($root.$path))) {
    return $run($root.'/api/render.php', '/api/render.php');
}

return false;
