<?php

namespace App\Services;

use Revolution\Google\Sheets\Facades\Sheets;
use Illuminate\Support\Facades\Log;

class GoogleSheetsService
{
    public function appendExpediente(array $data)
    {
        $this->appendData('2026-EXP-SISCON', $data);
    }

    public function updateExpediente(array $data, $expedienteId)
    {
        $this->updateDataExpediente('2026-EXP-SISCON', $data, $expedienteId);
    }

    public function appendPagoDocente(\App\Models\PagoDocente $pago)
    {
        // Cargar relaciones si no están cargadas
        $pago->loadMissing(['docente', 'curso.semestres.programa.facultad', 'curso.semestres.programa.grado', 'programa.facultad', 'programa.grado']);

        $data = $this->formatPagoDocenteData($pago);
        $sheetId = env('GOOGLE_SHEETS_PAGOS_ID');

        if (!$sheetId) {
            Log::warning('GOOGLE_SHEETS_PAGOS_ID no está configurado en el .env');
            return;
        }

        $sheetName = $this->resolveSheetName($pago);
        $this->appendData($sheetName, $data, $sheetId);
    }

    public function updatePagoDocente(\App\Models\PagoDocente $pago)
    {
        // Cargar relaciones si no están cargadas
        $pago->loadMissing(['docente', 'curso.semestres.programa.facultad', 'curso.semestres.programa.grado', 'programa.facultad', 'programa.grado']);

        $data = $this->formatPagoDocenteData($pago);
        $sheetId = env('GOOGLE_SHEETS_PAGOS_ID');

        if (!$sheetId) {
            Log::warning('GOOGLE_SHEETS_PAGOS_ID no está configurado en el .env');
            return;
        }

        $sheetName = $this->resolveSheetName($pago);
        $this->updateData($sheetName, $data, $pago->id, $sheetId);
    }

    public function resolveSheetName(\App\Models\PagoDocente $pago): string
    {
        $tipo = strtolower($pago->docente->tipo_docente ?? '');
        $esFE = str_contains($pago->facultad_nombre ?? '', 'Enfermería');

        if (str_contains($tipo, 'interno')) {
            return $esFE ? 'INTERNOS FE' : 'INTERNOS';
        }

        if (str_contains($tipo, 'externo')) {
            return $esFE ? 'EXTERNOS FE' : 'EXTERNOS';
        }

        return '2026-PAGOS DOCENTES-SISCON'; // fallback
    }

