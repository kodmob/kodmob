#!/usr/bin/env bash
# Push bildirimi duman testi (Android emulator, Kasim 2026).
# google-services.json OLMADAN da guvenli calismali; varsa getToken gercek token dondurur.
# On kosul: calisan AVD (or. tv_fold16, API 36) + derlenmis debug APK + node (test/cdp.mjs).
#   emulator -avd tv_fold16 -no-snapshot -gpu swiftshader_indirect &
#   (cd android && ./gradlew assembleDebug)
#   bash test/push-emulator.sh
# Denetler: acilista bildirim izni ISTENMEMESI, cokme olmamasi, izin penceresinin eklentiyle
# acilmasi, getToken'in (Firebase yoksa) cokmeden reddedilmesi, bildirime dokunma intent'inin
# (BILDIRIM_AC, sunucunun FCM click_action'i) MainActivity'yi acip veriyi sayfaya iletmesi
# (uygulama acikken ve soguk baslangicta).
set -u
ADB="${ADB:-$LOCALAPPDATA/Android/Sdk/platform-tools/adb.exe}"
# Paket ve site app.config.json'dan (mobile/ klasöründe çalıştırın: cd mobile && bash test/...)
PKG="${PKG:-$(node -p "require('./app.config.json').appId")}"
SITE="${SITE:-$(node -p "require('./app.config.json').url.replace(/\/+$/, '')")}"
ALAN="${SITE#https://}"
APK="android/app/build/outputs/apk/debug/app-debug.apk"
hata=0
ok()   { echo "✓ $*"; }
fail() { echo "✗ $*"; hata=$((hata+1)); }
js()   { node test/cdp.mjs "$1"; }
cokme() { "$ADB" logcat -d | grep -E "FATAL EXCEPTION|AndroidRuntime: Process: $PKG" | head -3; }
odak() { "$ADB" shell dumpsys window | grep -m1 -E "mCurrentFocus" | tr -d '\r'; }
cdp_bagla() {
  local pid
  for _ in $(seq 1 20); do pid=$("$ADB" shell pidof $PKG | tr -d '\r'); [ -n "$pid" ] && break; sleep 1; done
  "$ADB" forward --remove-all >/dev/null 2>&1
  "$ADB" forward tcp:9333 "localabstract:webview_devtools_remote_$pid" >/dev/null
  for _ in $(seq 1 30); do [ "$(js 'document.readyState' 2>/dev/null)" = '"complete"' ] && return 0; sleep 1; done
  return 1
}
dugme_bas_id() { # tam resource-id ile dugmeye bas
  MSYS_NO_PATHCONV=1 "$ADB" shell uiautomator dump /sdcard/ui.xml >/dev/null 2>&1
  local b
  b=$(MSYS_NO_PATHCONV=1 "$ADB" shell cat /sdcard/ui.xml | tr '>' '\n' | grep "resource-id=\"$1\"" | sed -n 's/.*bounds="\[\([0-9]*\),\([0-9]*\)\]\[\([0-9]*\),\([0-9]*\)\]".*/\1 \2 \3 \4/p' | head -1)
  [ -z "$b" ] && return 1
  set -- $b
  "$ADB" shell input tap $(( ($1+$3)/2 )) $(( ($2+$4)/2 ))
}

until [ "$("$ADB" shell getprop sys.boot_completed 2>/dev/null | tr -d '\r')" = "1" ]; do sleep 3; done
"$ADB" shell wm dismiss-keyguard >/dev/null 2>&1; "$ADB" shell input keyevent KEYCODE_WAKEUP
# Yavas emulator acilisinda System UI "yanit vermiyor" penceresi testleri bozmasin
anr_kapat() {
  for _ in 1 2 3; do
    odak | grep -q "Application Not Responding" || return 0
    dugme_bas_id "android:id/aerr_wait" || "$ADB" shell input keyevent KEYCODE_BACK
    sleep 2
  done
}
anr_kapat
echo "Android API $("$ADB" shell getprop ro.build.version.sdk | tr -d '\r')"

"$ADB" uninstall $PKG >/dev/null 2>&1
"$ADB" install "$APK" | grep -q Success && ok "APK kuruldu" || fail "APK kurulamadi"
"$ADB" logcat -c

