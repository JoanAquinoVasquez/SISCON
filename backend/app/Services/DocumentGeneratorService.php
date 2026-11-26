<?php

namespace App\Services;

use App\Models\PagoDocente;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpWord\TemplateProcessor;
use Illuminate\Support\Facades\Storage;

class DocumentGeneratorService
{
    /**
     * Genera un documento de resolución para un pago docente
     */
    public function generateResolucion(PagoDocente $pago): string
    {
        // Cargar relaciones necesarias
        $pago->load([
            'docente',
            'curso.semestres.programa.grado',
            'curso.semestres.programa.facultad',
            'curso.semestres.programa.coordinadores',
            'programa.facultad',
            'programa.grado',
            'programa.coordinadores',
            'expedientes'
        ]);

        // Determinar plantilla según tipo de docente
        $tipoDocente = $pago->docente->tipo_docente;
        $templateName = '';
        if ($pago->periodo === '2026-I') {
            if ($tipoDocente === 'interno_enfermeria') {
                $templateName = 'Resoluciones Plantilla Pago DI FE 2025.docx';
            } elseif ($tipoDocente === 'externo_enfermeria') {
                $templateName = 'Resoluciones Plantilla Pago FE DocExt 2025.docx';
            } elseif (str_contains($tipoDocente, 'interno')) {
                $templateName = 'Resoluciones Plantilla Pago DI 2026-I.docx';
            } else {
                $templateName = 'Resoluciones Plantilla Pago DE 2026-I.docx';
            }
        } elseif ($pago->periodo === '2025-I') {
            if ($tipoDocente === 'interno_enfermeria') {
                $templateName = 'Resoluciones Plantilla Pago DI FE 2025.docx';
            } elseif ($tipoDocente === 'externo_enfermeria') {
                $templateName = 'Resoluciones Plantilla Pago FE DocExt 2025.docx';
            } elseif (str_contains($tipoDocente, 'interno')) {
                $templateName = 'Resoluciones Plantilla Pago DI 2025.docx';
            } else {
                $templateName = 'Resoluciones Plantilla Pago DE 2025.docx';
            }
        } elseif ($pago->periodo === '2024-II') {
            if (str_contains($tipoDocente, 'interno')) {
                $templateName = 'Resolucion Plantilla Pago DI 2024.docx';
            } else {
                $templateName = 'Resolucion Plantilla Pago DE 2024.docx';
            }
        } else {
            if (str_contains($tipoDocente, 'interno')) {
                $templateName = 'Resoluciones Plantilla Pago DI 2025.docx';
            } else {
                $templateName = 'Resoluciones Plantilla Pago DE 2025.docx';
            }
        }

        $templatePath = $this->getTemplatePath($templateName);

        // Crear procesador de plantilla
        $template = new TemplateProcessor($templatePath);

        // Reemplazar variables
        $this->replaceVariables($template, $pago);

        // Generar nombre de archivo
        $fileName = 'RES ' . $pago->numero_resolucion_pago . '.docx';
        $outputPath = storage_path('app/temp/' . $fileName);

        // Asegurar que el directorio existe
        if (!file_exists(storage_path('app/temp'))) {
            mkdir(storage_path('app/temp'), 0755, true);
        }

        // Guardar documento
        $template->saveAs($outputPath);

        return $outputPath;
    }