    private function formatPagoDocenteData(\App\Models\PagoDocente $pago): array
    {
        $programa = $pago->programa;
        if (!$programa && $pago->curso) {
            $semestre = $pago->curso->semestres->first(function ($s) use ($pago) {
                return $s->programa && $s->programa->periodo === $pago->periodo;
            });
            $programa = $semestre ? $semestre->programa : ($pago->curso->semestres->first()->programa ?? null);
        }
        $programaNombre = $programa ? "{$programa->grado->nombre} en {$programa->nombre}" : '';
        $mesPago = '';
        $docenteNombre = $pago->docente
            ? ($pago->docente->titulo_profesional ? $pago->docente->titulo_profesional . ' ' : '') .
            "{$pago->docente->nombres} {$pago->docente->apellido_paterno} {$pago->docente->apellido_materno}"
            : '';

        $tipoDocente = $pago->docente->tipo_docente ?? '';
        if ($pago->periodo) {
            $tipoDocente .= ' (' . $pago->periodo . ')';
        }

        if ($pago->fecha_constancia_pago) {
            $meses = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
            $mesIndex = date('n', strtotime($pago->fecha_constancia_pago)) - 1;
            $mesPago = $meses[$mesIndex] ?? '';
        }

        $notaPago = collect([$pago->nota_pago, $pago->nota_pago_2, $pago->nota_pago_3])
            ->filter()
            ->implode("\n");

        $fechas = $this->formatFechasEnsenanza($pago->fechas_ensenanza);

        $fechaRecibo = $pago->fecha_recibo_honorario
            ? date('d-m-Y', strtotime($pago->fecha_recibo_honorario))
            : '';

        $expedienteNumero = $pago->numero_exp_siaf ?? '';

        $esFE = str_contains($pago->facultad_nombre ?? '', 'Enfermería') || ($programa->facultad->codigo ?? '') === 'FE';

        $data = [
            $pago->id,
            strtoupper($pago->estado), // 2. ESTADO DE PAGO
            $mesPago ? $mesPago : '', // 4. Tipo Docente
            $docenteNombre, // 3. Docente
            $pago->numero_pedido_servicio ? $pago->numero_pedido_servicio : '', // 8. Pedido de servicio
            $pago->orden_servicio ? $pago->orden_servicio : '', // 7. Orden de servicio
            $expedienteNumero ? $expedienteNumero : '', // 5. Expediente Siaf / Interno
            $pago->acta_conformidad ? $pago->acta_conformidad : '',
            $notaPago ? $notaPago : '', // 6. Nota de pago
            $programaNombre ? $programaNombre : '', // 12. Programa
            $pago->periodo, // 2. PERIODO
            $pago->curso->nombre ?? '', // 11. Curso
            $fechas ? $fechas : '', // 14. Fechas de enseñanza
        ];

        if ($esFE) {
            $data[] = $pago->horas_teoricas ?: '';
            $data[] = $pago->costo_hora_teorica ?: '';
            $data[] = $pago->horas_practicas ?: '';
            $data[] = $pago->costo_hora_practica ?: '';
        } else {
            $data[] = $pago->numero_horas ?: '';
            $data[] = $pago->costo_por_hora ?: '';
        }

        $remaining = [
            $pago->importe_total ? $pago->importe_total : '',
            $pago->numero_oficio_presentacion_facultad ? $pago->numero_oficio_presentacion_facultad : '',   // 19. Oficio de presentación de facultad
            $pago->numero_oficio_presentacion_coordinador ? $pago->numero_oficio_presentacion_coordinador : '', // 20. Oficio de presentación coordinador
            $pago->numero_resolucion_aprobacion ? $pago->numero_resolucion_aprobacion : '', // 15. Resolución de aprobacion de pago
            $pago->numero_oficio_presentacion_direccion ? $pago->numero_oficio_presentacion_direccion : '',
            $pago->numero_oficio_conformidad_facultad ? $pago->numero_oficio_conformidad_facultad : '',     // 21. Oficio de conformidad facultad
            $pago->numero_oficio_conformidad_coordinador ? $pago->numero_oficio_conformidad_coordinador : '',  // 22. Oficio de conformidad coordinador
            $pago->numero_informe_final ? $pago->numero_informe_final : '',                   // 23. Informe final

            $pago->numero_resolucion_pago ? $pago->numero_resolucion_pago : '',              // 18. Resolución de pago
            $pago->numero_oficio_contabilidad ? $pago->numero_oficio_contabilidad : '', // 16. Oficio Contabilidad
            $pago->oficio_direccion_exp_docentes ? $pago->oficio_direccion_exp_docentes : '',       // 17. Oficio Dirección Exp. Docentes

            $pago->tiene_retencion_8_porciento ? $pago->tiene_retencion_8_porciento : '', // 16. Oficio Contabilidad
            $pago->numero_recibo_honorario ? $pago->numero_recibo_honorario : '', // 16. Oficio Contabilidad
            $fechaRecibo ? $fechaRecibo : '', // 10. Fecha de Emisión del Recibo


            $pago->numero_oficio_conformidad_direccion ? $pago->numero_oficio_conformidad_direccion : '', // 16. Oficio Conformidad Dirección

            $pago->docente->dni ? $pago->docente->dni : '',
            $pago->docente->ruc ? $pago->docente->ruc : '',
            $pago->docente->fecha_nacimiento ? $pago->docente->fecha_nacimiento : '',
            $pago->docente->numero_telefono ? $pago->docente->numero_telefono : '',
            $pago->docente->email ? $pago->docente->email : '',
        ];

        return array_merge($data, $remaining);
    }

