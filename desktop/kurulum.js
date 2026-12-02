const form = document.getElementById('form');
const hata = document.getElementById('hata');
const dugme = document.getElementById('kaydet');
const deger = (id) => document.getElementById(id).value;

document.getElementById('isletme').focus();
// Çekirdekte Geliştirici rolü varsa ikinci hesap (çekirdek ayarları onda) istenir.
window.masaustu?.bilgi().then(({ gelistiriciRolu }) => {
    if (!gelistiriciRolu) return;
    document.getElementById('gelistiriciAlani').hidden = false;
    for (const id of ['gelistirici', 'gelistiriciSifre']) document.getElementById(id).required = true;
    document.getElementById('yoneticiNot').textContent = 'Programın bütün ekranları, kullanıcılar ve proje ayarları.';
});
form.addEventListener('submit', async (e) => {
    e.preventDefault();
    hata.textContent = '';
    dugme.disabled = true;
    dugme.textContent = 'Kuruluyor…';
    const sonuc = await window.masaustu.kurulum({
        isletme: deger('isletme'), ad: deger('ad'), kullanici: deger('kullanici'), sifre: deger('sifre'),
        gelistirici: deger('gelistirici'), gelistiriciSifre: deger('gelistiriciSifre'),
    });
    if (sonuc?.hata) {
        hata.textContent = sonuc.hata;
        dugme.disabled = false;
        dugme.textContent = 'Kurulumu tamamla';
    }
});
