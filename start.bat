@echo off
rem Runs the website on this PC. Start MySQL in the XAMPP Control Panel first.
rem "-d extension=gd" turns on the PHP tool that photo uploads need.
cd /d "%~dp0"
if not exist "C:\xampp\php\php.exe" (
    echo PHP was not found in C:\xampp\php
    echo Install XAMPP, or change the path inside start.bat
    pause
    exit /b
)
echo HaplosPH is running at http://127.0.0.1:8090
echo Keep this window open. Press Ctrl + C to stop.
start "" http://127.0.0.1:8090
"C:\xampp\php\php.exe" -d extension=gd -S 127.0.0.1:8090 index.php
pause
