# Agenda o lote noturno de comentários e trechos errados das questões (php artisan concursos:preparo-api):
# todo dia à 01:00, usa a cota dos modelos Lite do Gemini (todas as chaves) até acabar ou dar 07:00.
# Rodar UMA vez, na pasta do projeto:
#   powershell -ExecutionPolicy Bypass -File scripts\preparo-noturno-setup.ps1

$ErrorActionPreference = "Stop"
$Projeto = Split-Path -Parent $PSScriptRoot
Set-Location $Projeto

# conhost --headless: sem janela (fechar a janela mataria o lote no meio), igual ao backup.
$log = Join-Path $Projeto "storage\logs\preparo-api.log"
$acao = New-ScheduledTaskAction -Execute "conhost.exe" `
    -Argument "--headless cmd.exe /c php artisan concursos:preparo-api --ate=07:00 >> `"$log`" 2>&1" `
    -WorkingDirectory $Projeto
$gatilho = New-ScheduledTaskTrigger -Daily -At "01:00"
# StartWhenAvailable: se o PC estava desligado à 01:00, roda quando ligar (e para às 07:00 ou quando a cota acabar).
$config = New-ScheduledTaskSettingsSet -StartWhenAvailable -DontStopIfGoingOnBatteries -AllowStartIfOnBatteries `
    -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Hours 7)
Register-ScheduledTask -TaskName "Financeiro - Preparo Questoes" -Action $acao -Trigger $gatilho -Settings $config -Force | Out-Null
Write-Host "Lote noturno agendado para 01:00 (tarefa 'Financeiro - Preparo Questoes'). Log: $log" -ForegroundColor Green
