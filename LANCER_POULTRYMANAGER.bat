@echo off
setlocal EnableExtensions
title PoultryManager - Lanceur
cd /d "%~dp0"
set "ROOT=%~dp0"
set "DJ=%ROOT%crypto_service"
set "BE=%ROOT%backend-app"
set "FE=%ROOT%frontend"

rem ====== REGLAGE : 1 = ouvrir aussi depuis un telephone du meme Wi-Fi, 0 = ce PC seulement ======
set "PHONE_MODE=1"

echo ==========================================
echo    PoultryManager - demarrage en un clic
echo ==========================================
echo.

rem ---- 0. Dossiers et outils ----
for %%D in (frontend backend-app crypto_service) do (
  if not exist "%ROOT%%%D\" (
    echo [ERREUR] Dossier introuvable : %%D
    echo Placez ce fichier dans le dossier qui contient frontend, backend-app et crypto_service.
    goto :fail
  )
)
where php >nul 2>&1
if errorlevel 1 (
  echo [ERREUR] PHP est introuvable. Installez PHP 8.4 ou ajoutez-le au PATH.
  goto :fail
)
where node >nul 2>&1
if errorlevel 1 (
  echo [ERREUR] Node.js est introuvable. Installez-le depuis nodejs.org
  goto :fail
)
set "PYEXE="
where py >nul 2>&1
if not errorlevel 1 set "PYEXE=py -3"
if not defined PYEXE (
  where python >nul 2>&1
  if not errorlevel 1 set "PYEXE=python"
)
if not defined PYEXE (
  echo [ERREUR] Python est introuvable. Installez-le depuis python.org
  goto :fail
)

rem ---- 1. Django : environnement, dependances, cles ----
set "VPY=%DJ%\.venv\Scripts\python.exe"
if not exist "%VPY%" (
  echo [1/5] Creation de l'environnement Python...
  %PYEXE% -m venv "%DJ%\.venv"
  if errorlevel 1 goto :fail
)
"%VPY%" -c "import django, cryptography, sklearn, pandas, numpy, joblib" >nul 2>&1
if errorlevel 1 (
  echo [1/5] Installation des dependances Python - premiere fois, quelques minutes...
  "%VPY%" -m pip install -r "%DJ%\requirements.txt"
  if errorlevel 1 goto :fail
)
if not exist "%DJ%\.env" (
  echo [1/5] Creation des cles de securite...
  "%VPY%" "%DJ%\manage.py" init_env
  if errorlevel 1 goto :fail
)

rem ---- 2. Laravel : .env, dependances, base de donnees ----
if not exist "%BE%\.env" (
  copy "%BE%\.env.example" "%BE%\.env" >nul
  pushd "%BE%"
  php artisan key:generate --force
  popd
)
if not exist "%BE%\vendor\autoload.php" (
  echo [2/5] Installation des dependances PHP...
  where composer >nul 2>&1
  if errorlevel 1 (
    echo [ERREUR] Composer est introuvable. Installez-le depuis getcomposer.org
    goto :fail
  )
  pushd "%BE%"
  call composer install
  popd
)
"%VPY%" "%DJ%\manage.py" sync_laravel_env "%BE%\.env"

echo [2/5] Mise a jour de la base de donnees...
pushd "%BE%"
php artisan migrate --force
if errorlevel 1 (
  popd
  echo.
  echo [ERREUR] La base de donnees ne repond pas.
  echo Demarrez MySQL - XAMPP, WAMP ou Laragon - puis relancez ce fichier.
  goto :fail
)
if exist "storage\.demo_choice" goto :seeded
choice /c ON /t 10 /d N /m "Charger les donnees de demonstration - O pour oui, N pour non, defaut N dans 10 s"
if errorlevel 2 goto :noseed
php artisan db:seed --force
:noseed
echo fait> "storage\.demo_choice"
:seeded
popd

rem ---- 3. Modele ML ----
if not exist "%DJ%\ml_api\models\mortality_model.joblib" (
  echo [3/5] Entrainement du modele d'analyse - quelques secondes...
  pushd "%DJ%"
  "%VPY%" manage.py train_mortality_model
  popd
)

rem ---- 4. Dependances du front ----
if not exist "%FE%\node_modules\vite" (
  echo [4/5] Installation des dependances du front - premiere fois...
  pushd "%FE%"
  call npm install
  popd
)

rem ---- 5. Lancement des services ----
echo [5/5] Lancement des services...
set "HOST=127.0.0.1"
if "%PHONE_MODE%"=="1" set "HOST=0.0.0.0"

call :inuse 8001
if "%BUSY%"=="1" (echo  - Django : deja lance) else (start "PoultryManager - Django 8001" /d "%DJ%" cmd /k ""%VPY%" manage.py runserver 127.0.0.1:8001")
call :inuse 8000
if "%BUSY%"=="1" (echo  - Laravel : deja lance) else (start "PoultryManager - Laravel 8000" /d "%BE%" cmd /k php artisan serve --host=%HOST% --port=8000)
start "PoultryManager - File d'attente" /d "%BE%" cmd /k php artisan queue:work --tries=1
call :inuse 5173
if "%BUSY%"=="1" (echo  - Front : deja lance) else (start "PoultryManager - Front 5173" /d "%FE%" cmd /k npm run dev)

rem ---- Attente de Django puis chiffrement des anciennes donnees ----
set /a N=0
:waitdj
curl -s -o nul http://127.0.0.1:8001/health/
if not errorlevel 1 goto :djok
set /a N+=1
if %N% geq 40 goto :djslow
timeout /t 1 /nobreak >nul
goto :waitdj
:djok
pushd "%BE%"
php artisan crypto:encrypt-existing >nul 2>&1
popd
goto :waitfront
:djslow
echo [ATTENTION] Django met du temps a repondre : regardez sa fenetre pour voir l'erreur.

rem ---- Attente du front puis ouverture du navigateur ----
:waitfront
set /a N=0
:loopfront
call :inuse 5173
if "%BUSY%"=="1" goto :openbrowser
set /a N+=1
if %N% geq 40 goto :openbrowser
timeout /t 1 /nobreak >nul
goto :loopfront
:openbrowser
start "" http://localhost:5173

set "IP="
for /f "tokens=2 delims=:" %%a in ('ipconfig ^| findstr /c:"IPv4"') do if not defined IP set "IP=%%a"
if defined IP set "IP=%IP: =%"

echo.
echo ==========================================
echo    PoultryManager est lance
echo ==========================================
echo  Sur ce PC       : http://localhost:5173
if "%PHONE_MODE%"=="1" if defined IP echo  Sur le telephone: http://%IP%:5173   - meme Wi-Fi
echo.
echo  Comptes de demo : admin@aviculture-ivato.test / ChangeMe123!
echo  Pour tout arreter : ARRETER_POULTRYMANAGER.bat
echo.
echo  Cette fenetre peut etre fermee.
pause
exit /b 0

:inuse
set "BUSY=0"
netstat -ano | findstr /R /C:":%~1 .*LISTENING" >nul
if not errorlevel 1 set "BUSY=1"
exit /b 0

:fail
echo.
echo Le demarrage s'est arrete. Corrigez le probleme indique ci-dessus puis relancez.
pause
exit /b 1