    private function formatFechasEnsenanza($fechas): string
    {
        if (!$fechas || !is_array($fechas) || empty($fechas)) {
            return '';
        }

        // Sort dates
        sort($fechas);

        $meses = [
            1 => 'enero',
            2 => 'febrero',
            3 => 'marzo',
            4 => 'abril',
            5 => 'mayo',
            6 => 'junio',
            7 => 'julio',
            8 => 'agosto',
            9 => 'septiembre',
            10 => 'octubre',
            11 => 'noviembre',
            12 => 'diciembre'
        ];

        $groups = [];
        foreach ($fechas as $fecha) {
            $timestamp = strtotime($fecha);
            $month = date('n', $timestamp);
            $year = date('Y', $timestamp);
            $day = date('d', $timestamp);

            $key = "{$month}-{$year}";
            if (!isset($groups[$key])) {
                $groups[$key] = ['month' => $month, 'year' => $year, 'days' => []];
            }
            $groups[$key]['days'][] = $day;
        }

        $parts = [];
        $keys = array_keys($groups);
        $lastIndex = count($keys) - 1;

        foreach ($keys as $index => $key) {
            $group = $groups[$key];
            $days = $group['days'];

            $daysStr = '';
            if ($index === $lastIndex) {
                if (count($days) === 1) {
                    $daysStr = $days[0];
                } else {
                    $lastDay = array_pop($days);
                    $daysStr = implode(', ', $days) . ' y ' . $lastDay;
                }
            } else {
                $daysStr = implode(', ', $days);
            }

            $part = "{$daysStr} de {$meses[$group['month']]}";

            $nextKey = $keys[$index + 1] ?? null;
            $nextYear = $nextKey ? $groups[$nextKey]['year'] : null;

            if ($index === $lastIndex || $group['year'] !== $nextYear) {
                $part .= " de {$group['year']}";
            }
            $parts[] = $part;
        }

        return implode(', ', $parts);
    }

    private function appendData(string $sheetName, array $data, ?string $spreadsheetId = null)
    {
        try {
            $spreadsheetId = $spreadsheetId ?? env('GOOGLE_SHEETS_ID');

            if (!$spreadsheetId) {
                Log::warning('GOOGLE_SHEETS_ID no está configurado en el .env');
                return;
            }

            // Asegurar que tenemos el refresh token
            $refreshToken = env('GOOGLE_SHEETS_REFRESH_TOKEN');
            if (!$refreshToken) {
                Log::warning('GOOGLE_SHEETS_REFRESH_TOKEN no está configurado en el .env');
                return;
            }

            // Configurar cliente de Google manualmente para refrescar el token
            $client = new \Google\Client();
            $client->setClientId(config('google.client_id'));
            $client->setClientSecret(config('google.client_secret'));
            $client->setAccessType('offline');

            // Refrescar el token de acceso usando el refresh token
            $client->refreshToken($refreshToken);
            $accessToken = $client->getAccessToken();

            if (!$accessToken) {
                Log::error('No se pudo obtener el access token usando el refresh token.');
                return;
            }

            // Usar el token refrescado
            // Asegurar que sea una lista de listas y que todos los valores sean strings (null -> '')
            $cleanData = array_map(function ($item) {
                return is_null($item) ? '' : (string) $item;
            }, array_values($data));

            $values = [$cleanData];

            Sheets::setAccessToken($accessToken)
                ->spreadsheet($spreadsheetId)
                ->sheet($sheetName)
                ->append($values, 'USER_ENTERED', 'INSERT_ROWS');

        } catch (\Exception $e) {
            Log::error('Error al guardar en Google Sheets: ' . $e->getMessage());
            Log::error($e->getTraceAsString());
            // Don't throw here for automated background tasks to avoid breaking the main flow
            // But for manual actions we might want to know. 
            // Let's log it and maybe throw if it's a manual action? 
        }
    }

