/**
 * public_html/.htaccess yönetimin klasörünü (`yonetim` ya da `manage`; manifest `panel.base`) tek sayfa olarak açıyor
 * mu: `RewriteRule ^(yonetim|manage)/…`. 6.0'dan önceki kopyada yalnızca `^panel/` vardır ve yönetim canlıda 404
 * verir; paketleyici (package-release.mjs) bu durumda durur. Sunucudaki karşılığı: DeployCheck::routesPanel.
 */
export function routesPanel(htaccess, folder) {
    const name = String(folder).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    return new RegExp(`^\\s*RewriteRule\\s+\\^(?:\\((?:[\\w-]+\\|)*${name}(?:\\|[\\w-]+)*\\)|${name})/`, 'm').test(String(htaccess));
}
