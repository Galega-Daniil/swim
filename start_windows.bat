@echo off
chcp 65001 > nul
title Табло Плавание — Автоустановка и запуск (Nginx + PHP)

set "ROOT_DIR=%~dp0"
set "SRV_DIR=%ROOT_DIR%.server"
set "PHP_DIR=%SRV_DIR%\php"
set "NGX_DIR=%SRV_DIR%\nginx"

if not exist "%SRV_DIR%" mkdir "%SRV_DIR%"

:: 1. Скачивание и настройка портативного PHP
if not exist "%PHP_DIR%\php-cgi.exe" (
    echo [1/4] Скачивание портативного PHP для Windows...
    mkdir "%PHP_DIR%"
    powershell -NoProfile -ExecutionPolicy Bypass -Command ^
        "$ProgressPreference = 'SilentlyContinue'; " ^
        "$html = Invoke-WebRequest -Uri 'https://php.net' -UseBasicParsing; " ^
        "$zip = ($html.Links | Where-Object { $_.href -match 'php-8\.[234]\.\d+-nts-Win32-vs16-x64\.zip$' } | Select-Object -Last 1).href; " ^
        "if (-not $zip) { $zip = '/downloads/releases/php-8.3.14-nts-Win32-vs16-x64.zip' }; " ^
        "Invoke-WebRequest -Uri ('https://php.net' + $zip) -OutFile '%SRV_DIR%\php.zip'; " ^
        "Expand-Archive -Path '%SRV_DIR%\php.zip' -DestinationPath '%PHP_DIR%' -Force; " ^
        "Remove-Item '%SRV_DIR%\php.zip' -Force"
    copy /Y "%PHP_DIR%\php.ini-production" "%PHP_DIR%\php.ini" > nul
    echo extension_dir = "ext" >> "%PHP_DIR%\php.ini"
    echo extension=mbstring >> "%PHP_DIR%\php.ini"
    echo extension=fileinfo >> "%PHP_DIR%\php.ini"
    echo upload_max_filesize = 50M >> "%PHP_DIR%\php.ini"
    echo post_max_size = 50M >> "%PHP_DIR%\php.ini"
)

:: 2. Скачивание и настройка портативного Nginx
if not exist "%NGX_DIR%\nginx.exe" (
    echo [2/4] Скачивание Nginx для Windows...
    powershell -NoProfile -ExecutionPolicy Bypass -Command ^
        "$ProgressPreference = 'SilentlyContinue'; " ^
        "Invoke-WebRequest -Uri 'https://nginx.org' -OutFile '%SRV_DIR%\nginx.zip'; " ^
        "Expand-Archive -Path '%SRV_DIR%\nginx.zip' -DestinationPath '%SRV_DIR%' -Force; " ^
        "Move-Item -Path '%SRV_DIR%\nginx-1.26.2' -Destination '%NGX_DIR%' -Force; " ^
        "Remove-Item '%SRV_DIR%\nginx.zip' -Force"
)

:: 3. Генерация конфигурации nginx.conf под текущую папку
echo [3/4] Настройка конфигурации Nginx + PHP...
set "WEB_ROOT=%ROOT_DIR:\=/%"
if "%WEB_ROOT:~-1%"=="/" set "WEB_ROOT=%WEB_ROOT:~0,-1%"

(
echo worker_processes 1;
echo events { worker_connections 1024; }
echo http {
echo     include       mime.types;
echo     default_type  application/octet-stream;
echo     sendfile      on;
echo     client_max_body_size 50M;
echo     server {
echo         listen 8080;
echo         server_name localhost;
echo         root "%WEB_ROOT%";
echo         index index.html index.php;
echo         location / { try_files $uri $uri/ =404; }
echo         location ~ \.php$ {
echo             fastcgi_pass 127.0.0.1:9000;
echo             fastcgi_index index.php;
echo             fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
echo             include fastcgi_params;
echo         }
echo     }
echo }
) > "%NGX_DIR%\conf\nginx.conf"

:: 4. Запуск PHP-CGI и Nginx в фоновом режиме
echo [4/4] Запуск серверов...
taskkill /F /IM nginx.exe > nul 2>&1
taskkill /F /IM php-cgi.exe > nul 2>&1

start "" /B "%PHP_DIR%\php-cgi.exe" -b 127.0.0.1:9000
timeout /t 1 /nobreak > nul
pushd "%NGX_DIR%"
start "" /B "%NGX_DIR%\nginx.exe"
popd

echo.
echo ========================================================
echo   ТАБЛО ЗАПУЩЕНО!
echo   Пульт судьи:        http://localhost:8080
echo   Версия для OBS:     http://localhost:8080/?obs=1
echo   Версия для Экрана:  http://localhost:8080/?screen=1
echo ========================================================
start http://localhost:8080
echo Нажмите любую клавишу, чтобы ОСТАНОВИТЬ сервер...
pause > nul
taskkill /F /IM nginx.exe > nul 2>&1
taskkill /F /IM php-cgi.exe > nul 2>&1