    private function updateData(string $sheetName, array $data, $id, ?string $spreadsheetId = null)
    {
        try {
            $spreadsheetId = $spreadsheetId ?? env('GOOGLE_SHEETS_ID');

            if (!$spreadsheetId) {
                Log::warning('GOOGLE_SHEETS_ID no está configurado en el .env');
                return;
            }

            // Asegurar que tenemos el refresh token
            $refreshToken = env('GOOGLE_SHEETS_REFRESH_TOKEN');
            if (!$refreshToken) {
                Log::warning('GOOGLE_SHEETS_REFRESH_TOKEN no está configurado en el .env');
                return;
            }

            // Configurar cliente de Google manualmente para refrescar el token
            $client = new \Google\Client();
            $client->setClientId(config('google.client_id'));
            $client->setClientSecret(config('google.client_secret'));
            $client->setAccessType('offline');

            // Refrescar el token de acceso usando el refresh token
            $client->refreshToken($refreshToken);
            $accessToken = $client->getAccessToken();

            if (!$accessToken) {
                Log::error('No se pudo obtener el access token usando el refresh token.');
                return;
            }

            // Usar el token refrescado
            $sheets = Sheets::setAccessToken($accessToken)
                ->spreadsheet($spreadsheetId)
                ->sheet($sheetName);

            // Obtener todos los IDs de la columna A
            $rows = $sheets->range('A:A')->get();

            // Buscar el índice de la fila que contiene el ID
            $rowIndex = -1;
            foreach ($rows as $index => $row) {
                if (isset($row[0]) && $row[0] == $id) {
                    $rowIndex = $index + 1; // Sheets es 1-indexed
                    break;
                }
            }

            // Limpiar datos
            $cleanData = array_map(function ($item) {
                return is_null($item) ? '' : (string) $item;
            }, array_values($data));
            $values = [$cleanData];

            if ($rowIndex !== -1) {
                // Actualizar fila existente
                // Calcular el número de columnas basado en los datos
                $numColumns = count($cleanData);
                $lastColumn = $this->getColumnLetter($numColumns);

                // Rango completo: A{rowIndex}:{LastColumn}{rowIndex}
                $range = 'A' . $rowIndex . ':' . $lastColumn . $rowIndex;
                $sheets->range($range)->update($values, 'USER_ENTERED');
                Log::info("Fila actualizada en Google Sheets: {$sheetName} - Row {$rowIndex} - Range: {$range}");
            } else {
                // No encontrado, agregar nueva fila
                $sheets->append($values, 'USER_ENTERED', 'INSERT_ROWS');
                Log::info("Nueva fila agregada en Google Sheets: {$sheetName}");
            }

        } catch (\Exception $e) {
            Log::error('Error al actualizar en Google Sheets: ' . $e->getMessage());
            Log::error($e->getTraceAsString());
        }
    }

    public function deleteDataRow(string $sheetName, $id, ?string $spreadsheetId = null)
    {
        try {
            $spreadsheetId = $spreadsheetId ?? env('GOOGLE_SHEETS_ID');

            if (!$spreadsheetId) {
                Log::warning('GOOGLE_SHEETS_ID no está configurado en el .env');
                return;
            }

            // Asegurar que tenemos el refresh token
            $refreshToken = env('GOOGLE_SHEETS_REFRESH_TOKEN');
            if (!$refreshToken) {
                Log::warning('GOOGLE_SHEETS_REFRESH_TOKEN no está configurado en el .env');
                return;
            }

            // Configurar cliente de Google manualmente para refrescar el token
            $client = new \Google\Client();
            $client->setClientId(config('google.client_id'));
            $client->setClientSecret(config('google.client_secret'));
            $client->setAccessType('offline');

            // Refrescar el token de acceso usando el refresh token
            $client->refreshToken($refreshToken);
            $accessToken = $client->getAccessToken();

            if (!$accessToken) {
                Log::error('No se pudo obtener el access token usando el refresh token.');
                return;
            }

            $sheets = Sheets::setAccessToken($accessToken)
                ->spreadsheet($spreadsheetId)
                ->sheet($sheetName);

            // Obtener todos los IDs de la columna A
            $rows = $sheets->range('A:A')->get();

            // Buscar el índice de la fila que contiene el ID
            $rowIndex = -1;
            foreach ($rows as $index => $row) {
                if (isset($row[0]) && $row[0] == $id) {
                    $rowIndex = $index + 1; // Sheets es 1-indexed
                    break;
                }
            }

            if ($rowIndex !== -1) {
                // To clear the row, we could write empty values or use the BatchUpdate API to actually delete it
                // Google Sheets v4 API requires standard google service to delete rows physically
                $service = new \Google_Service_Sheets($client);

                // We need the sheet ID (gid) based on the sheet name
                $spreadsheetInfo = $service->spreadsheets->get($spreadsheetId);
                $sheetId = null;
                foreach ($spreadsheetInfo->getSheets() as $s) {
                    if ($s->getProperties()->getTitle() == $sheetName) {
                        $sheetId = $s->getProperties()->getSheetId();
                        break;
                    }
                }

                if ($sheetId !== null) {
                    $request = new \Google_Service_Sheets_Request([
                        'deleteDimension' => [
                            'range' => [
                                'sheetId' => $sheetId,
                                'dimension' => 'ROWS',
                                'startIndex' => $rowIndex - 1,
                                'endIndex' => $rowIndex
                            ]
                        ]
                    ]);
                    $batchUpdateRequest = new \Google_Service_Sheets_BatchUpdateSpreadsheetRequest([
                        'requests' => [$request]
                    ]);
                    $service->spreadsheets->batchUpdate($spreadsheetId, $batchUpdateRequest);
                    Log::info("Fila eliminada en Google Sheets: {$sheetName} - Row {$rowIndex}");
                }
            }
        } catch (\Exception $e) {
            Log::error('Error al eliminar fila en Google Sheets: ' . $e->getMessage());
            Log::error($e->getTraceAsString());
        }
    }

