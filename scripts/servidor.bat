@echo off
:: Sobe o servidor do sistema. Chamado pela tarefa "Financeiro - Servidor" (no login do usuario).
:: Roda como o usuario, e nao como SYSTEM: o G: do Google Drive (DADOS_DIR) so existe na sessao dele.
cd /d "%~dp0.."

set PORT=8000
for /f "tokens=1,2 delims==" %%a in ('findstr /r "^SERVER_PORT=" .env') do set PORT=%%b
set PORT=%PORT: =%

:: Espera o Google Drive montar o G: (ate ~5 min); sem ele uploads e anexos falham
set TENTATIVAS=0
:esperar_drive
if exist "G:\Meu Drive\financeiro\app" goto drive_ok
set /a TENTATIVAS+=1
if %TENTATIVAS% GEQ 60 (
    echo [%date% %time%] AVISO: G:\Meu Drive nao montou; subindo mesmo assim.
    goto drive_ok
)
timeout /t 5 /nobreak >nul
goto esperar_drive
:drive_ok

:: Ja tem servidor nessa porta? Nao sobe outro (o Windows deixa dois escutarem e divide os pedidos)
netstat -ano | findstr /r /c:"TCP.*:%PORT% .*LISTENING" >nul
if not errorlevel 1 (
    echo [%date% %time%] Porta %PORT% ja em uso; nada a fazer.
    exit /b 0
)

echo [%date% %time%] Iniciando servidor na porta %PORT%
set PHP_CLI_SERVER_WORKERS=8
php -d upload_max_filesize=128M -d post_max_size=128M -d memory_limit=512M -d max_execution_time=0 artisan serve --host=0.0.0.0 --port=%PORT%