# --- Acilis: izin penceresi cikmamali ---
"$ADB" shell am start -W -n $PKG/.MainActivity >/dev/null
cdp_bagla && ok "site yuklendi (CDP)" || fail "site yuklenemedi"
sleep 3
odak | grep -qi permissioncontroller && fail "acilista bildirim izni penceresi cikti" || ok "acilista izin penceresi yok"
[ "$(js 'typeof Capacitor.Plugins.FirebaseMessaging')" = '"object"' ] && ok "FirebaseMessaging eklentisi sayfada" || fail "eklenti sayfada yok"
izin=$(js 'Capacitor.Plugins.FirebaseMessaging.checkPermissions().then(r => r.receive)')
[ "$izin" = '"prompt"' ] && ok "izin durumu: prompt" || fail "izin durumu beklenmedik: $izin"

# --- Izin istegi: sistem penceresi -> Izin ver ---
anr_kapat
js 'window.__izin = "bekliyor"; Capacitor.Plugins.FirebaseMessaging.requestPermissions().then(r => window.__izin = r.receive); 1' >/dev/null
sleep 3
# Katlanabilir AVD'de mCurrentFocus bos donebiliyor: pencereyi ekrandaki "Izin ver" dugmesinden tani.
izin_penceresi() { odak | grep -qi permissioncontroller && return 0; MSYS_NO_PATHCONV=1 "$ADB" shell uiautomator dump /sdcard/ui.xml >/dev/null 2>&1; MSYS_NO_PATHCONV=1 "$ADB" shell cat /sdcard/ui.xml | grep -q 'permission_allow_button'; }
izin_penceresi && ok "requestPermissions sistem penceresini acti" || fail "izin penceresi acilmadi ($(odak))"
dugme_bas_id "com.android.permissioncontroller:id/permission_allow_button" || fail "Izin ver dugmesi bulunamadi"
sleep 2
[ "$(js 'window.__izin')" = '"granted"' ] && ok "izin verildi -> granted" || fail "izin sonucu: $(js 'window.__izin')"

# --- getToken ---
tok=$(js 'Capacitor.Plugins.FirebaseMessaging.getToken().then(r => "token:" + (r.token || "").length).catch(e => "hata:" + e.message)')
if [ -f android/app/google-services.json ]; then
  echo "$tok" | grep -q '"token:[1-9]' && ok "getToken gercek token dondurdu ($tok)" || fail "getToken: $tok"
else
  echo "$tok" | grep -q '"hata:' && ok "google-services.json yok: getToken cokmeden reddedildi ($tok)" || fail "getToken beklenmedik: $tok"
fi
sleep 1
[ -z "$(cokme)" ] && ok "cokme yok" || fail "COKME: $(cokme)"

# --- Bildirime dokunma (uygulama acikken) ---
js 'window.__dokunma = []; Capacitor.Plugins.FirebaseMessaging.addListener("notificationActionPerformed", e => window.__dokunma.push(e)); 1' >/dev/null
MSYS_NO_PATHCONV=1 "$ADB" shell am start -a $PKG.BILDIRIM_AC --es google.message_id test-1 --es url /sss --es nid 42 --es type new_message >/dev/null
sleep 3
sonuc=$(js 'JSON.stringify(window.__dokunma.map(e => e.notification.data))')
echo "$sonuc" | grep -q 'sss' && echo "$sonuc" | grep -q '42' && ok "acikken dokunma: veri sayfaya ulasti" || fail "acikken dokunma: $sonuc"

# --- Bildirime dokunma (soguk baslangic) ---
"$ADB" shell am force-stop $PKG
MSYS_NO_PATHCONV=1 "$ADB" shell am start -W -a $PKG.BILDIRIM_AC --es google.message_id test-2 --es url /pazaryeri --es nid 43 >/dev/null
cdp_bagla || fail "soguk baslangicta site yuklenemedi"
anr_kapat
odak | grep -q "$PKG/$PKG.MainActivity\|$PKG/.MainActivity" && ok "soguk baslangic: dogrudan MainActivity acildi (onboarding atlandi)" || fail "odak: $(odak)"
# Olay retain edilir; dinleyici sonradan eklense de teslim edilir
sonuc=$(js 'new Promise(r => { Capacitor.Plugins.FirebaseMessaging.addListener("notificationActionPerformed", e => r(JSON.stringify(e.notification.data))); setTimeout(() => r("gelmedi"), 4000); })')
echo "$sonuc" | grep -q 'pazaryeri' && ok "soguk baslangic: veri gec eklenen dinleyiciye ulasti" || fail "soguk baslangic: $sonuc"
[ -z "$(cokme)" ] && ok "cokme yok" || fail "COKME: $(cokme)"

echo
[ $hata -eq 0 ] && echo "Tumu gecti" || echo "$hata kontrol BASARISIZ"
exit $hata