    /**
     * Convert column number to letter (1 = A, 27 = AA, etc.)
     */
    private function getColumnLetter($columnNumber)
    {
        $letter = '';
        while ($columnNumber > 0) {
            $temp = ($columnNumber - 1) % 26;
            $letter = chr($temp + 65) . $letter;
            $columnNumber = ($columnNumber - $temp - 1) / 26;
        }
        return $letter;
    }

    private function updateDataExpediente(string $sheetName, array $data, $expedienteId, ?string $spreadsheetId = null)
    {
        try {
            $spreadsheetId = $spreadsheetId ?? env('GOOGLE_SHEETS_ID');

            if (!$spreadsheetId) {
                Log::warning('GOOGLE_SHEETS_ID no está configurado en el .env');
                return;
            }

            // Asegurar que tenemos el refresh token
            $refreshToken = env('GOOGLE_SHEETS_REFRESH_TOKEN');
            if (!$refreshToken) {
                Log::warning('GOOGLE_SHEETS_REFRESH_TOKEN no está configurado en el .env');
                return;
            }

            // Configurar cliente de Google manualmente para refrescar el token
            $client = new \Google\Client();
            $client->setClientId(config('google.client_id'));
            $client->setClientSecret(config('google.client_secret'));
            $client->setAccessType('offline');

            // Refrescar el token de acceso usando el refresh token
            $client->refreshToken($refreshToken);
            $accessToken = $client->getAccessToken();

            if (!$accessToken) {
                Log::error('No se pudo obtener el access token usando el refresh token.');
                return;
            }

            // Usar el token refrescado
            $sheets = Sheets::setAccessToken($accessToken)
                ->spreadsheet($spreadsheetId)
                ->sheet($sheetName);

            // Obtener la columna A (ID del expediente) para buscar
            $rows = $sheets->range('A:A')->get();

            // Buscar el índice de la fila que contiene el ID
            $rowIndex = -1;

            foreach ($rows as $index => $row) {
                if (isset($row[0]) && $row[0] == $expedienteId) {
                    $rowIndex = $index + 1; // Sheets es 1-indexed
                    break;
                }
            }

            $cleanData = array_map(function ($item) {
                return is_null($item) ? '' : (string) $item;
            }, array_values($data));
            $values = [$cleanData];

            if ($rowIndex !== -1) {
                // Actualizar fila existente
                $numColumns = count($cleanData);
                $lastColumn = $this->getColumnLetter($numColumns);

                // Rango completo: A{rowIndex}:{LastColumn}{rowIndex}
                $range = 'A' . $rowIndex . ':' . $lastColumn . $rowIndex;
                $sheets->range($range)->update($values, 'USER_ENTERED');
                Log::info("Expediente actualizado en Google Sheets: {$sheetName} - Row {$rowIndex} - Range: {$range}");
            } else {
                // No encontrado, agregar nueva fila
                $sheets->append($values, 'USER_ENTERED', 'INSERT_ROWS');
                Log::info("Nuevo expediente agregado en Google Sheets: {$sheetName}");
            }

        } catch (\Exception $e) {
            Log::error('Error al actualizar expediente en Google Sheets: ' . $e->getMessage());
            Log::error($e->getTraceAsString());
        }
    }

