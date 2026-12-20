#!/bin/bash
cd "$(dirname "$0")"
IP=$(ipconfig getifaddr en0 2>/dev/null || hostname -I | awk '{print $1}')
echo "=================================================="
echo "🏊 Табло соревнований по плаванию запущено!"
echo "Пульт управления (ПК): http://localhost:8080"
echo "Пульт по Wi-Fi (телефон/планшет): http://$IP:8080"
echo "Ссылка для OBS Studio: http://localhost:8080/?obs=1"
echo "=================================================="
open "http://localhost:8080" 2>/dev/null || xdg-open "http://localhost:8080" 2>/dev/null &
php -S 0.0.0.0:8080
