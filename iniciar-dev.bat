@echo off
chcp 65001 > nul
echo ========================================================
echo   CATALOGO VB (MODO DESENVOLVIMENTO)
echo ========================================================
echo Iniciando Backend PHP (porta 8010) e Frontend Vite (porta 5180)...
echo.

if not exist "frontend\node_modules" (
  echo Instalando dependencias do frontend...
  cd frontend && call npm install && cd ..
)

start "Catalogo VB - API PHP" cmd /k "php -S 127.0.0.1:8010 -t backend/public backend/public/index.php"
start "Catalogo VB - Vite" cmd /k "cd frontend && npm run dev"

echo Aguarde 3 segundos para abrir o navegador...
timeout /t 3 /nobreak > nul
start http://localhost:5180
