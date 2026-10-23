$ErrorActionPreference = 'Stop'

$configPath = Join-Path $PSScriptRoot 'respaldo-siscon.config.json'
if (-not (Test-Path -LiteralPath $configPath)) {
    throw 'Falta la configuración. Ejecute Configurar-RespaldosSISCON.ps1 primero.'
}

$config = Get-Content -LiteralPath $configPath -Raw | ConvertFrom-Json
$encryptedToken = (Get-Content -LiteralPath $config.TokenPath -Raw).Trim()
$secureToken = ConvertTo-SecureString -String $encryptedToken
$bstr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secureToken)
try {
    $token = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($bstr)
} finally {
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr)
}

$date = Get-Date -Format 'yyyy-MM-dd'
$headers = @{ Authorization = "Bearer $token"; Accept = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }
$downloads = @(
    @{ Path = '/respaldos-diarios/expedientes.xlsx'; Name = "expedientes_$date.xlsx" },
    @{ Path = '/respaldos-diarios/pagos-docentes.xlsx'; Name = "pagos_docentes_$date.xlsx" }
)

New-Item -ItemType Directory -Path $config.OutputDirectory -Force | Out-Null
foreach ($download in $downloads) {
    $destination = Join-Path $config.OutputDirectory $download.Name
    $temporary = "$destination.partial"
    try {
        Invoke-WebRequest -Uri ($config.ApiBaseUrl.TrimEnd('/') + $download.Path) -Headers $headers -OutFile $temporary -UseBasicParsing
        if (-not (Test-Path -LiteralPath $temporary) -or (Get-Item -LiteralPath $temporary).Length -lt 100) {
            throw 'La respuesta descargada está vacía o incompleta.'
        }
        Move-Item -LiteralPath $temporary -Destination $destination -Force
    } catch {
        Remove-Item -LiteralPath $temporary -Force -ErrorAction SilentlyContinue
        throw "Falló la descarga de $($download.Name): $($_.Exception.Message)"
    }
}
