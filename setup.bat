@echo off
REM One-time setup: PHP + Node dependencies and the .env file.
cd /d "%~dp0"

where php >nul 2>nul || (echo [ERREUR] PHP est introuvable. Installez PHP 8.4 ^(ou Laravel Herd^) puis rouvrez ce terminal. & pause & exit /b 1)
where composer >nul 2>nul || (echo [ERREUR] Composer est introuvable. Installez-le depuis getcomposer.org. & pause & exit /b 1)
where npm >nul 2>nul || (echo [ERREUR] Node.js est introuvable. Installez Node 22 LTS depuis nodejs.org. & pause & exit /b 1)

if not exist .env (
  copy .env.example .env >nul
  echo .env cree.
)

call composer install || (echo [ERREUR] composer install a echoue. & pause & exit /b 1)
php artisan key:generate --force

cd frontend
call npm install || (echo [ERREUR] npm install a echoue. & pause & exit /b 1)
cd ..

echo.
echo =====================================================================
echo  Installation terminee.
echo  DERNIERE ETAPE : ouvrez le fichier .env et remplissez les lignes DB_
echo  (DB_HOST, DB_USERNAME, DB_PASSWORD) avec les valeurs de Supabase.
echo  Mettez aussi MAIL_MAILER=log pour lire les e-mails dans
echo  storage\logs\laravel.log
echo  Ensuite double-cliquez sur start.bat
echo =====================================================================
pause
