@echo off
:: Vigia dos cadernos do TEC: liga o receptor (se ainda nao estiver ligado) e abre o TEC no Chrome.
:: A extensao "TEC: vigia dos cadernos" (scripts\concursos\extensao-tec) roda o resto sozinha.
title TEC - cadernos novos
cd /d "%~dp0..\.."

powershell -NoProfile -Command "try { Invoke-WebRequest -UseBasicParsing -TimeoutSec 2 http://127.0.0.1:8765/feitos | Out-Null; exit 0 } catch { exit 1 }"
if errorlevel 1 (
    echo Ligando o receptor do TEC numa janela minimizada...
    start "Receptor TEC" /min python -I scripts\concursos\receptor_tec.py --raiz storage\concursos\tec --importar
) else (
    echo O receptor do TEC ja estava ligado.
)

start "" chrome "https://www.tecconcursos.com.br/api/pastas-cadernos/5145567/subpastas/itens#vigia-tec"
echo O Chrome vai baixar os cadernos novos e importar no app. Acompanhe na aba "TEC: vigia".
timeout /t 4 >nul