    public function syncExpediente(\App\Models\Expediente $expediente, $isUpdate = false)
    {
        // Cargar relaciones necesarias si no están cargadas
        $expediente->loadMissing([
            'docente',
            'curso',
            'pagoDocente',
            'semestre.programa.grado',
            'devolucion',
            'user'
        ]);

        $estado = $expediente->estado ?? 'PENDIENTE';
        $numeroExpediente = $expediente->numero_expediente_mesa_partes;
        $fechaMP = $expediente->fecha_mesa_partes ? $expediente->fecha_mesa_partes->format('d/m/Y') : '';
        $numeroDocumento = $expediente->numero_documento;
        $fechaRecepcion = $expediente->fecha_recepcion_contabilidad ? $expediente->fecha_recepcion_contabilidad->format('d/m/Y') : '';
        $nombre = $expediente->remitente;
        $usuarioRegistro = $expediente->user->name ?? 'Sistema';

        $asunto = $this->generarAsunto($expediente);

        $data = [
            $expediente->id, // ID del expediente (columna A)
            strtoupper($estado),
            $numeroExpediente,
            $fechaMP,
            $numeroDocumento,
            $fechaRecepcion,
            $nombre,
            $asunto,
            $usuarioRegistro,
        ];

        if ($isUpdate) {
            $this->updateExpediente($data, $expediente->id);
        } else {
            $this->appendExpediente($data);
        }
    }

    private function generarAsunto($expediente)
    {
        if ($expediente->tipo_asunto === 'descripcion') {
            return $expediente->descripcion_asunto;
        }

        if ($expediente->tipo_asunto === 'devolucion') {
            return "Devolución - " . ($expediente->descripcion_asunto ?? '');
        }

        $docente = $expediente->docente;
        $curso = $expediente->curso;
        $programa = $expediente->semestre ? $expediente->semestre->programa : null;
        $grado = $programa ? ($programa->grado->nombre ?? '') : '';
        $periodo = $programa ? $programa->periodo : '';

        $nombreDocente = $docente ? trim("{$docente->titulo_profesional} {$docente->nombres} {$docente->apellido_paterno} {$docente->apellido_materno}") : 'Docente no especificado';
        $nombreCurso = $curso ? $curso->nombre : 'Curso no especificado';

        $programaInfo = '';
        if ($programa) {
            $grado = $programa->grado->nombre ?? '';
            $periodo = $programa->periodo ?? '';
            $programaInfo = trim("del programa de {$grado} {$programa->nombre} {$periodo}");
        }

        $fechasFormat = $this->formatearFechasExp($expediente->fechas_ensenanza);

        $texto = "";

        if ($expediente->tipo_asunto === 'presentacion') {
            $texto = "Presentación del docente {$nombreDocente} para enseñar el curso {$nombreCurso}";
            if ($programaInfo)
                $texto .= " {$programaInfo}";
            $texto .= ".";

            // Agregar oficio de coordinador si existe
            if ($expediente->pagoDocente && $expediente->pagoDocente->numero_oficio_presentacion_coordinador) {
                $texto .= " Con Oficio N° " . $expediente->pagoDocente->numero_oficio_presentacion_coordinador . ".";
            }
        } elseif ($expediente->tipo_asunto === 'conformidad') {
            $texto = "Conformidad del docente {$nombreDocente} por la enseñanza del curso {$nombreCurso}";
            if ($programaInfo)
                $texto .= " {$programaInfo}";
            $texto .= ".";

            if ($expediente->pagoDocente) {
                if ($expediente->pagoDocente->numero_oficio_conformidad_coordinador) {
                    $texto .= " Con Oficio de Coordinador N° " . $expediente->pagoDocente->numero_oficio_conformidad_coordinador . ".";
                }
                if ($expediente->pagoDocente->numero_oficio_conformidad_facultad) {
                    $texto .= " Con Oficio de Facultad N° " . $expediente->pagoDocente->numero_oficio_conformidad_facultad . ".";
                }
            }
        }

        if ($fechasFormat) {
            $texto .= " Fechas: " . $fechasFormat . ".";
        }

        return $texto;
    }

    private function formatearFechasExp($fechas)
    {
        if (empty($fechas) || !is_array($fechas)) {
            return '';
        }

        // Agrupar por mes
        $meses = [];
        foreach ($fechas as $fecha) {
            $carbon = \Carbon\Carbon::parse($fecha);
            $nombreMes = ucfirst($carbon->locale('es')->monthName);
            $dia = $carbon->day;
            $meses[$nombreMes][] = $dia;
        }

        $partes = [];
        foreach ($meses as $mes => $dias) {
            sort($dias);
            $partes[] = "{$mes}: " . implode(', ', $dias);
        }

        return implode('; ', $partes);
    }
}
