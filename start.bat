@echo off
REM Starts the Laravel API (port 8000) and the React app (port 5173), then opens the browser.
cd /d "%~dp0"

start "API Laravel" cmd /k "php artisan serve --host=127.0.0.1 --port=8000"
start "React (Vite)" cmd /k "cd frontend && npm run dev"

timeout /t 6 >nul
start http://localhost:5173
