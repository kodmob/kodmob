/**
 * Deneme profilinin panel uzantısı (biçim: src/profiles/starter/panel.js): deneme türleri. Hizmetler ve Referanslar'ın
 * sitede sayfası yok (deneme profilinde yalnızca projeler listesi ve proje sayfası).
 */
export const TYPES = {
    projects: { label: 'Portföy', singular: 'Çalışma', icon: 'briefcase', orderable: true, newLabel: 'Yeni çalışma', record: 'project', can: 'km_manage_projects', slug: 'projeler', featured: true },
    services: { label: 'Hizmetler', singular: 'Hizmet', icon: 'layers', orderable: true, newLabel: 'Yeni hizmet', record: 'service', can: 'km_manage_services', slug: 'hizmetler' },
    references: { label: 'Referanslar', singular: 'Referans', icon: 'users', orderable: true, newLabel: 'Yeni referans', record: 'reference', can: 'km_manage_references', slug: 'referanslar' },
    // Üye girişli tür (sunucuda tests/Support/Taxonomy/AdType): üye app'te Kayıtlarım'dan girer (4b2).
    ads: { label: 'İlanlar', singular: 'İlan', icon: 'layers', orderable: false, newLabel: 'Yeni ilan', record: 'ad', can: 'km_manage_ads', slug: 'ilanlar', members: true },
};

export const PAGES = [];
