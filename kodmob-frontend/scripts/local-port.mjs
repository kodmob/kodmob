/**
 * Yerel sitenin portu: KM_PORT ortamı, yoksa projenin `profile.js` `LOCAL_PORT`'u, yoksa 8090.
 * Her proje kendi portunu profile.js'de tutar (projenin dosyası, güncelleme dokunmaz): birkaç proje aynı anda açılır.
 */
export async function localPort() {
    if (process.env.KM_PORT) return String(process.env.KM_PORT);
    try {
        const { LOCAL_PORT } = await import('../profile.js');
        if (LOCAL_PORT) return String(LOCAL_PORT);
    } catch {
        // Profil yoksa ya da okunamazsa varsayılan.
    }
    return '8090';
}