    /**
     * Genera un oficio de contabilidad para un pago docente
     */
    public function generateOficioContabilidad(PagoDocente $pago): string
    {
        // Cargar relaciones necesarias
        $pago->load([
            'docente',
            'curso.semestres.programa.grado',
            'curso.semestres.programa.facultad',
            'curso.semestres.programa.coordinadores',
            'programa.facultad',
            'programa.grado',
            'programa.coordinadores',
            'expedientes'
        ]);

        // Determinar plantilla según tipo de docente
        $tipoDocente = $pago->docente->tipo_docente;
        $templateName = '';
        if ($pago->periodo === '2026-I' || $pago->periodo === '2025-I') {
            if (str_contains($tipoDocente, 'interno')) {
                $templateName = 'Ofic. Conta Plantilla DI 2025.docx';
            } else {
                $templateName = 'Ofic. Conta Plantilla DE 2025.docx';
            }
        } elseif ($pago->periodo === '2024-II') {
            if (str_contains($tipoDocente, 'interno')) {
                $templateName = 'Ofic. Conta Plantilla DI 2024.docx';
            } else {
                $templateName = 'Ofic. Conta Plantilla DE 2024.docx';
            }
        } else {
            if (str_contains($tipoDocente, 'interno')) {
                $templateName = 'Ofic. Conta Plantilla DI 2025.docx';
            } else {
                $templateName = 'Ofic. Conta Plantilla DE 2025.docx';
            }
        }

        $templatePath = $this->getTemplatePath($templateName);

        // Crear procesador de plantilla
        $template = new TemplateProcessor($templatePath);

        // Reemplazar variables
        $this->replaceVariables($template, $pago);

        // Generar nombre de archivo
        $fileName = 'OFICIO ' . $pago->numero_oficio_contabilidad . '.docx';
        $outputPath = storage_path('app/temp/' . $fileName);

        // Asegurar que el directorio existe
        if (!file_exists(storage_path('app/temp'))) {
            mkdir(storage_path('app/temp'), 0755, true);
        }

        // Guardar documento
        $template->saveAs($outputPath);

        return $outputPath;
    }

