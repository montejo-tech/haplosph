@echo off
REM Starts HaplosPH locally. Start MySQL in XAMPP first.
cd /d "%~dp0"
echo HaplosPH running at http://127.0.0.1:8090  (Ctrl+C to stop)
start "" http://127.0.0.1:8090
php -S 127.0.0.1:8090 -t php/public php/router.php
