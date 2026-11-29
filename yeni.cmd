@echo off
rem Yeni proje sihirbazi: uygulamanin nerede calisacagini ve turunu sorar, sonra kurar (kodmob-frontend/scripts/yeni.mjs).
cd /d "%~dp0kodmob-frontend"
node scripts\yeni.mjs %*
if errorlevel 1 pause
