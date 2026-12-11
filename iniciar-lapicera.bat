@echo off
title Lapicera POS - Iniciar

REM Si algun dia mueves la carpeta del proyecto, cambia solo esta linea:
set "PROYECTO=C:\Users\PAULINA\Desktop\lapiz-dorado-pos"

echo Iniciando Lapicera POS...
echo.

REM PHP_CLI_SERVER_WORKERS: sin esto el backend atiende UNA sola peticion a
REM la vez (por eso con ~900 productos, en pantallas con muchas fotos, el
REM sistema se quedaba "pasmado" — se hacia fila con todo, incluido cobrar).
start "Lapicera - Backend" /D "%PROYECTO%\backend" cmd /k "set PHP_CLI_SERVER_WORKERS=4 && php artisan serve"
start "Lapicera - Frontend" /D "%PROYECTO%\frontend" cmd /k npm start
REM Recordatorios de citas un dia antes (notificaciones de la APP del cliente): revisa cada hora.
start "Lapicera - Recordatorios" /min /D "%PROYECTO%\backend" cmd /k "php artisan schedule:work"

echo Se abrieron tres ventanas (Backend, Frontend y Recordatorios) - dejalas abiertas mientras trabajas.
echo Cerrando cualquiera de esas dos ventanas apaga esa parte del sistema.
echo.
echo Esperando unos segundos para abrir el navegador...
timeout /t 8 /nobreak >nul

start "" "http://localhost:4200"

echo.
echo Listo. Esta ventana ya la puedes cerrar.
pause
