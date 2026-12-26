@echo off
title Buat paket hosting Payroll RSS
set PHP=
for /d %%D in (C:\laragon\bin\php\php-8.3*) do set PHP=%%D\php.exe
if not exist "%PHP%" (
  echo PHP 8.3 tidak ditemukan di C:\laragon\bin\php
  pause
  exit /b 1
)
cd /d "%~dp0"
"%PHP%" hosting\paket.php
if not "%1"=="diam" pause
