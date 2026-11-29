#!/usr/bin/env bash
# Katlanabilir cihaz duman testi (Android emulator, Kasim 2026).
# On kosul: calisan bir katlanabilir AVD (or. pixel_9_pro_fold, API 36) ve derlenmis debug APK.
#   avdmanager create avd -n tv_fold16 -k "system-images;android-36;google_apis;x86_64" -d pixel_9_pro_fold
#   emulator -avd tv_fold16 -no-snapshot -gpu swiftshader_indirect &
#   (cd android && ./gradlew assembleDebug)
#   bash test/katlanabilir-emulator.sh [cikti-klasoru]
# Denetler: ic/dis ekranda onboarding ve site ekran goruntusu, katla/ac sirasinda sayfanin
# yeniden YUKLENMEMESI (Capacitor "Loading app at" tek kez), geri tusunun WebView gecmisinde
# geri gitmesi (uygulamadan cikmamasi), cokme olmamasi.
set -u
ADB="${ADB:-$LOCALAPPDATA/Android/Sdk/platform-tools/adb.exe}"
# Paket ve site app.config.json'dan (mobile/ klasöründe çalıştırın: cd mobile && bash test/...)
PKG="${PKG:-$(node -p "require('./app.config.json').appId")}"
SITE="${SITE:-$(node -p "require('./app.config.json').url.replace(/\/+$/, '')")}"
ALAN="${SITE#https://}"
OUT="${1:-test/cikti/katlanabilir}"
mkdir -p "$OUT"
APK="${APK:-android/app/build/outputs/apk/debug/app-debug.apk}"
hata=0
ok()   { echo "✓ $*"; }
fail() { echo "✗ $*"; hata=$((hata+1)); }

until [ "$("$ADB" shell getprop sys.boot_completed 2>/dev/null | tr -d '\r')" = "1" ]; do sleep 3; done
"$ADB" shell settings put system screen_off_timeout 1800000 >/dev/null
# Katlayinca kilit ekranina dusmesin (Pixel varsayilani: kaydirarak devam et)
"$ADB" shell settings put secure fold_lock_behavior_setting stay_awake_on_fold_key >/dev/null 2>&1
kilit_ac() { "$ADB" shell wm dismiss-keyguard >/dev/null 2>&1; "$ADB" shell input keyevent KEYCODE_WAKEUP; sleep 1; }
katla() { "$ADB" emu fold >/dev/null; sleep 5; kilit_ac; }
ac()    { "$ADB" emu unfold >/dev/null; sleep 5; kilit_ac; }
kilit_ac
SDK_VER=$("$ADB" shell getprop ro.build.version.sdk | tr -d '\r')
echo "Android API $SDK_VER"

# Ekran kimlikleri (0: ic/ana, 1: dis)
mapfile -t DISP < <("$ADB" shell dumpsys SurfaceFlinger --display-id | sed -n 's/^Display \([0-9]*\).*/\1/p')
cek() { # cek <ad> <ekran-indeksi>
  MSYS_NO_PATHCONV=1 "$ADB" shell screencap -d "${DISP[$2]}" -p /sdcard/tv.png
  MSYS_NO_PATHCONV=1 "$ADB" pull /sdcard/tv.png "$OUT/$1.png" >/dev/null
}
dugme_bas() { # resource-id ile dugmeye bas
  MSYS_NO_PATHCONV=1 "$ADB" shell uiautomator dump /sdcard/ui.xml >/dev/null 2>&1
  local b
  b=$(MSYS_NO_PATHCONV=1 "$ADB" shell cat /sdcard/ui.xml | tr '>' '\n' | grep "resource-id=\"$PKG:id/$1\"" | sed -n 's/.*bounds="\[\([0-9]*\),\([0-9]*\)\]\[\([0-9]*\),\([0-9]*\)\]".*/\1 \2 \3 \4/p' | head -1)
  [ -z "$b" ] && return 1
  set -- $b
  "$ADB" shell input tap $(( ($1+$3)/2 )) $(( ($2+$4)/2 ))
}
yuklemeler() { "$ADB" logcat -d | grep -c "Capacitor: Loading app at"; }
cokme() { "$ADB" logcat -d | grep -E "FATAL EXCEPTION|AndroidRuntime: Process: $PKG" | head -3; }

"$ADB" uninstall $PKG >/dev/null 2>&1
"$ADB" install "$APK" | grep -q Success && ok "APK kuruldu" || fail "APK kurulamadi"
"$ADB" shell pm grant $PKG android.permission.POST_NOTIFICATIONS 2>/dev/null
ac

# --- Onboarding: ic ekran (genis) ve dis ekran ---
"$ADB" logcat -c
"$ADB" shell am start -W -n $PKG/.OnboardingActivity >/dev/null; sleep 5
cek onboarding-ic 0
katla
cek onboarding-dis 1
ac
for _ in 1 2 3; do dugme_bas onboarding_next_button || true; sleep 2; done
sleep 18
top=$("$ADB" shell dumpsys activity activities | grep -m1 -E "topResumedActivity|ResumedActivity:")
echo "$top" | grep -q "$PKG/.MainActivity" && ok "onboarding bitince site acildi" || fail "onboarding sonrasi MainActivity yok: $top"
cek site-ic 0

# --- Katla / ac: sayfa yeniden yuklenmemeli ---
once=$(yuklemeler)
katla; sleep 10; cek site-dis 1   # yazilim GPU emulatorde yeniden yerlesim yavas
ac; sleep 10; cek site-ic-tekrar 0
sonra=$(yuklemeler)
[ "$sonra" = "$once" ] && ok "katla/ac sayfayi yeniden yuklemedi ($once yukleme)" || fail "katla/ac yeniden yukleme: $once -> $sonra"

# --- Geri tusu: WebView gecmisinde geri gitmeli ---
"$ADB" shell am start -n $PKG/.MainActivity -a android.intent.action.VIEW -d "$SITE/" >/dev/null; sleep 12
"$ADB" shell input keyevent KEYCODE_BACK; sleep 4
top=$("$ADB" shell dumpsys activity activities | grep -m1 -E "topResumedActivity|ResumedActivity:")
echo "$top" | grep -q "$PKG/.MainActivity" && ok "geri tusu uygulamayi kapatmadi (WebView gecmisi)" || fail "geri tusu uygulamadan cikti: $top"

c=$(cokme); [ -z "$c" ] && ok "cokme yok" || fail "cokme: $c"
echo "Ekran goruntuleri: $OUT"
[ $hata -eq 0 ] && echo "Tümü geçti" || echo "$hata kontrol BAŞARISIZ"
exit $hata
