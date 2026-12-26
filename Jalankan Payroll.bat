@echo off
title Payroll RSS - jangan ditutup selama dipakai
set PHP=
for /d %%D in (C:\laragon\bin\php\php-8.3*) do set PHP=%%D\php.exe
if not exist "%PHP%" (
  echo PHP 8.3 tidak ditemukan di C:\laragon\bin\php
  pause
  exit /b 1
)
set MYSQL=C:\laragon\bin\mysql\mysql-8.4.3-winx64
netstat -ano | findstr /r /c:":3306 .*LISTENING" >nul
if not %errorlevel%==0 (
  echo Menyalakan database MySQL...
  powershell -NoProfile -Command "Start-Process -WindowStyle Hidden -FilePath '%MYSQL%\bin\mysqld.exe' -ArgumentList '--defaults-file=%MYSQL%\my.ini','--bind-address=127.0.0.1','--mysqlx=OFF'"
)
set COBA=0
:tunggu
"%MYSQL%\bin\mysqladmin.exe" -uroot -h127.0.0.1 --connect-timeout=2 ping >nul 2>&1
if %errorlevel%==0 goto siap
set /a COBA+=1
if %COBA% geq 60 (
  echo Database MySQL tidak mau menyala. Buka Laragon, tekan Start All, lalu jalankan file ini lagi.
  pause
  exit /b 1
)
ping -n 2 127.0.0.1 >nul
goto tunggu
:siap
netstat -ano | findstr /r /c:":8010 .*LISTENING" >nul
if %errorlevel%==0 (
  echo Payroll sudah berjalan. Membuka browser...
  start "" http://localhost:8010
  exit /b 0
)
cd /d "%~dp0public"
if not "%1"=="diam" start "" http://localhost:8010
echo.
echo   Payroll RSS berjalan di http://localhost:8010
echo   Jangan tutup jendela ini selama aplikasi dipakai.
echo   Untuk mematikan, tutup jendela ini.
echo.
"%PHP%" -d zend_extension=opcache -d opcache.enable=1 -d opcache.revalidate_freq=0 -d opcache.max_accelerated_files=20000 -S localhost:8010 "..\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php" 2>nul
