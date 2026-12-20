@echo off
chcp 65001 > nul
echo Запуск сервера табло соревнований по плаванию...
echo Пульт управления: http://localhost:8080
echo Ссылка для OBS Studio: http://localhost:8080/?obs=1
echo.
echo Для остановки закройте это окно или нажмите Ctrl+C
start http://localhost:8080
php -S 0.0.0.0:8080
pause
