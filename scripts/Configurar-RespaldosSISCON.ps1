$ErrorActionPreference = 'Stop'

$apiBaseUrl = Read-Host 'URL base de la API SISCON (incluya /api)'
if ($apiBaseUrl -notmatch '^https://') {
    throw 'La URL debe usar HTTPS para proteger el token durante la transmisión.'
}
$secureToken = Read-Host 'Pegue el token emitido por siscon:issue-export-token' -AsSecureString
if ($secureToken.Length -eq 0) { throw 'El token no puede estar vacío.' }

$outputDirectory = Join-Path ([Environment]::GetFolderPath('MyDocuments')) 'SISCON\Respaldos diarios'
$tokenPath = Join-Path $PSScriptRoot 'respaldo-siscon.token'
$configPath = Join-Path $PSScriptRoot 'respaldo-siscon.config.json'
$taskName = 'SISCON - Respaldo diario de expedientes y pagos'

# DPAPI cifra el token para esta cuenta de Windows; ningún secreto queda escrito en claro.
ConvertFrom-SecureString $secureToken |
    Set-Content -LiteralPath $tokenPath -Encoding ASCII

[ordered]@{
    ApiBaseUrl = $apiBaseUrl.TrimEnd('/')
    OutputDirectory = $outputDirectory
    TokenPath = $tokenPath
} | ConvertTo-Json | Set-Content -LiteralPath $configPath -Encoding UTF8

$scriptPath = Join-Path $PSScriptRoot 'Descargar-RespaldosSISCON.ps1'
$powershell = Join-Path $PSHOME 'powershell.exe'
$action = New-ScheduledTaskAction -Execute $powershell -Argument "-NoProfile -NonInteractive -ExecutionPolicy Bypass -File `"$scriptPath`""
$trigger = New-ScheduledTaskTrigger -Daily -At ([datetime]::Today.AddHours(7).AddMinutes(30))
$settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -WakeToRun -ExecutionTimeLimit (New-TimeSpan -Minutes 30)
$principal = New-ScheduledTaskPrincipal -UserId "$env:USERDOMAIN\$env:USERNAME" -LogonType Interactive -RunLevel Limited
Register-ScheduledTask -TaskName $taskName -Action $action -Trigger $trigger -Settings $settings -Principal $principal -Description 'Descarga diaria de los Excel de expedientes y pagos docentes de SISCON.' -Force | Out-Null

Write-Host "Tarea diaria configurada para las 7:30 a. m."
Write-Host "Carpeta destino: $outputDirectory"
Write-Host 'Se guardan dos archivos Excel con la fecha del día.'
