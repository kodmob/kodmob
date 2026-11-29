#!/usr/bin/env bash
# Uygulamada (WebView) dis baglantilar dogru uygulamaya gidiyor mu? (Kasim 2026)
# On kosul: emulator acik, debug APK kurulu, uygulama sitede (onboarding gecilmis).
#   bash test/dis-baglantilar.sh
# Her baglanti sitenin icinden bir <a> tiklamasi gibi acilir; sonra on plandaki
# pencerenin paketi okunur. Uygulama ici kalmasi gereken (kendi sitesi) ile disari
# cikmasi gerekenler (tel, mailto, sms, wa.me, harita, twitter) ayri denetlenir.
set -u
ADB="${ADB:-$LOCALAPPDATA/Android/Sdk/platform-tools/adb.exe}"
# Paket ve site app.config.json'dan (mobile/ klasöründe çalıştırın: cd mobile && bash test/...)
PKG="${PKG:-$(node -p "require('./app.config.json').appId")}"
SITE="${SITE:-$(node -p "require('./app.config.json').url.replace(/\/+$/, '')")}"
ALAN="${SITE#https://}"
DIR="$(cd "$(dirname "$0")" && pwd)"
hata=0
# Pencere odagi gecis sirasinda null olabildiginden etkin (resumed) aktivitenin paketi okunur
on_plan() { "$ADB" shell dumpsys activity activities | grep -m1 -E 'topResumedActivity|ResumedActivity:' | sed 's/.* u0 \([^/ }]*\).*/\1/' | tr -d '\r'; }
uygulamaya_don() { "$ADB" shell am start -n $PKG/.MainActivity >/dev/null 2>&1; sleep 4; }
cdp() { node "$DIR/cdp.mjs" "$1"; }
baglan() {
  local PID; PID=$("$ADB" shell pidof $PKG | tr -d '\r')
  "$ADB" forward tcp:9333 localabstract:webview_devtools_remote_$PID >/dev/null
}

baglan
echo "Sayfa: $(cdp 'location.href')"
echo "navigator.share: $(cdp 'typeof navigator.share')   Capacitor Share eklentisi: $(cdp '!!(window.Capacitor&&Capacitor.Plugins&&Capacitor.Plugins.Share)')"

dene() { # dene <aciklama> <url> <beklenen: disari|ici> [target]
  local hedef="${4:-}"
  cdp "(()=>{const a=document.createElement('a');a.href='$2';${hedef:+a.target='$hedef';}document.body.appendChild(a);a.click();a.remove();return 'tiklandi'})()" >/dev/null
  sleep 5
  local on; on=$(on_plan)
  if [ "$3" = "disari" ]; then
    if [ "$on" != "$PKG" ] && [ -n "$on" ]; then echo "✓ $1 → $on"; else echo "✗ $1 → uygulama disina cikmadi ($on)"; hata=$((hata+1)); fi
  else
    if [ "$on" = "$PKG" ]; then echo "✓ $1 → uygulama icinde ($(cdp 'location.pathname'))"; else echo "✗ $1 → disari gitti ($on)"; hata=$((hata+1)); fi
  fi
  uygulamaya_don; baglan
}

dene "telefon (tel:)"            "tel:+905550000000"                         disari
dene "e-posta (mailto:)"         "mailto:info@$ALAN?subject=Deneme"  disari
dene "SMS (sms:)"                "sms:+905550000000?body=Merhaba"            disari
dene "WhatsApp (wa.me)"          "https://wa.me/?text=Merhaba"             disari
dene "harita (maps.google)"      "https://maps.google.com/?q=39.9,32.8"     disari
dene "Twitter paylasim"          "https://twitter.com/intent/tweet?url=https%3A%2F%2F$ALAN" disari
dene "yeni sekme dis site"       "https://www.google.com/"                   disari _blank
dene "yeni sekme kendi sitesi"   "$SITE/iletisim/"                 ici _blank
dene "kendi sitesi"              "$SITE/"           ici

echo
[ $hata -eq 0 ] && echo "Tümü geçti" || echo "$hata kontrol BAŞARISIZ"
exit $hata
