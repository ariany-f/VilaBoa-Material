@echo off
chcp 65001 > nul
echo ========================================================
echo        CATALOGO VB - CADASTRO DE MATERIAIS (HERMES)
echo ========================================================
echo Iniciando o servidor PHP embutido na porta 8010...
echo Acesse no navegador: http://localhost:8010
echo Pressione Ctrl+C para encerrar o servidor.
echo ========================================================

start http://localhost:8010
php -S 0.0.0.0:8010 -t backend/public backend/public/index.php
pause
