@echo off
rem Yeni proje sihirbazi: uygulamanin nerede calisacagini ve turunu sorar, sonra kurar (kodmob-frontend/scripts/new.mjs).
cd /d "%~dp0kodmob-frontend"
node scripts\new.mjs %*
if errorlevel 1 pause
