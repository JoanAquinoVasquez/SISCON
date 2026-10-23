# Respaldos diarios de SISCON

La tarea descarga los Excel actuales del servidor (con el mismo formato de las exportaciones de SISCON) todos los días a las 7:30 a. m. Los guarda en `Documentos\SISCON\Respaldos diarios` con la fecha del día.

## Preparación del servidor

1. Desplegar la versión del backend que contiene `respaldos-diarios` y `siscon:issue-export-token`.
2. En el servidor, ejecutar `php artisan siscon:issue-export-token correo-del-administrador`. Debe ser una cuenta administradora activa. El comando muestra un token una sola vez, con permiso exclusivo `exports:download` y vencimiento al año.
3. Mantener el token fuera del repositorio, correo y mensajería. Si se expone, revocarlo desde la tabla `personal_access_tokens` por el nombre `respaldo-diario-windows` y emitir otro.

## Configuración de Windows

Desde PowerShell, en esta carpeta, ejecutar:

```powershell
powershell -ExecutionPolicy Bypass -File .\Configurar-RespaldosSISCON.ps1
```

Ingresar la URL HTTPS de la API terminada en `/api` y pegar el token cuando se solicite (el campo no muestra los caracteres). Windows cifra el token con DPAPI para la cuenta actual. La tarea se registra a las 7:30 a. m.; Windows debe tener la sesión de esa cuenta iniciada y disponer de internet. Si el equipo estaba dormido, Windows intentará ejecutar la tarea al reactivarse.

Para descargar manualmente, ejecutar `Descargar-RespaldosSISCON.ps1`. Para quitar la tarea, ejecutar:

```powershell
Unregister-ScheduledTask -TaskName 'SISCON - Respaldo diario de expedientes y pagos' -Confirm:$false
```
