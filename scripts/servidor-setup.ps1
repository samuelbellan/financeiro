# Deixa o sistema acessível de fora com endereço FIXO (Tailscale Funnel) e subindo sozinho no login do Windows.
# Rodar UMA vez, em um PowerShell ABERTO COMO ADMINISTRADOR, na pasta do projeto:
#   powershell -ExecutionPolicy Bypass -File scripts\servidor-setup.ps1
#
# Pré-requisitos (feitos por você, uma vez):
#   1. Instalar o Tailscale:  winget install --id Tailscale.Tailscale
#   2. Entrar na conta:       tailscale up   (abre o navegador para login)
#
# O que este script faz:
#   - Cria a tarefa "Financeiro - Servidor", que sobe o servidor (scripts\servidor.bat) no login do usuário
#     (precisa da sessão do usuário: o G: do Google Drive só existe nela) e o reinicia se cair.
#   - Liga o Funnel apontando para o servidor e grava o endereço público em APP_PUBLIC_URL no .env.

param([int]$Porta = 0)

$ErrorActionPreference = "Stop"
$Projeto = Split-Path -Parent $PSScriptRoot
Set-Location $Projeto
$EnvFile = Join-Path $Projeto ".env"

$admin = ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
if (-not $admin) { throw "Abra o PowerShell como Administrador e rode de novo." }

if ($Porta -eq 0) {
    $linha = Select-String -Path $EnvFile -Pattern '^SERVER_PORT=(\d+)' | Select-Object -First 1
    $Porta = if ($linha) { [int]$linha.Matches[0].Groups[1].Value } else { 8000 }
}

$tailscale = "C:\Program Files\Tailscale\tailscale.exe"
if (-not (Test-Path $tailscale)) {
    throw "Tailscale não encontrado. Instale com:  winget install --id Tailscale.Tailscale  e depois rode:  tailscale up"
}

$ErrorActionPreference = "Continue"
$estado = & $tailscale status --json 2>&1 | Out-String
$ErrorActionPreference = "Stop"
if ($LASTEXITCODE -ne 0 -or $estado -notmatch '"BackendState":\s*"Running"') {
    throw "O Tailscale não está conectado. Rode:  tailscale up  (e faça login no navegador)."
}
$dns = (($estado | ConvertFrom-Json).Self.DNSName).TrimEnd('.')
if (-not $dns) { throw "Não consegui descobrir o nome deste PC no Tailscale (MagicDNS desligado?)." }
$UrlPublica = "https://$dns"

# --- 1. Servidor PHP como tarefa de login ------------------------------------------
# Roda como o usuário (não SYSTEM): os arquivos ficam no G: do Google Drive (DADOS_DIR),
# que só existe na sessão do usuário. Como SYSTEM, todo upload dava "Unable to create a directory".
$usuario = "$env:USERDOMAIN\$env:USERNAME"
$log = Join-Path $Projeto "storage\logs\servidor.log"
$argumentos = "/c `"`"$Projeto\scripts\servidor.bat`" >> `"$log`" 2>&1`""
# conhost --headless: sem janela. Rodando como o usuário a janela aparecia e, se fechada, derrubava o servidor
$acao = New-ScheduledTaskAction -Execute "conhost.exe" -Argument "--headless cmd.exe $argumentos" -WorkingDirectory $Projeto
$gatilho = New-ScheduledTaskTrigger -AtLogOn -User $usuario
$conta = New-ScheduledTaskPrincipal -UserId $usuario -LogonType Interactive -RunLevel Limited
$config = New-ScheduledTaskSettingsSet -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries `
    -ExecutionTimeLimit ([TimeSpan]::Zero) -RestartCount 999 -RestartInterval (New-TimeSpan -Minutes 1)

# Derruba o servidor antigo (a tarefa velha rodava como SYSTEM e segura a porta)
Stop-ScheduledTask -TaskName "Financeiro - Servidor" -ErrorAction SilentlyContinue
Get-NetTCPConnection -LocalPort $Porta -State Listen -ErrorAction SilentlyContinue |
    ForEach-Object { Stop-Process -Id $_.OwningProcess -Force -ErrorAction SilentlyContinue }
Get-CimInstance Win32_Process -Filter "name='php.exe'" |
    Where-Object { $_.CommandLine -match "artisan serve|resources[\\/]server\.php" } |
    ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }
Start-Sleep -Seconds 1

# Apaga e recria: com -Force a tarefa herdava as permissões da antiga (SYSTEM) e o usuário nem a enxergava
Unregister-ScheduledTask -TaskName "Financeiro - Servidor" -Confirm:$false -ErrorAction SilentlyContinue
Register-ScheduledTask -TaskName "Financeiro - Servidor" -Action $acao -Trigger $gatilho -Principal $conta -Settings $config -Force | Out-Null
Start-ScheduledTask -TaskName "Financeiro - Servidor"
Start-Sleep -Seconds 4
Write-Host "Servidor agendado no login de $usuario (porta $Porta)." -ForegroundColor Green

# --- 2. Funnel ------------------------------------------------------------------
# --bg: a configuração fica salva no serviço do Tailscale e volta sozinha após reiniciar.
# Sem capturar a saída: na primeira vez o Tailscale mostra um link para liberar o Funnel
# e FICA ESPERANDO até você liberar no navegador; depois segue sozinho.
Write-Host "Ligando o Funnel. Se aparecer um link abaixo, abra-o no navegador e libere o Funnel; o script continua sozinho." -ForegroundColor Cyan
$ErrorActionPreference = "Continue"
& $tailscale funnel --bg $Porta
$ErrorActionPreference = "Stop"
if ($LASTEXITCODE -ne 0) { throw "O Funnel não foi ligado (veja a mensagem acima)." }

$linhas = [System.Collections.Generic.List[string]](Get-Content $EnvFile -Encoding UTF8)
$idx = $linhas.FindIndex([Predicate[string]]{ param($l) $l -match '^APP_PUBLIC_URL=' })
if ($idx -ge 0) { $linhas[$idx] = "APP_PUBLIC_URL=$UrlPublica" } else { $linhas.Add("APP_PUBLIC_URL=$UrlPublica") }
[System.IO.File]::WriteAllLines($EnvFile, $linhas, (New-Object System.Text.UTF8Encoding($false)))
php artisan config:clear | Out-Null

Write-Host ""
Write-Host "Endereço público fixo: $UrlPublica" -ForegroundColor Cyan
Write-Host ""
Write-Host "Falta 1 passo seu no Google Cloud Console (APIs e serviços > Credenciais > seu cliente OAuth):" -ForegroundColor Yellow
Write-Host "  URIs de redirecionamento autorizados  ->  adicionar:  $UrlPublica/auth/google/callback"
Write-Host "  Origens JavaScript autorizadas        ->  adicionar:  $UrlPublica"
