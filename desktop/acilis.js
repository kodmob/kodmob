window.masaustu?.bilgi().then(({ ad, surum }) => {
    document.getElementById('ad').textContent = ad;
    document.title = ad;
    document.getElementById('durum').textContent = `Sürüm ${surum} · veriler hazırlanıyor…`;
});
