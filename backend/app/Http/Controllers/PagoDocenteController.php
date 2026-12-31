<?php

namespace App\Http\Controllers;

use App\Models\PagoDocente;
use App\Models\Expediente;
use App\Models\FileUpload;
use App\Models\Docente;
use App\Models\Programa;
use App\Models\Curso;
use App\Services\DocumentGeneratorService;
use App\Exports\PagoDocenteExport;
use App\Exports\ReporteProgramaExport;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Artisan;

class PagoDocenteController extends Controller
{
    /** Merge duplicate teacher payments for authenticated users. */
    public function fixDuplicates(Request $request)
    {
        abort_unless(in_array($request->user()?->role, ['admin', 'user'], true), 403, 'No tienes permiso para sincronizar pagos duplicados.');

        try {
            Artisan::call('pagos:fix-duplicates');
            return response()->json([
                'message' => 'Proceso de sincronización completado.',
                'output' => trim(Artisan::output()),
            ]);
        } catch (\Throwable $e) {
            Log::error('Error al corregir pagos docentes duplicados', ['exception' => $e]);
            return response()->json(['message' => 'No se pudo completar la sincronización.'], 500);
        }
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = PagoDocente::with(['docente', 'programa.facultad', 'programa.grado', 'curso.semestres.programa.facultad', 'curso.semestres.programa.grado', 'expedientes']);

        // Search by docente name, DNI, or curso name
        // Search by multiple fields
        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                // Docente
                $q->whereHas('docente', function ($q) use ($search) {
                    $q->where('nombres', 'LIKE', "%{$search}%")
                        ->orWhere('apellido_paterno', 'LIKE', "%{$search}%")
                        ->orWhere('apellido_materno', 'LIKE', "%{$search}%")
                        ->orWhereRaw("CONCAT_WS(' ', nombres, apellido_paterno, apellido_materno) LIKE ?", ["%{$search}%"])
                        ->orWhereRaw("CONCAT_WS(' ', apellido_paterno, apellido_materno, nombres) LIKE ?", ["%{$search}%"])
                        ->orWhere('dni', 'LIKE', "%{$search}%");
                })
                    // Curso
                    ->orWhereHas('curso', function ($q) use ($search) {
                        $q->where('nombre', 'LIKE', "%{$search}%")
                            ->orWhere('codigo', 'LIKE', "%{$search}%");
                    })
                    // Programa (via Curso -> Semestres -> Programa) and Grado
                    ->orWhereHas('curso.semestres.programa', function ($q) use ($search) {
                        $q->where('nombre', 'LIKE', "%{$search}%")
                            ->orWhereHas('grado', function ($qGrado) use ($search) {
                                $qGrado->where('nombre', 'LIKE', "%{$search}%");
                            });
                    })
                    // Direct fields
                    ->orWhere('periodo', 'LIKE', "%{$search}%")
                    ->orWhere('importe_total', 'LIKE', "%{$search}%")
                    ->orWhere('numero_horas', 'LIKE', "%{$search}%")
                    // Document Numbers
                    ->orWhere('numero_oficio_presentacion_facultad', 'LIKE', "%{$search}%")
                    ->orWhere('numero_oficio_presentacion_coordinador', 'LIKE', "%{$search}%")
                    ->orWhere('numero_oficio_presentacion_direccion', 'LIKE', "%{$search}%")
                    ->orWhere('numero_resolucion_aprobacion', 'LIKE', "%{$search}%")
                    ->orWhere('numero_oficio_conformidad_facultad', 'LIKE', "%{$search}%")
                    ->orWhere('numero_oficio_conformidad_coordinador', 'LIKE', "%{$search}%")
                    ->orWhere('numero_oficio_conformidad_direccion', 'LIKE', "%{$search}%")
                    ->orWhere('numero_resolucion_pago', 'LIKE', "%{$search}%")
                    ->orWhere('numero_oficio_contabilidad', 'LIKE', "%{$search}%");
            });
        }

        // Filter by periodo
        if ($request->has('periodo') && $request->periodo) {
            $query->where('periodo', $request->periodo);
        }

        // Filter by tipo_docente
        if ($request->has('tipo_docente') && $request->tipo_docente && $request->tipo_docente !== 'todos') {
            $query->whereHas('docente', function ($q) use ($request) {
                $q->where('tipo_docente', $request->tipo_docente);
            });
        }

        // Filter by programa (via curso -> semestres -> programa)
        if ($request->has('programa_id') && $request->programa_id) {
            $query->whereHas('curso.semestres', function ($q) use ($request) {
                $q->where('programa_id', $request->programa_id);
            });
        }

        // Exact ID Match
        if ($request->has('id') && $request->id) {
            $query->where('pagos_docentes.id', $request->id);
        }

        // Filter by related expediente state, or by the stored state when the
        // payment has no expedientes (for example, after its last one is voided).
        if ($request->has('estado') && $request->estado && $request->estado !== 'todos') {
            $query->where(function ($q) use ($request) {
                $q->whereHas('expedientes', function ($expedientes) use ($request) {
                    $expedientes->where('estado', $request->estado);
                })->orWhere(function ($orphanedPayments) use ($request) {
                    $orphanedPayments->whereDoesntHave('expedientes')
                        ->where('pagos_docentes.estado', $request->estado);
                });
            });
        }

        // Filter by tipo_curso (regular vs dirigido)
        if ($request->has('tipo_curso') && $request->tipo_curso && $request->tipo_curso !== 'todos') {
            $query->whereHas('curso', function ($q) use ($request) {
                $q->where('tipo', $request->tipo_curso);
            });
        }

        // Clone query to calculate total sum without pagination
        $totalImporte = $query->clone()->sum('importe_total');

        $perPage = $request->query('per_page', 15);
        $pagos = $query->latest('pagos_docentes.id')->paginate($perPage);

        // Format response with computed fields
        // Recover legacy upload names in one query for the entire page.
        $pagoIds = $pagos->getCollection()->pluck('id');
        $expedienteIds = $pagos->getCollection()->flatMap(fn ($pago) => $pago->expedientes->pluck('id'));
        $uploads = FileUpload::query()->where('status', 'completed')
            ->where(function ($query) use ($pagoIds, $expedienteIds) {
                $query->where(function ($q) use ($pagoIds) {
                    $q->where('uploadable_type', PagoDocente::class)->whereIn('uploadable_id', $pagoIds);
                })->orWhere(function ($q) use ($expedienteIds) {
                    $q->where('uploadable_type', Expediente::class)->whereIn('uploadable_id', $expedienteIds);
                });
            })->orderByDesc('id')->get(['id', 'uploadable_type', 'uploadable_id', 'drive_url', 'original_name']);
        $uploadsPorEntidad = $uploads->groupBy(fn ($upload) => $upload->uploadable_type . ':' . $upload->uploadable_id);

        $pagos->getCollection()->transform(function ($pago) use ($uploadsPorEntidad) {
            $primero = $pago->expedientes->sortBy('id')->first();
            $nombreRespuesta = $primero?->documento_respuesta_nombre;
            if (!$nombreRespuesta) {
                $candidatos = collect($uploadsPorEntidad->get(PagoDocente::class . ':' . $pago->id, []));
                foreach ($pago->expedientes as $expediente) {
                    $candidatos = $candidatos->concat($uploadsPorEntidad->get(Expediente::class . ':' . $expediente->id, []));
                }
                $url = $primero?->documento_respuesta_url;
                $nombreRespuesta = $candidatos->when($url, fn ($items) => $items->where('drive_url', $url))
                    ->sortByDesc(fn ($item) => $item->id)->first()?->original_name;
            }
            $programa = $pago->programa;
            if (!$programa) {
                // Obtener programa que coincida con el periodo del pago, o el primero por defecto
                $semestres = $pago->curso?->semestres ?? collect();
                $semestre = $semestres->first(function ($s) use ($pago) {
                    return $s->programa && $s->programa->periodo === $pago->periodo;
                });
                $programa = $semestre ? $semestre->programa : ($semestres->first()?->programa ?? null);
            }
                        return [
                'id' => $pago->id,
                'docente_nombre' => $pago->docente
                    ? ($pago->docente->titulo_profesional ? $pago->docente->titulo_profesional . ' ' : '') .
                    "{$pago->docente->nombres} {$pago->docente->apellido_paterno} {$pago->docente->apellido_materno}"
                    : null,
                'docente_dni' => $pago->docente->dni ?? null,
                'tipo_docente' => $pago->docente->tipo_docente ?? null,
                'curso_nombre' => $pago->curso->nombre ?? null,
                'curso_tipo' => $pago->curso->tipo ?? 'regular',
                'programa_nombre' => $programa ? "{$programa->grado->nombre} en {$programa->nombre}" : null,
                'periodo' => $pago->periodo,
                'numero_horas' => $pago->numero_horas,
                'costo_por_hora' => $pago->costo_por_hora,
                'importe_total' => $pago->importe_total,
                'estado' => $pago->estado,
                'importe_letras' => $pago->importe_letras,
                'numero_oficio_presentacion_facultad' => $pago->numero_oficio_presentacion_facultad,
                'numero_oficio_presentacion_coordinador' => $pago->numero_oficio_presentacion_coordinador,
                'numero_oficio_presentacion_direccion' => $pago->numero_oficio_presentacion_direccion,
                'numero_oficio_conformidad_facultad' => $pago->numero_oficio_conformidad_facultad,
                'numero_oficio_conformidad_coordinador' => $pago->numero_oficio_conformidad_coordinador,
                'numero_oficio_conformidad_direccion' => $pago->numero_oficio_conformidad_direccion,
                'numero_expediente_nota_pago' => $pago->numero_expediente_nota_pago,
                'numero_resolucion_aprobacion' => $pago->numero_resolucion_aprobacion,
                'fecha_resolucion_aprobacion' => $pago->fecha_resolucion_aprobacion,
                'numero_resolucion_pago' => $pago->numero_resolucion_pago,
                'numero_oficio_contabilidad' => $pago->numero_oficio_contabilidad,
                'created_at' => $pago->created_at,
                'updated_at' => $pago->updated_at,
                'facultad_codigo' => $programa->facultad->codigo ?? null,
                'grado_nombre' => $programa->grado->nombre ?? null,
                'documento_respuesta_url' => $primero?->documento_respuesta_url,
                'documento_respuesta_nombre' => $nombreRespuesta,
            ];
        });

        // Return paginated data and total sum
        return response()->json([
            'data' => $pagos,
            'total_importe' => $totalImporte
        ], 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'docente_id' => 'required|exists:docentes,id',
            'curso_id' => 'required|exists:cursos,id',
            'programa_id' => 'nullable|exists:programas,id',
            'periodo' => 'required|string',
            'numero_horas' => 'required|numeric|min:0',
            'costo_por_hora' => 'required|numeric|min:0',
            'horas_teoricas' => 'nullable|numeric|min:0',
            'horas_practicas' => 'nullable|numeric|min:0',
            'costo_hora_teorica' => 'nullable|numeric|min:0',
            'costo_hora_practica' => 'nullable|numeric|min:0',
            'importe_total' => 'required|numeric|min:0',
            'importe_letras' => 'required|string',
            'fechas_ensenanza' => 'required|array',
            'numero_informe_final' => 'nullable|string',
            'numero_informe_final_url' => 'nullable|url',
            'alumno_nombre_completo' => 'nullable|string|max:255',
            'numero_recibo_pago' => 'nullable|string|max:255',
            'fecha_resolucion_aprobacion' => 'nullable|date',
            'nota_pago_2' => 'nullable|string',
            'nota_pago_3' => 'nullable|string',
            'fecha_constancia_pago' => 'nullable|date',
            'fecha_nota_pago' => 'nullable|date',
            'fecha_nota_pago_2' => 'nullable|date',
            'fecha_nota_pago_3' => 'nullable|date',
            'oficio_direccion_exp_docentes' => 'nullable|string',
            'oficio_direccion_exp_docentes_url' => 'nullable|url',
            'numero_oficio_presentacion_direccion' => 'nullable|string',
            'numero_oficio_presentacion_direccion_url' => 'nullable|url',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $pago = PagoDocente::create($request->except('estado'));

        // Update state manually if provided (since it is not in $fillable)
        if ($request->has('estado')) {
            $pago->estado = $request->estado;
            $pago->save();
        }

        return response()->json([
            'message' => 'Pago registrado exitosamente',
            'data' => $pago
        ], 201);
    }



    /**
     * Display the specified resource.
     */
    public function show($id)
    {
        $pago = PagoDocente::with(['docente', 'curso.semestres.programa.facultad', 'curso.semestres.programa.grado', 'programa.facultad', 'programa.grado', 'expedientes'])->findOrFail($id);

        $programa = $pago->programa;
        if (!$programa) {
            // Fallback
            $semestre = $pago->curso->semestres->first(function ($s) use ($pago) {
                return $s->programa && $s->programa->periodo === $pago->periodo;
            });
            $programa = $semestre ? $semestre->programa : ($pago->curso->semestres->first()->programa ?? null);
        }

        $pago->programa_nombre = $programa ? "{$programa->grado->nombre} en {$programa->nombre} ({$programa->periodo})" : null;
        $pago->facultad_codigo = $programa->facultad->codigo ?? null;
        $pago->grado_nombre = $programa->grado->nombre ?? null;

        return response()->json(['data' => $pago], 200);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $pago = PagoDocente::find($id);

        if (!$pago) {
            return response()->json(['message' => 'Pago no encontrado'], 404);
        }

        $validator = Validator::make($request->all(), [
            'docente_id' => 'sometimes|exists:docentes,id',
            'curso_id' => 'sometimes|exists:cursos,id',
            'programa_id' => 'nullable|exists:programas,id',
            'periodo' => 'sometimes|string',
            'numero_horas' => 'sometimes|numeric|min:0',
            'costo_por_hora' => 'sometimes|numeric|min:0',
            'horas_teoricas' => 'nullable|numeric|min:0',
            'horas_practicas' => 'nullable|numeric|min:0',
            'costo_hora_teorica' => 'nullable|numeric|min:0',
            'costo_hora_practica' => 'nullable|numeric|min:0',
            'importe_total' => 'sometimes|numeric|min:0',
            'fecha_resolucion_aprobacion' => 'nullable|date',
            'numero_resolucion_aprobacion' => 'nullable|string',
            'numero_resolucion_pago' => 'nullable|string',
            'fecha_resolucion' => 'nullable|date',
            'numero_oficio_contabilidad' => 'nullable|string',
            'fecha_oficio_contabilidad' => 'nullable|date',
            'director_nombre' => 'nullable|string',
            'coordinador_nombre' => 'nullable|string',
            'oficio_direccion_exp_docentes' => 'nullable|string',
            'oficio_direccion_exp_docentes_url' => 'nullable|url',
            'numero_oficio_presentacion_direccion' => 'nullable|string',
            'numero_oficio_presentacion_direccion_url' => 'nullable|url',
            'numero_informe_final' => 'nullable|string',
            'numero_informe_final_url' => 'nullable|url',
            'alumno_nombre_completo' => 'nullable|string|max:255',
            'numero_recibo_pago' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $pago->fill($request->except('estado'));

        // Update state manually as part of normal field updates
        if ($request->has('estado')) {
            $pago->estado = $request->estado;
        }

        // Verificar si todos los campos requeridos para completar el pago están presentes
        if (
            !empty($pago->orden_servicio) &&
            !empty($pago->acta_conformidad) &&
            !empty($pago->numero_exp_siaf) &&
            !empty($pago->nota_pago) &&
            !empty($pago->fecha_nota_pago) &&
            !empty($pago->fecha_constancia_pago)
        ) {
            $pago->estado = 'completado';
        }

        $pago->save();

        // Sync with Google Sheets
        try {
            // Refrescar el modelo y FORZAR recarga de relaciones (no loadMissing)
            // Esto es importante cuando se cambia docente_id, curso_id, etc.
            $pago->refresh();
            $pago->load(['docente', 'curso.semestres.programa.facultad', 'curso.semestres.programa.grado']);

            $this->googleSheetsService->updatePagoDocente($pago);
        } catch (\Exception $e) {
            Log::error('Error updating Google Sheets from PagoDocenteController: ' . $e->getMessage());
        }

        return response()->json([
            'message' => 'Pago actualizado exitosamente',
            'data' => $pago
        ], 200);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $pago = PagoDocente::find($id);

        if (!$pago) {
            return response()->json(['message' => 'Pago no encontrado'], 404);
        }

        \Illuminate\Support\Facades\DB::beginTransaction();
        try {
            // Load associated expedientes before deleting PagoDocente
            $pago->load('expedientes');
            $expedientes = $pago->expedientes;

            // 1. Unlink and reset status of all related expedientes
            foreach ($expedientes as $expediente) {
                $expediente->update([
                    'pago_docente_id' => null,
                    'estado' => 'pendiente'
                ]);

                // Sync each updated expediente with Google Sheets
                try {
                    $this->googleSheetsService->syncExpediente($expediente, true);
                } catch (\Exception $e) {
                    Log::error('Error syncing expediente to Sheets after PagoDocente deletion: ' . $e->getMessage());
                }
            }

            // 2. Delete the PagoDocente row from Google Sheets
            try {
                $sheetName = $this->googleSheetsService->resolveSheetName($pago);
                $this->googleSheetsService->deleteDataRow($sheetName, $pago->id, env('GOOGLE_SHEETS_PAGOS_ID'));
            } catch (\Exception $e) {
                Log::error('Error deleting PagoDocente from Sheets: ' . $e->getMessage());
            }

            // 3. Soft delete the PagoDocente from database
            $pago->delete();

            \Illuminate\Support\Facades\DB::commit();
            return response()->json(['message' => 'Pago eliminado y expedientes asociados desvinculados exitosamente'], 200);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            return response()->json([
                'message' => 'Error al eliminar el pago',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Buscar docentes con debounce
     */
    public function buscarDocentes(Request $request)
    {
        $query = $request->get('q', '');

        if (strlen($query) < 2) {
            return response()->json(['data' => []], 200);
        }

        $docentes = Docente::where('nombres', 'LIKE', "%{$query}%")
            ->orWhere('apellido_paterno', 'LIKE', "%{$query}%")
            ->orWhere('apellido_materno', 'LIKE', "%{$query}%")
            ->orWhere('dni', 'LIKE', "%{$query}%")
            ->select('id', 'titulo_profesional', 'nombres', 'apellido_paterno', 'apellido_materno', 'dni', 'tipo_docente')
            ->limit(10)
            ->get()
            ->map(function ($docente) {
                $nombreCompleto = ($docente->titulo_profesional ? $docente->titulo_profesional . ' ' : '') .
                    "{$docente->nombres} {$docente->apellido_paterno} {$docente->apellido_materno}";
                return [
                    'id' => $docente->id,
                    'label' => "{$nombreCompleto} - Docente {$docente->tipo_docente}",
                    'tipo_docente' => $docente->tipo_docente,
                ];
            });

        return response()->json(['data' => $docentes], 200);
    }

    /**
     * Buscar programas con debounce
     */
    public function buscarProgramas(Request $request)
    {
        $query = $request->get('q', '');
        $periodo = $request->get('periodo', '');

        if (strlen($query) < 2) {
            return response()->json(['data' => []], 200);
        }

        $programas = Programa::where('nombre', 'LIKE', "%{$query}%");

        if ($periodo) {
            $programas->where('periodo', $periodo);
        }

        $programas = $programas->with('facultad')
            ->select('id', 'nombre', 'periodo', 'facultad_id')
            ->limit(10)
            ->get()
            ->map(function ($programa) {
                return [
                    'id' => $programa->id,
                    'label' => "{$programa->nombre} ({$programa->periodo})",
                    'periodo' => $programa->periodo,
                    'facultad_id' => $programa->facultad_id,
                ];
            });

        return response()->json(['data' => $programas], 200);
    }

    /**
     * Obtener datos completos del programa (facultad, director, coordinador)
     */
    public function obtenerDatosPrograma(string $id)
    {
        $programa = Programa::with(['facultad', 'coordinadores'])->find($id);

        if (!$programa) {
            return response()->json(['message' => 'Programa no encontrado'], 404);
        }

        // Obtener el coordinador activo (sin fecha_fin o fecha_fin futura)
        $coordinador = $programa->coordinadores()
            ->first();

        $datos = [
            'facultad_nombre' => $programa->facultad->nombre ?? null,
            'director_nombre' => $programa->facultad->director_nombre ?? null,
            'coordinador_nombre' => $coordinador ? $coordinador->titulo_profesional . ' ' . $coordinador->nombres . ' ' . $coordinador->apellido_paterno . ' ' . $coordinador->apellido_materno : null,
        ];

        return response()->json(['data' => $datos], 200);
    }

    /**
     * Buscar cursos con debounce
     */
    public function buscarCursos(Request $request)
    {
        $query = $request->get('q', '');
        $facultadCodigo = trim($request->get('facultad_codigo', ''));

        if (strlen($query) < 2) {
            return response()->json(['data' => []], 200);
        }

        $cursosQuery = Curso::with(['semestres.programa.grado', 'semestres.programa.facultad'])
            ->where(function ($q) use ($query) {
                $q->where('nombre', 'LIKE', "%{$query}%")
                    ->orWhere('codigo', 'LIKE', "%{$query}%")
                    ->orWhereHas('semestres.programa', function ($q2) use ($query) {
                        $q2->where('nombre', 'LIKE', "%{$query}%");
                    });
            });

        // Filter by faculty code if provided
        if ($facultadCodigo) {
            $cursosQuery->where(function ($q) use ($facultadCodigo) {
                // Return if it matches the faculty
                $q->whereHas('semestres.programa.facultad', function ($q2) use ($facultadCodigo) {
                    $q2->where('codigo', $facultadCodigo);
                })
                    // OR if the course is global (has no semesters)
                    ->orWhereDoesntHave('semestres');
            });
        }

        $cursos = $cursosQuery->limit(50)->get();
        $resultados = [];

        foreach ($cursos as $curso) {
            if ($curso->semestres->isEmpty()) {
                $resultados[] = [
                    'id' => $curso->id,
                    'original_id' => $curso->id,
                    'label' => "{$curso->nombre} (Curso Global)",
                    'periodo' => 'Global',
                    'programa_id' => null,
                    'semestre_id' => null,
                    'grado_nombre' => '',
                    'tipo' => $curso->tipo,
                ];
            } else {
                foreach ($curso->semestres as $semestre) {
                    $programa = $semestre->programa;

                    // If filtering by faculty, ensure this specific semester's program belongs to the faculty
                    if ($facultadCodigo && ($programa->facultad->codigo ?? '') !== $facultadCodigo) {
                        continue;
                    }

                    $grado = $programa->grado->nombre ?? '';
                    $facultad = $programa->facultad->codigo ?? '';

                    $resultados[] = [
                        'id' => $curso->id . '-' . $semestre->id, // Composite ID
                        'original_id' => $curso->id,
                        'label' => "{$curso->nombre} ({$grado} en {$programa->nombre} - {$semestre->programa->periodo})",
                        'periodo' => $semestre->programa->periodo,
                        'programa_id' => $semestre->programa_id,
                        'semestre_id' => $semestre->id,
                        'grado_nombre' => $grado,
                        'tipo' => $curso->tipo,
                    ];
                }
            }
        }
        return response()->json(['data' => $resultados], 200);
    }

    /**
     * Obtener datos completos del curso (programa, facultad, director, coordinador)
     */
    public function obtenerDatosCurso(string $id)
    {
        // Check if ID is composite (curso_id-semestre_id)
        if (strpos($id, '-') !== false) {
            [$cursoId, $semestreId] = explode('-', $id);
            $curso = Curso::with([
                'semestres' => function ($q) use ($semestreId) {
                    $q->where('semestres.id', $semestreId)->with(['programa.facultad', 'programa.coordinadores']);
                }
            ])->find($cursoId);
        } else {
            $curso = Curso::with(['semestres.programa.facultad', 'semestres.programa.coordinadores', 'semestres.programa.grado'])->find($id);
        }

        if (!$curso) {
            return response()->json(['message' => 'Curso no encontrado'], 404);
        }

        // Obtener el semestre específico o el primero
        $semestre = $curso->semestres->first();

        if (!$semestre) {
            return response()->json([
                'data' => [
                    'programa_id' => null,
                    'programa_nombre' => 'Curso Global',
                    'periodo' => 'Global',
                    'semestre_id' => null,
                    'facultad_nombre' => null,
                    'director_nombre' => null,
                    'coordinador_nombre' => null,
                    'facultad_codigo' => null,
                    'grado_nombre' => null,
                ]
            ], 200);
        }

        $programa = $semestre->programa;

        // Obtener el coordinador activo
        $coordinador = $programa->coordinadores()
            ->wherePivot('fecha_fin', null)
            ->orWherePivot('fecha_fin', '>', now())
            ->first();

        $datos = [
            'programa_id' => $programa->id,
            'programa_nombre' => $programa->grado->nombre . ' en ' . $programa->nombre . ' (' . $programa->periodo . ')',
            'periodo' => $programa->periodo,
            'semestre_id' => $semestre->id,
            'facultad_nombre' => $programa->facultad->nombre ?? null,
            'director_nombre' => $programa->facultad->director_nombre ?? null,
            'coordinador_nombre' => $coordinador ? $coordinador->titulo_profesional . ' ' . $coordinador->nombres . ' ' . $coordinador->apellido_paterno . ' ' . $coordinador->apellido_materno : null,
            'facultad_codigo' => $programa->facultad->codigo ?? null,
            'grado_nombre' => $programa->grado->nombre ?? null,
        ];

        return response()->json(['data' => $datos], 200);
    }

    /**
     * Genera y descarga el documento de resolución
     */
    public function generateResolucion(string $id)
    {
        $pago = PagoDocente::find($id);

        if (!$pago) {
            return response()->json(['message' => 'Pago no encontrado'], 404);
        }

        try {
            $service = new DocumentGeneratorService();
            $filePath = $service->generateResolucion($pago);
            $fileName = basename($filePath);

            return response()->file($filePath, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'Content-Disposition' => "attachment; filename*=UTF-8''" . rawurlencode($fileName),
                'Access-Control-Expose-Headers' => 'Content-Disposition'
            ])->deleteFileAfterSend(true);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Error al generar la resolución',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Genera y descarga el documento de resolución de aceptación (Docentes Externos)
     */
    public function generateResolucionAceptacion(string $id)
    {
        $pago = PagoDocente::find($id);

        if (!$pago) {
            return response()->json(['message' => 'Pago no encontrado'], 404);
        }

        try {
            $service = new DocumentGeneratorService();
            $filePath = $service->generateResolucionAceptacion($pago);
            $fileName = basename($filePath);

            return response()->file($filePath, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'Content-Disposition' => "attachment; filename*=UTF-8''" . rawurlencode($fileName),
                'Access-Control-Expose-Headers' => 'Content-Disposition'
            ])->deleteFileAfterSend(true);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Error al generar la resolución de desarrollo de curso',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Genera y descarga el oficio de contabilidad
     */
    public function generateOficioContabilidad(string $id)
    {
        $pago = PagoDocente::find($id);

        if (!$pago) {
            return response()->json(['message' => 'Pago no encontrado'], 404);
        }

        try {
            $service = new DocumentGeneratorService();
            $filePath = $service->generateOficioContabilidad($pago);
            $fileName = basename($filePath);

            return response()->file($filePath, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'Content-Disposition' => "attachment; filename*=UTF-8''" . rawurlencode($fileName),
                'Access-Control-Expose-Headers' => 'Content-Disposition'
            ])->deleteFileAfterSend(true);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Error al generar el oficio',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Genera y descarga el documento de términos de referencia
     */
    public function generateTerminosReferencia(string $id)
    {
        $pago = PagoDocente::with('docente')->find($id);

        if (!$pago) {
            return response()->json(['message' => 'Pago no encontrado'], 404);
        }

        // Validación de condiciones
        $tipoDocente = $pago->docente->tipo_docente ?? '';
        if (!str_contains($tipoDocente, 'externo')) {
            return response()->json(['message' => 'Solo se pueden generar términos de referencia para docentes externos.'], 400);
        }

        if (empty($pago->numero_resolucion_aprobacion)) {
            return response()->json(['message' => 'El pago debe contar con el número de resolución de aprobación registrado.'], 400);
        }

        try {
            $service = new DocumentGeneratorService();
            $filePath = $service->generateTerminosReferencia($pago);
            $fileName = basename($filePath);

            return response()->file($filePath, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'Content-Disposition' => "attachment; filename*=UTF-8''" . rawurlencode($fileName),
                'Access-Control-Expose-Headers' => 'Content-Disposition'
            ])->deleteFileAfterSend(true);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Error al generar los términos de referencia',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Exportar pagos a Excel
     */
    public function exportExcel(Request $request)
    {
        $filters = $request->all();
        $fileName = 'pagos_docentes_' . date('Y-m-d_H-i-s') . '.xlsx';

        return Excel::download(new PagoDocenteExport($filters), $fileName);
    }

    /**
     * Generar reporte Excel por programa
     */
    public function reportePrograma(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'programa_id' => 'required|exists:programas,id',
            'periodo' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $programaId = $request->programa_id;
        $periodo = $request->periodo;

        $programa = \App\Models\Programa::with('grado')->find($programaId);
        $gradoNombre = $programa->grado->nombre ?? '';
        $programaNombre = $gradoNombre . ' en ' . $programa->nombre;
        $fileName = 'Reporte_' . str_replace(' ', '_', $programaNombre) . '_' . date('Y-m-d') . '.xlsx';

        return Excel::download(new ReporteProgramaExport($programaId, $periodo), $fileName);
    }

    /**
     * Generar reporte Excel de prestadores de cuarta categoria por mes y año
     */
    public function reportePrestadorCuartaCategoria(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'month' => 'required|integer|between:1,12',
            'year' => 'required|integer|min:2000|max:2100',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $month = intval($request->month);
        $year = intval($request->year);

        $meses = [
            1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
            5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
            9 => 'Setiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
        ];
        $nombreMes = $meses[$month] ?? 'Mayo';

        $fileName = 'Reporte_Cuarta_Categoria_' . str_replace(' ', '_', $nombreMes) . '_' . $year . '.xlsx';

        return Excel::download(new \App\Exports\ReportePrestadorCuartaCategoriaExport($month, $year), $fileName);
    }

    /**
     * Generar reporte Excel de Cursos Dirigidos
     */
    public function reporteCursosDirigidos(Request $request)
    {
        $periodo = $request->periodo;
        $programaId = $request->programa_id;

        $fileName = 'Reporte_Cursos_Dirigidos_' . date('Y-m-d') . '.xlsx';

        return Excel::download(new \App\Exports\ReporteCursosDirigidosExport($periodo, $programaId), $fileName);
    }

    protected $googleSheetsService;

    public function __construct(\App\Services\GoogleSheetsService $googleSheetsService)
    {
        $this->googleSheetsService = $googleSheetsService;
    }

    /**
     * Enviar pago a Google Sheets
     */
    /**
     * Enviar pago a Google Sheets
     */
    public function enviarASheets(string $id)
    {
        $pago = PagoDocente::with(['docente', 'curso.semestres.programa.facultad', 'curso.semestres.programa.grado'])->find($id);

        if (!$pago) {
            return response()->json(['message' => 'Pago no encontrado'], 404);
        }

        try {
            $this->googleSheetsService->appendPagoDocente($pago);
            return response()->json(['message' => 'Enviado a Google Sheets exitosamente'], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Error al enviar a Google Sheets',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update estado of pago docente
     */
    public function actualizarEstado(Request $request, string $id)
    {
        $pago = \App\Models\PagoDocente::find($id);

        if (!$pago) {
            return response()->json(['message' => 'Pago docente no encontrado'], 404);
        }

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'estado' => 'required|in:pendiente,en_proceso,completado,rechazado,sin_efecto',
            'file' => 'nullable|file|max:256000',
            'file_upload_uuid' => 'nullable|uuid|exists:file_uploads,uuid',
            'motivo_sin_efecto' => 'required_if:estado,sin_efecto|nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $directUpload = null;
        if ($request->filled('file_upload_uuid')) {
            $directUpload = \App\Models\FileUpload::where('uuid', $request->file_upload_uuid)
                ->where('uploadable_type', \App\Models\PagoDocente::class)
                ->where('uploadable_id', $pago->id)
                ->where('status', 'uploading')
                ->first();
            if (!$directUpload) {
                return response()->json(['message' => 'La sesión de carga no corresponde a este pago.'], 422);
            }
        }

        // Handle motivo_sin_efecto on related expedientes
        if ($request->estado === 'sin_efecto') {
            foreach ($pago->expedientes as $expediente) {
                $expediente->update(['motivo_sin_efecto' => $request->motivo_sin_efecto]);
            }
        } else {
            // Clear motivo when changing away from sin_efecto
            foreach ($pago->expedientes as $expediente) {
                if ($expediente->motivo_sin_efecto) {
                    $expediente->update(['motivo_sin_efecto' => null]);
                }
            }
        }

        $pago->estado = $request->estado;
        $pago->save();

        // If file is provided, save locally and dispatch background upload
        $uploadUuid = null;
        if ($directUpload) {
            $uploadUuid = $directUpload->uuid;
        } elseif ($request->hasFile('file')) {
            try {
                $file = $request->file('file');

                // Save file locally
                $tempPath = $file->store('temp-uploads', 'local');

                // Create FileUpload tracking record
                $fileUpload = \App\Models\FileUpload::create([
                    'uploadable_type' => 'App\\Models\\PagoDocente',
                    'uploadable_id' => $pago->id,
                    'status' => 'pending',
                    'local_path' => $tempPath,
                    'original_name' => $file->getClientOriginalName(),
                ]);

                $uploadUuid = $fileUpload->uuid;

                // Dispatch background job
                \App\Jobs\UploadFileToDriveJob::dispatch($fileUpload->id);

            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('Exception saving temp file in PagoDocenteController: ' . $e->getMessage());
            }
        }

        $pago->load('expedientes');

        // Sync with Google Sheets
        try {
            $this->googleSheetsService->updatePagoDocente($pago);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Error updating PagoDocente in Sheets: ' . $e->getMessage());
        }

        $response = [
            'message' => 'Estado actualizado exitosamente',
            'data' => $pago,
        ];

        if ($uploadUuid) {
            $response['upload_uuid'] = $uploadUuid;
            $response['message'] = 'Estado actualizado. El archivo se está cargando directamente a Google Drive.';
        }

        return response()->json($response);
    }

    public function getPeriodos()
    {
        $periodosPagos = PagoDocente::whereNotNull('periodo')->where('periodo', '!=', '')->distinct()->pluck('periodo')->toArray();
        $periodosProgramas = \App\Models\Programa::whereNotNull('periodo')->where('periodo', '!=', '')->distinct()->pluck('periodo')->toArray();

        $merged = array_unique(array_merge($periodosPagos, $periodosProgramas));
        usort($merged, function ($a, $b) {
            return strcmp($b, $a);
        });

        return response()->json(['data' => array_values($merged)]);
    }
}