    /**
     * Reemplaza las variables en la plantilla con datos del pago
     */
    private function replaceVariables(TemplateProcessor $template, PagoDocente $pago): void
    {
        // Obtener programa directamente de la relación, o usar fallback si es un registro antiguo
        $programa = $pago->programa;
        if (!$programa && $pago->curso) {
            $semestre = $pago->curso->semestres->first(function ($s) use ($pago) {
                return $s->programa && $s->programa->periodo === $pago->periodo;
            });
            $programa = $semestre ? $semestre->programa : ($pago->curso->semestres->first()->programa ?? null);
        }

        // Nombre completo del docente con título profesional
        $nombreCompleto = '';
        if ($pago->docente->titulo_profesional) {
            $nombreCompleto .= $pago->docente->titulo_profesional . ' ';
        }
        $nombreCompleto .= "{$pago->docente->nombres} {$pago->docente->apellido_paterno} {$pago->docente->apellido_materno}";

        // Nombre del programa
        $nombrePrograma = $programa
            ? "{$programa->grado->nombre} en {$programa->nombre}"
            : '';

        // Formatear fechas de enseñanza
        $fechasEnsenanza = $this->formatearFechasEnsenanza($pago->fechas_ensenanza);

        // Determinar artículos según género del docente
        $genero = strtoupper($pago->docente->genero ?? 'M'); // Por defecto masculino si no está definido

        if ($genero === 'F') {
            $articuloDelODeLa = 'de la';
            $articuloLaOEl = 'la';
            $articuloAloAla = 'a la';
            $nombradoA = 'nombrada';
            $ordinarioNombradoOrdinariaNombrada = 'ordinaria nombrada';
        } else {
            $articuloDelODeLa = 'del';
            $articuloLaOEl = 'el';
            $articuloAloAla = 'al';
            $nombradoA = 'nombrado';
            $ordinarioNombradoOrdinariaNombrada = 'ordinario nombrado';
        }

        // Determinar artículos y títulos según género del director
        $directorGenero = 'M'; // Por defecto
        $directorODirectora = 'director';
        $artDirectorFacultad = 'el';

        if ($programa && $programa->facultad && $programa->facultad->director_genero) {
            $directorGenero = strtoupper($programa->facultad->director_genero);
            if ($directorGenero === 'F') {
                $directorODirectora = 'directora';
                $artDirectorFacultad = 'la';
            }
        }

        // Determinar artículos y títulos según género del coordinador
        $coordinadorGenero = 'M'; // Por defecto
        $coordinadorOCoordinadora = 'Coordinador';
        $artCoordinador = 'el';

        if ($programa && $programa->coordinadores && $programa->coordinadores->isNotEmpty()) {
            // Buscar coordinador activo (sin fecha_fin o con fecha_fin futura)
            $coordinadorActivo = $programa->coordinadores
                ->filter(function ($coord) {
                    return is_null($coord->pivot->fecha_fin) || $coord->pivot->fecha_fin >= now();
                })
                ->first();

            if ($coordinadorActivo && $coordinadorActivo->genero) {
                $coordinadorGenero = strtoupper($coordinadorActivo->genero);
                if ($coordinadorGenero === 'F') {
                    $coordinadorOCoordinadora = 'Coordinadora';
                    $artCoordinador = 'la';

                }
            }
        }

        // Variables comunes - Usando nombres exactos de la plantilla
        $template->setValue('DOCENTE', $nombreCompleto);
        $template->setValue('DNI', $pago->docente->dni);
        $template->setValue('CURSO', $pago->curso->nombre);
        $template->setValue('CODIGO_CURSO', $pago->curso->codigo);
        $template->setValue('PROGRAMA', $nombrePrograma);
        $template->setValue('PERIODO', $pago->periodo);
        $template->setValue('PROMOCION', $pago->periodo); // PROMOCION es el periodo
        $template->setValue('NUMERO_HORAS', $pago->numero_horas);
        $template->setValue('COSTO_POR_HORA', number_format((float) $pago->costo_por_hora, 2));
        
        $costoPorHoraLetras = $this->convertirNumeroALetras((float) $pago->costo_por_hora);
        if ($costoPorHoraLetras) {
            $costoPorHoraLetras = mb_strtolower($costoPorHoraLetras, 'UTF-8');
            $costoPorHoraLetras = mb_strtoupper(mb_substr($costoPorHoraLetras, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($costoPorHoraLetras, 1, null, 'UTF-8');
        }
        $template->setValue('COSTO_POR_HORA_LETRAS', $costoPorHoraLetras);

        $template->setValue('IMPORTE_TOTAL', number_format((float) $pago->importe_total, 2));
        $template->setValue('IMPORTE_LETRAS', $pago->importe_letras);
        $template->setValue('FECHAS', $fechasEnsenanza); // FECHAS en lugar de FECHAS_ENSENANZA
        $template->setValue('FECHAS_ENSENANZA', $fechasEnsenanza); // Por compatibilidad
        $template->setValue('FACULTAD', $pago->facultad_nombre ?? '');
        $template->setValue('DIRECTOR_FACULTAD', $pago->director_nombre ?? '');
        $template->setValue('DIRECTOR_EPG', $pago->director_epg_nombre ?? 'Dr. Luis Jaime Collantes Santisteban');
        $template->setValue('COORDINADOR', $pago->coordinador_nombre ?? '');
        $template->setValue('Articulo_el_o_la', $artCoordinador);

        // Artículos de género del docente
        $template->setValue('Articulo_del_o_de_la', $articuloDelODeLa);
        $template->setValue('Articulo_la_o_el', $articuloLaOEl);
        $template->setValue('Articulo_al_o_a_la', $articuloAloAla);
        $template->setValue('nombrado_a', $nombradoA);
        $template->setValue('ordinario_nombrado_ordinaria_nombrada', $ordinarioNombradoOrdinariaNombrada);


        // Artículos y títulos del director
        $template->setValue('Director_o_directora', $directorODirectora);
        $template->setValue('Art_Director_Facultad', $artDirectorFacultad);

        //Informe final docente
        $template->setValue('N_INFORME_FINAL_DOCENTE', $pago->numero_informe_final ?? '');

        // Artículos y títulos del coordinador
        $template->setValue('Coordinador_o_Coordinadora', $coordinadorOCoordinadora);
        $template->setValue('Art_Coordinador', $artCoordinador);

        // Variables de resolución
        $template->setValue('RESOLUCION', $pago->numero_resolucion_pago ?? '');
        $template->setValue('NUMERO_RESOLUCION', $pago->numero_resolucion_pago ?? '');
        $template->setValue('FECHA_DE_RESOLUCION', $this->formatearFecha($pago->fecha_resolucion));

        // Variables de resolución de aprobación
        $template->setValue('RESOLUCION_APROBACION', $pago->numero_resolucion_aprobacion ?? '');
        $template->setValue('FECHA_DE_RESOLUCION_APROBACION', $this->formatearFecha($pago->fecha_resolucion_aprobacion));

        // Variables de oficios - Usando nombres exactos de la plantilla
        $template->setValue('OFICIO_DE_PRESENTACION_FAC', str_replace('OFICIO', '', $pago->numero_oficio_presentacion_facultad ?? ''));
        $template->setValue('OFICIO_PRESENTACION_COORDINADOR', $pago->numero_oficio_presentacion_coordinador ?? '');
        $template->setValue('OFICIO_DE_CONFORMIDAD_FAC', $pago->numero_oficio_conformidad_facultad ?? '');
        $template->setValue('OFICIO_CONFORMIDAD_COORDINADOR', $pago->numero_oficio_conformidad_coordinador ?? '');
        $template->setValue('OFICIO_DE_CONFORMIDAD_DIRECCION', str_replace('OFICIO', '', $pago->numero_oficio_conformidad_direccion ?? ''));

        // Variables de oficio de contabilidad
        $template->setValue('OFICIO_DE_CONTABILIDAD', $pago->numero_oficio_contabilidad ?? '');
        $template->setValue('NUMERO_OFICIO_CONTABILIDAD', $pago->numero_oficio_contabilidad ?? '');
        $template->setValue('FECHA_DE_OF_DE_CONTABILIDAD', $this->formatearFecha($pago->fecha_oficio_contabilidad));
        $template->setValue('FECHA_OFICIO_CONTABILIDAD', $this->formatearFecha($pago->fecha_oficio_contabilidad));

        //Importe y costo
        $template->setValue('IMPORTE', number_format((float) $pago->importe_total, 2));
        $template->setValue('COSTO_X_HORA', number_format((float) $pago->costo_por_hora, 2));
        $template->setValue('COSTO_X_HORA_LETRAS', $costoPorHoraLetras);

        // Convertir importe en letras a formato de oración (primera letra mayúscula, resto minúsculas)
        $importeLetras = $pago->importe_letras;
        if ($importeLetras) {
            $importeLetras = mb_strtolower($importeLetras, 'UTF-8');
            $importeLetras = mb_strtoupper(mb_substr($importeLetras, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($importeLetras, 1, null, 'UTF-8');
        }
        $template->setValue('IMPORTE_EN_LETRAS', $importeLetras);
        $template->setValue('N_HORAS', number_format((float) $pago->numero_horas, 0));

        // Variables de enfermería (horas teóricas y prácticas con sus costos)
        $horasTeoricas = (float) $pago->horas_teoricas;
        $horasTeoricasFormatted = ($horasTeoricas == (int)$horasTeoricas) ? number_format($horasTeoricas, 0) : number_format($horasTeoricas, 2);
        $template->setValue('N_HORAS_TEORICAS', $horasTeoricasFormatted);
        $template->setValue('COSTO_X_HORA_TEORICA', number_format((float) $pago->costo_hora_teorica, 2));

        $horasPracticas = (float) $pago->horas_practicas;
        $horasPracticasFormatted = ($horasPracticas == (int)$horasPracticas) ? number_format($horasPracticas, 0) : number_format($horasPracticas, 2);
        $template->setValue('N_HORAS_PRACTICAS', $horasPracticasFormatted);
        $template->setValue('COSTO_X_HORA_PRACTICA', number_format((float) $pago->costo_hora_practica, 2));

        // Variables solo para externos (incluye enfermería)
        if (str_contains($pago->docente->tipo_docente ?? '', 'externo')) {
            $template->setValue('NUMERO_RECIBO_HONORARIO', $pago->numero_recibo_honorario ?? '');
            $template->setValue('FECHA_RECIBO_HONORARIO', $this->formatearFecha($pago->fecha_recibo_honorario));
            $template->setValue('PS', $pago->numero_pedido_servicio ?? ''); // PS = Pedido de Servicio
            $template->setValue('NUMERO_PEDIDO_SERVICIO', $pago->numero_pedido_servicio ?? '');
            $template->setValue('RETENCION', $pago->tiene_retencion_8_porciento ? 'Sí' : 'No');
        }

        // Fecha de mesa de partes (para resoluciones de aceptación / desarrollo de curso)
        $template->setValue('FECHA_MESA_PARTES', $this->formatearFecha($pago->fecha_mesa_partes));
        $template->setValue('FECHA_RECIBIDA', $this->formatearFecha($pago->fecha_mesa_partes));
        #El numero de expediente que tiene tipo de asunto = presentacion
        $expedientePresentacion = $pago->relationLoaded('expedientes') && $pago->expedientes
            ? $pago->expedientes->where('tipo_asunto', 'presentacion')->first()
            : null;
        $template->setValue('N_MESA_DE_PARTES', $expedientePresentacion->numero_expediente_mesa_partes ?? '');
    }

    /**
     * Genera una resolución de aceptación / desarrollo de curso para docentes externos
     */
    public function generateResolucionAceptacion(PagoDocente $pago): string
    {
        Log::info('Pago docente para resolución de desarrollo de curso/aceptación: ' . $pago->id);
        // Cargar relaciones necesarias
        $pago->load([
            'docente',
            'curso.semestres.programa.grado',
            'curso.semestres.programa.facultad',
            'curso.semestres.programa.coordinadores',
            'expedientes'
        ]);

        if (!str_contains($pago->docente->tipo_docente ?? '', 'externo')) {
            throw new \Exception("Esta resolución solo es para docentes externos.");
        }

        // Determinar plantilla según periodo
        if ($pago->periodo === '2026-I') {
            $templateName = 'Resolución Desarrollo de Curso DocExt 2026-I.docx';
        } elseif ($pago->periodo === '2025-I' && $pago->docente->tipo_docente === 'externo') {
            $templateName = 'Resolución Desarrollo de Curso DocExt 2025.docx';
        } elseif ($pago->periodo === '2024-II' && $pago->docente->tipo_docente === 'externo') {
            $templateName = 'Resolución Desarrollo de Curso DocExt 2024.docx';
        } elseif ($pago->periodo === '2025-I' && $pago->docente->tipo_docente === 'externo_enfermeria') {
            $templateName = 'Resolución Desarrollo de Curso DocExt FE 2025.docx';
        } else {
            // Fallback por defecto si se trata de un nuevo periodo docente externo
            $templateName = 'Resolución Desarrollo de Curso DocExt 2026-I.docx';
        }

        $templatePath = $this->getTemplatePath($templateName);

        // Crear procesador de plantilla
        $template = new TemplateProcessor($templatePath);

        // Reemplazar variables
        $this->replaceVariables($template, $pago);

        // Generar nombre de archivo
        $fileName = 'RES N° ' . ($pago->numero_resolucion_aprobacion ?? $pago->id) . '.docx';
        $outputPath = storage_path('app/temp/' . $fileName);

        // Asegurar que el directorio existe
        if (!file_exists(storage_path('app/temp'))) {
            mkdir(storage_path('app/temp'), 0755, true);
        }

        // Guardar documento
        $template->saveAs($outputPath);

        return $outputPath;
    }

    /**
     * Obtiene la ruta completa a una plantilla en storage/templates manejando diferencias de acentos/UTF-8
     */
    private function getTemplatePath(string $templateName): string
    {
        $directPath = storage_path('templates/' . $templateName);

        if (file_exists($directPath)) {
            return $directPath;
        }

        $templatesDir = storage_path('templates');
        if (file_exists($templatesDir)) {
            $files = scandir($templatesDir);
            $cleanSearch = $this->normalizeString($templateName);

            foreach ($files as $file) {
                if ($file === '.' || $file === '..') continue;
                if ($cleanSearch === $this->normalizeString($file)) {
                    return $templatesDir . '/' . $file;
                }
            }
        }

        throw new \Exception("Plantilla no encontrada: {$templateName}");
    }

    /**
     * Normaliza cadenas para comparación de archivos ignorando acentos y diferencias UTF-8
     */
    private function normalizeString(string $str): string
    {
        $str = mb_strtolower($str, 'UTF-8');
        $unaccented = strtr($str, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
            'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u',
            'ñ' => 'n', 'Ñ' => 'n'
        ]);
        return preg_replace('/[\x{0300}-\x{036f}]/u', '', $unaccented);
    }

    /**
     * Formatea una fecha para mostrar en el documento
     */
    private function formatearFecha(?string $fecha): string
    {
        if (!$fecha) {
            return '';
        }

        try {
            $date = new \DateTime($fecha);
            // Formato: "23 de diciembre de 2025"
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

            $dia = $date->format('j');
            $mes = $meses[(int) $date->format('n')];
            $anio = $date->format('Y');

            return "{$dia} de {$mes} de {$anio}";
        } catch (\Exception $e) {
            return '';
        }
    }

    /**
     * Formatea las fechas de enseñanza para mostrar en el documento
     */
    private function formatearFechasEnsenanza($fechas): string
    {
        if (!$fechas || (is_array($fechas) && count($fechas) === 0)) {
            return '';
        }

        // Si viene como JSON string, decodificar
        if (is_string($fechas)) {
            $fechas = json_decode($fechas, true);
        }

        if (!is_array($fechas)) {
            return '';
        }

        // Agrupar por mes y año
        $fechasPorMes = [];
        foreach ($fechas as $fechaStr) {
            try {
                $fecha = new \DateTime($fechaStr);
                $mesAnio = $fecha->format('n-Y');
                if (!isset($fechasPorMes[$mesAnio])) {
                    $fechasPorMes[$mesAnio] = [
                        'mes' => (int) $fecha->format('n'),
                        'anio' => $fecha->format('Y'),
                        'dias' => []
                    ];
                }
                $fechasPorMes[$mesAnio]['dias'][] = (int) $fecha->format('j');
            } catch (\Exception $e) {
                continue;
            }
        }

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

        $resultado = [];
        $grupos = array_values($fechasPorMes);
        $totalGrupos = count($grupos);

        foreach ($grupos as $index => $grupo) {
            sort($grupo['dias']);
            $esUltimoGrupo = ($index === $totalGrupos - 1);

            if ($esUltimoGrupo) {
                $diasStr = $this->formatearListaDias($grupo['dias']);
            } else {
                // For non-last groups, just comma separation, no " y "
                $diasStr = implode(', ', $grupo['dias']);
            }

            $part = "{$diasStr} de {$meses[$grupo['mes']]}";

            $nextGrupo = $grupos[$index + 1] ?? null;
            $nextAnio = $nextGrupo ? $nextGrupo['anio'] : null;

            if ($esUltimoGrupo || $grupo['anio'] !== $nextAnio) {
                $part .= " de {$grupo['anio']}";
            }

            $resultado[] = $part;
        }

        return implode(', ', $resultado);
    }

    /**
     * Formatea una lista de días con formato "1, 2 y 3"
     */
    private function formatearListaDias(array $dias): string
    {
        if (count($dias) === 0) {
            return '';
        }

        if (count($dias) === 1) {
            return (string) $dias[0];
        }

        if (count($dias) === 2) {
            return $dias[0] . ' y ' . $dias[1];
        }

        $ultimos = array_pop($dias);
        return implode(', ', $dias) . ' y ' . $ultimos;
    }

    /**
     * Convierte un número decimal a letras en español (formato moneda)
     */
    private function convertirNumeroALetras(float $numero): string
    {
        if ($numero === 0.0) {
            return 'CERO SOLES';
        }
        if ($numero < 0) {
            return 'NÚMERO NEGATIVO';
        }

        $parteEntera = (int) floor($numero);
        $parteDecimal = (int) round(round($numero - $parteEntera, 2) * 100);

        $unidades = ['', 'UNO', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE'];
        $decenas = ['', 'DIEZ', 'VEINTE', 'TREINTA', 'CUARENTA', 'CINCUENTA', 'SESENTA', 'SETENTA', 'OCHENTA', 'NOVENTA'];
        $especiales = ['DIEZ', 'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE', 'DIECISÉIS', 'DIECISIETE', 'DIECIOCHO', 'DIECINUEVE'];
        $centenas = ['', 'CIENTO', 'DOSCIENTOS', 'TRESCIENTOS', 'CUATROCIENTOS', 'QUINIENTOS', 'SEISCIENTOS', 'SETECIENTOS', 'OCHOCIENTOS', 'NOVECIENTOS'];

        $convertirGrupo = function (int $num) use ($unidades, $decenas, $especiales, $centenas) {
            if ($num === 0) return '';
            if ($num === 100) return 'CIEN';

            $centena = (int) floor($num / 100);
            $resto = $num % 100;
            $decena = (int) floor($resto / 10);
            $unidad = $resto % 10;

            $resultado = $centenas[$centena];

            if ($resto >= 10 && $resto < 20) {
                $resultado .= ($resultado ? ' ' : '') . $especiales[$resto - 10];
            } else {
                if ($decena > 0) {
                    $resultado .= ($resultado ? ' ' : '') . $decenas[$decena];
                    if ($unidad > 0) {
                        $resultado .= ($decena === 2 ? '' : ' Y ') . $unidades[$unidad];
                    }
                } elseif ($unidad > 0) {
                    $resultado .= ($resultado ? ' ' : '') . $unidades[$unidad];
                }
            }

            return $resultado;
        };

        $resultado = '';

        // Millones
        $millones = (int) floor($parteEntera / 1000000);
        if ($millones > 0) {
            if ($millones === 1) {
                $resultado .= 'UN MILLÓN ';
            } else {
                $resultado .= $convertirGrupo($millones) . ' MILLONES ';
            }
        }

        // Miles
        $miles = (int) floor(($parteEntera % 1000000) / 1000);
        if ($miles > 0) {
            if ($miles === 1) {
                $resultado .= 'MIL ';
            } else {
                $resultado .= $convertirGrupo($miles) . ' MIL ';
            }
        }

        // Unidades
        $unidadesNum = $parteEntera % 1000;
        if ($unidadesNum > 0) {
            $resultado .= $convertirGrupo($unidadesNum);
        }

        $resultado = trim($resultado);
        $resultado .= ' CON ' . str_pad((string)$parteDecimal, 2, '0', STR_PAD_LEFT) . '/100 SOLES';

        return $resultado;
    }

    /**
     * Genera términos de referencia para un pago docente
     */
    public function generateTerminosReferencia(PagoDocente $pago): string
    {
        // Cargar relaciones necesarias
        $pago->load([
            'docente',
            'curso.semestres.programa.grado',
            'curso.semestres.programa.facultad',
            'curso.semestres.programa.coordinadores'
        ]);

        $templateName = 'PLANTILLA TÉRMINOS DE REFERENCIA.docx';
        $templatePath = $this->getTemplatePath($templateName);

        // Crear procesador de plantilla
        $template = new TemplateProcessor($templatePath);

        // Reemplazar variables
        $this->replaceVariables($template, $pago);

        // Generar nombre de archivo
        $docenteNombre = $pago->docente->nombres . ' ' . $pago->docente->apellido_paterno;
        $fileName = 'TDR ' . $docenteNombre . ' ' . $pago->periodo . '.docx';
        
        // Limpiar nombre de archivo (reemplazar caracteres no permitidos)
        $fileName = preg_replace('/[^A-Za-z0-9_\-\. ]/', '', $fileName);
        $outputPath = storage_path('app/temp/' . $fileName);

        // Asegurar que el directorio existe
        if (!file_exists(storage_path('app/temp'))) {
            mkdir(storage_path('app/temp'), 0755, true);
        }

        // Guardar documento
        $template->saveAs($outputPath);

        return $outputPath;
    }
}

