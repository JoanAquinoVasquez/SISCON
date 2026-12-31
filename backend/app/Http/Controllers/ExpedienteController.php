<?php

namespace App\Http\Controllers;

use App\Models\Expediente;
use App\Models\Docente;
use App\Models\Curso;
use App\Models\PagoDocente;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class ExpedienteController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    protected $googleSheetsService;

    public function __construct(\App\Services\GoogleSheetsService $googleSheetsService)
    {
        $this->googleSheetsService = $googleSheetsService;
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Expediente::with(['user:id,name,email', 'docente', 'curso', 'pagoDocente.expedientes', 'devolucion.expedientes', 'programa.grado', 'pagoCoordinador.coordinador', 'pagoCoordinador.programa', 'semestre.programa.grado']);

        // Search by multiple fields including relations (numero_documento, remitente, docente, curso, programa, etc.)
        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                // Main table fields
                $q->where('numero_documento', 'LIKE', "%{$search}%")
                    ->orWhere('numero_expediente_mesa_partes', 'LIKE', "%{$search}%")
                    ->orWhere('remitente', 'LIKE', "%{$search}%")
                    ->orWhere('tipo_asunto', 'LIKE', "%{$search}%")
                    ->orWhere('descripcion_asunto', 'LIKE', "%{$search}%")
                    ->orWhereHas('user', function ($qUser) use ($search) {
                        $qUser->where('name', 'LIKE', "%{$search}%")
                            ->orWhere('email', 'LIKE', "%{$search}%");
                    })
                    // Related: Docente
                    ->orWhereHas('docente', function ($qDocente) use ($search) {
                        $qDocente->where('nombres', 'LIKE', "%{$search}%")
                            ->orWhere('apellido_paterno', 'LIKE', "%{$search}%")
                            ->orWhere('apellido_materno', 'LIKE', "%{$search}%")
                            ->orWhereRaw("CONCAT_WS(' ', nombres, apellido_paterno, apellido_materno) LIKE ?", ["%{$search}%"])
                            ->orWhereRaw("CONCAT_WS(' ', apellido_paterno, apellido_materno, nombres) LIKE ?", ["%{$search}%"]);
                    })
                    // Related: Curso
                    ->orWhereHas('curso', function ($qCurso) use ($search) {
                        $qCurso->where('nombre', 'LIKE', "%{$search}%")
                            ->orWhere('codigo', 'LIKE', "%{$search}%");
                    })
                    // Related: Programa/Grado
                    ->orWhereHas('semestre.programa', function ($qPrograma) use ($search) {
                        $qPrograma->where('nombre', 'LIKE', "%{$search}%")
                            ->orWhereHas('grado', function ($qGrado) use ($search) {
                                $qGrado->where('nombre', 'LIKE', "%{$search}%");
                            });
                    })
                    // Related: Estado de Pago
                    ->orWhereHas('pagoDocente', function ($qPago) use ($search) {
                        $qPago->where('estado', 'LIKE', "%{$search}%");
                    });
            });
        }

        // Filter by tipo_asunto
        if ($request->has('tipo_asunto') && $request->tipo_asunto) {
            $query->where('tipo_asunto', $request->tipo_asunto);
        }

        // Filter by fecha range
        if ($request->has('fecha_desde') && $request->fecha_desde) {
            $query->where('fecha_mesa_partes', '>=', $request->fecha_desde);
        }
        if ($request->has('fecha_hasta') && $request->fecha_hasta) {
            $query->where('fecha_mesa_partes', '<=', $request->fecha_hasta);
        }

        // Filter by estado (main table)
        if ($request->has('estado') && $request->estado) {
            $query->where('estado', $request->estado);
        }

        // Filter by tipo_curso (regular vs dirigido)
        if ($request->has('tipo_curso') && $request->tipo_curso && $request->tipo_curso !== 'todos') {
            $query->whereHas('curso', function ($q) use ($request) {
                $q->where('tipo', $request->tipo_curso);
            });
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->integer('user_id'));
        }

        $perPage = $request->query('per_page', 15);
        $expedientes = $query->latest()->paginate($perPage);

        // Format response
        $expedientes->getCollection()->transform(function ($expediente) {
            $programa = $expediente->programa ?? ($expediente->semestre->programa ?? null);

            return [
                'id' => $expediente->id,
                'user' => $expediente->user ? [
                    'id' => $expediente->user->id,
                    'name' => $expediente->user->name,
                    'email' => $expediente->user->email,
                ] : null,
                'numero_expediente_mesa_partes' => $expediente->numero_expediente_mesa_partes,
                'numero_documento' => $expediente->numero_documento,
                'fecha_mesa_partes' => $expediente->fecha_mesa_partes,
                'fecha_recepcion_contabilidad' => $expediente->fecha_recepcion_contabilidad,
                'remitente' => $expediente->remitente,
                'tipo_asunto' => $expediente->tipo_asunto,
                'descripcion_asunto' => $expediente->descripcion_asunto,
                'docente_nombre' => $expediente->docente
                    ? "{$expediente->docente->nombres} {$expediente->docente->apellido_paterno} {$expediente->docente->apellido_materno}"
                    : null,
                'docente_titulo_profesional' => $expediente->docente->titulo_profesional ?? null,
                'curso_nombre' => $expediente->curso->nombre ?? null,
                'curso_tipo' => $expediente->curso->tipo ?? 'regular',
                'alumno_nombre_completo' => $expediente->alumno_nombre_completo,
                'numero_recibo_pago' => $expediente->numero_recibo_pago,
                'programa_nombre' => $programa->nombre ?? null,
                'grado_nombre' => $programa->grado->nombre ?? null,
                'periodo' => $programa->periodo ?? null,
                'estado' => $expediente->estado,
                'comentario_estado' => $expediente->comentario_estado,
                'documento_respuesta_url' => $expediente->documento_respuesta_url,
                'documento_respuesta_nombre' => $expediente->documento_respuesta_nombre,
                'estado_pago' => $expediente->tipo_asunto === 'devolucion'
                    ? ($expediente->devolucion->estado ?? null)
                    : ($expediente->pagoDocente->estado ?? null),
                'pago_docente_id' => $expediente->pago_docente_id,
                'pago_coordinador_id' => $expediente->pago_coordinador_id,
                'pago_coordinador_nombre' => $expediente->pagoCoordinador?->coordinador?->nombre_completo,
                'pago_coordinador_estado' => $expediente->pago_coordinador_id ? 'pendiente' : null,
                'devolucion_id' => $expediente->devolucion->id ?? null,
                'persona_devolucion' => $expediente->tipo_asunto === 'devolucion' ? ($expediente->devolucion->persona ?? $expediente->persona_devolucion ?? null) : null,
                'tipo_devolucion' => $expediente->tipo_asunto === 'devolucion' ? ($expediente->devolucion->tipo_devolucion ?? $expediente->tipo_devolucion ?? null) : null,
                'importe_devolucion' => $expediente->tipo_asunto === 'devolucion' ? ($expediente->devolucion->importe ?? $expediente->importe_devolucion ?? null) : null,
                'numero_voucher' => $expediente->tipo_asunto === 'devolucion' ? ($expediente->devolucion->numero_voucher ?? $expediente->numero_voucher ?? null) : null,
                'numero_oficio_direccion' => $expediente->tipo_asunto === 'devolucion' ? ($expediente->devolucion->numero_oficio_direccion ?? null) : null,
                'created_at' => $expediente->created_at,
                'updated_at' => $expediente->updated_at,
                'motivo_sin_efecto' => $expediente->motivo_sin_efecto,
            ];
        });

        return response()->json($expedientes, 200);
    }

    public function usuariosRegistradores()
    {
        $users = User::withTrashed()
            ->whereIn('id', Expediente::withTrashed()->whereNotNull('user_id')->select('user_id')->distinct())
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return response()->json($users);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'numero_expediente_mesa_partes' => 'nullable|string',
            'numero_documento' => 'required|string',
            'fecha_mesa_partes' => 'required|date',
            'fecha_recepcion_contabilidad' => 'required|date',
            'remitente' => 'required|string',
            'tipo_asunto' => 'required|in:descripcion,presentacion,conformidad,devolucion,certificado_estudios,otros',
            'descripcion_asunto' => 'nullable|string',
            // Validación para flujo normal (un solo docente-curso)
            'docente_id' => 'nullable|exists:docentes,id',
            'curso_id' => 'nullable|exists:cursos,id',
            'semestre_id' => 'nullable|exists:semestres,id',
            'fechas_ensenanza' => 'nullable|array',
            'pago_coordinador_id' => 'nullable|exists:pagos_coordinadores,id',
            // Validación para múltiples docentes-cursos
            'docentes_cursos' => 'nullable|array',
            'docentes_cursos.*.docente_id' => 'required_with:docentes_cursos|exists:docentes,id',
            'docentes_cursos.*.curso_id' => 'required_with:docentes_cursos|exists:cursos,id',
            'docentes_cursos.*.semestre_id' => 'nullable|exists:semestres,id',
            'docentes_cursos.*.fechas_ensenanza' => 'required_with:docentes_cursos|array',
            'docentes_cursos.*.numero_oficio_presentacion_coordinador' => 'nullable|string',
            'docentes_cursos.*.numero_oficio_conformidad_coordinador' => 'nullable|string',
            'numero_oficio_conformidad_facultad' => 'nullable|string',
            'alumno_nombre_completo' => 'nullable|string|max:255',
            'numero_recibo_pago' => 'nullable|string|max:255',
            'docentes_cursos.*.alumno_nombre_completo' => 'nullable|string|max:255',
            'docentes_cursos.*.numero_recibo_pago' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        DB::beginTransaction();
        try {
            // Verificar si viene array de docentes_cursos (múltiples)
            if ($request->has('docentes_cursos') && is_array($request->docentes_cursos) && count($request->docentes_cursos) > 0) {
                // Flujo múltiple: crear un expediente por cada docente-curso
                $expedientes = [];

                foreach ($request->docentes_cursos as $dc) {
                    // Preparar datos del expediente
                    $expedienteData = [
                        'numero_expediente_mesa_partes' => $request->numero_expediente_mesa_partes,
                        'numero_documento' => $request->numero_documento,
                        'fecha_mesa_partes' => $request->fecha_mesa_partes,
                        'fecha_recepcion_contabilidad' => $request->fecha_recepcion_contabilidad,
                        'remitente' => $request->remitente,
                        'tipo_asunto' => $request->tipo_asunto,
                        'descripcion_asunto' => $request->descripcion_asunto,
                        'docente_id' => $dc['docente_id'],
                        'curso_id' => $dc['curso_id'],
                        'semestre_id' => $dc['semestre_id'],
                        'fechas_ensenanza' => $dc['fechas_ensenanza'],
                        'alumno_nombre_completo' => $dc['alumno_nombre_completo'] ?? null,
                        'numero_recibo_pago' => $dc['numero_recibo_pago'] ?? null,
                        'user_id' => auth()->id(),
                    ];

                    // Agregar campos específicos según tipo
                    // Extraer datos que no van en la tabla expedientes
                    $oficioPresentacionCoordinador = null;
                    $oficioConformidadCoordinador = null;
                    $oficioConformidadFacultad = null;

                    if ($request->tipo_asunto === 'presentacion') {
                        $oficioPresentacionCoordinador = $dc['numero_oficio_presentacion_coordinador'] ?? null;
                    } elseif ($request->tipo_asunto === 'conformidad') {
                        $oficioConformidadCoordinador = $dc['numero_oficio_conformidad_coordinador'] ?? null;
                        $oficioConformidadFacultad = $request->numero_oficio_conformidad_facultad;
                    }

                    $expediente = Expediente::create($expedienteData);

                    // Procesar auto-linking según tipo de asunto
                    $pago = null;
                    switch ($expediente->tipo_asunto) {
                        case 'presentacion':
                            $pago = $expediente->procesarPresentacion($oficioPresentacionCoordinador);
                            break;
                        case 'conformidad':
                            $pago = $expediente->procesarConformidad($oficioConformidadCoordinador, $oficioConformidadFacultad);
                            break;
                    }

                    $this->reconcileCounterpartPayment($expediente);
                    $pago = $expediente->pago_docente_id ? PagoDocente::find($expediente->pago_docente_id) : $pago;

                    $expedientes[] = $expediente->load(['docente', 'curso', 'pagoDocente']);

                    // Guardar en Google Sheets (Expediente)
                    $this->saveToGoogleSheets($expediente);

                    // Guardar en Google Sheets (Pago Docente) si corresponde
                    if ($pago) {
                        try {
                            // Usar updatePagoDocente para que busque si ya existe (por ID) y actualice, 
                            // o agregue si es nuevo. Esto evita duplicados en 'conformidad'.
                            $this->googleSheetsService->updatePagoDocente($pago);
                        } catch (\Exception $e) {
                            // Log error but don't fail the request
                            \Illuminate\Support\Facades\Log::error('Error sending PagoDocente to Sheets: ' . $e->getMessage());
                        }
                    }
                }

                DB::commit();

                return response()->json([
                    'message' => count($expedientes) . ' expediente(s) registrado(s) exitosamente',
                    'data' => $expedientes,
                    'multiple' => true
                ], 201);
            } else {
                // Flujo normal: un solo expediente
                // Filtrar datos que no son del modelo Expediente
                $data = $request->except([
                    'numero_oficio_presentacion_coordinador',
                    'numero_oficio_conformidad_coordinador',
                    'docentes_cursos'
                ]);

                $data['user_id'] = auth()->id();

                $expediente = Expediente::create($data);

                // Procesar auto-linking según tipo de asunto
                $pago = null;
                switch ($expediente->tipo_asunto) {
                    case 'presentacion':
                        $pago = $expediente->procesarPresentacion($request->numero_oficio_presentacion_coordinador);
                        break;
                    case 'conformidad':
                        $pago = $expediente->procesarConformidad(
                            $request->numero_oficio_conformidad_coordinador,
                            $request->numero_oficio_conformidad_facultad
                        );
                        break;
                    case 'resolucion':
                        $expediente->procesarResolucion();
                        break;
                    case 'devolucion':
                        $expediente->procesarDevolucion();
                        break;
                }

                $this->reconcileCounterpartPayment($expediente);
                $pago = $expediente->pago_docente_id ? PagoDocente::find($expediente->pago_docente_id) : $pago;

                DB::commit();

                // Guardar en Google Sheets (Expediente)
                $this->saveToGoogleSheets($expediente);

                // Guardar en Google Sheets (Pago Docente) si corresponde
                if ($pago) {
                    try {
                        // Usar updatePagoDocente para manejar actualizaciones (conformidad) y nuevos (presentación)
                        $this->googleSheetsService->updatePagoDocente($pago);
                    } catch (\Exception $e) {
                        \Illuminate\Support\Facades\Log::error('Error sending PagoDocente to Sheets: ' . $e->getMessage());
                    }
                }

                return response()->json([
                    'message' => 'Expediente registrado exitosamente',
                    'data' => $expediente->load(['docente', 'curso', 'pagoDocente']),
                    'multiple' => false
                ], 201);
            }
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Error al registrar expediente',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /** Keep a presentation and its matching conformity on the same payment. */
    private function reconcileCounterpartPayment(Expediente $expediente): void
    {
        if (!in_array($expediente->tipo_asunto, ['presentacion', 'conformidad'], true)
            || !$expediente->docente_id || !$expediente->curso_id || !$expediente->semestre_id) {
            return;
        }

        $semestre = \App\Models\Semestre::with('programa')->find($expediente->semestre_id);
        if (!$semestre || !$semestre->programa) {
            return;
        }

        $tipoComplementario = $expediente->tipo_asunto === 'presentacion' ? 'conformidad' : 'presentacion';
        $complementario = Expediente::where('tipo_asunto', $tipoComplementario)
            ->where('docente_id', $expediente->docente_id)
            ->where('curso_id', $expediente->curso_id)
            ->whereHas('semestre.programa', function ($query) use ($semestre) {
                $query->where('programas.id', $semestre->programa->id)
                    ->where('periodo', $semestre->programa->periodo);
            })
            ->orderBy('id')
            ->first();

        if (!$complementario) {
            return;
        }

        $pagoActual = $expediente->pago_docente_id ? PagoDocente::find($expediente->pago_docente_id) : null;
        $pagoPareja = PagoDocente::find($complementario->pago_docente_id);
        if (!$pagoActual && !$pagoPareja) {
            return;
        }

        // Prefer the payment already containing the complementary expediente.
        $pagoPrincipal = $pagoPareja ?: $pagoActual;
        if ($pagoActual && $pagoPareja && $pagoActual->id !== $pagoPareja->id) {
            foreach ((new PagoDocente())->getFillable() as $campo) {
                if (in_array($campo, ['docente_id', 'curso_id', 'programa_id', 'periodo'], true)) {
                    continue;
                }
                if (empty($pagoPrincipal->{$campo}) && !empty($pagoActual->{$campo})) {
                    $pagoPrincipal->{$campo} = $pagoActual->{$campo};
                }
            }
            $pagoPrincipal->save();
            DB::table('expedientes')->where('pago_docente_id', $pagoActual->id)
                ->update(['pago_docente_id' => $pagoPrincipal->id]);

            try {
                $sheets = app(\App\Services\GoogleSheetsService::class);
                $pagoDuplicado = PagoDocente::with(['docente', 'curso.semestres.programa.facultad', 'curso.semestres.programa.grado'])
                    ->find($pagoActual->id);
                if ($pagoDuplicado) {
                    $sheets->deleteDataRow(
                        $sheets->resolveSheetName($pagoDuplicado),
                        $pagoDuplicado->id,
                        env('GOOGLE_SHEETS_PAGOS_ID')
                    );
                }
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('Error deleting merged PagoDocente row from Sheets: ' . $e->getMessage());
            }

            $pagoActual->delete();
        } elseif (!$pagoActual || !$pagoPareja) {
            DB::table('expedientes')->where('id', $expediente->id)
                ->update(['pago_docente_id' => $pagoPrincipal->id]);
        }

        $expediente->pago_docente_id = $pagoPrincipal->id;
        if ($expediente->estado === 'pendiente') {
            $expediente->estado = 'en_proceso';
        }
        $expediente->save();
        if ((int) $complementario->pago_docente_id !== (int) $pagoPrincipal->id) {
            $complementario->update(['pago_docente_id' => $pagoPrincipal->id]);
        }
    }

    private function saveToGoogleSheets($expediente, $isUpdate = false)
    {
        $this->googleSheetsService->syncExpediente($expediente, $isUpdate);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $expediente = Expediente::with(['docente', 'curso', 'pagoDocente', 'pagoCoordinador.coordinador', 'pagoCoordinador.programa', 'semestre.programa.grado', 'devolucion.programa.grado'])->findOrFail($id);

        return response()->json(['data' => $expediente], 200);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $expediente = Expediente::find($id);

        if (!$expediente) {
            return response()->json(['message' => 'Expediente no encontrado'], 404);
        }

        $validator = Validator::make($request->all(), [
            'numero_expediente_mesa_partes' => 'sometimes|nullable|string',
            'numero_documento' => 'sometimes|string',
            'fecha_mesa_partes' => 'sometimes|date',
            'fecha_recepcion_contabilidad' => 'sometimes|date',
            'remitente' => 'sometimes|string',
            'tipo_asunto' => 'sometimes|in:descripcion,presentacion,conformidad,devolucion,certificado_estudios,otros',
            'descripcion_asunto' => 'sometimes|nullable|string',
            'docente_id' => 'sometimes|nullable|exists:docentes,id',
            'curso_id' => 'sometimes|nullable|exists:cursos,id',
            'semestre_id' => 'sometimes|nullable|exists:semestres,id',
            'fechas_ensenanza' => 'sometimes|nullable|array',
            'pago_coordinador_id' => 'sometimes|nullable|exists:pagos_coordinadores,id',
            'numero_oficio_presentacion_coordinador' => 'sometimes|nullable|string',
            'numero_oficio_presentacion_facultad' => 'sometimes|nullable|string',
            'numero_oficio_conformidad_coordinador' => 'sometimes|nullable|string',
            'numero_oficio_conformidad_facultad' => 'sometimes|nullable|string',
            'alumno_nombre_completo' => 'sometimes|nullable|string|max:255',
            'numero_recibo_pago' => 'sometimes|nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        DB::beginTransaction();
        try {
            // Guardar datos anteriores para detectar cambios
            $pagoAnterior = $expediente->pago_docente_id;

            // Filtrar datos que no son del modelo Expediente
            $data = $request->except([
                'numero_oficio_presentacion_coordinador',
                'numero_oficio_presentacion_facultad',
                'numero_oficio_conformidad_coordinador',
                'numero_oficio_conformidad_facultad',
            ]);

            $expediente->update($data);

            // Re-procesar si es presentación o conformidad (incluso si no tiene pago vinculado)
            if (in_array($expediente->tipo_asunto, ['presentacion', 'conformidad'])) {

                if ($expediente->tipo_asunto === 'presentacion') {
                    // Re-evaluar vinculación basada en docente, curso y periodo
                    if ($pagoAnterior) {
                        // Verificar si el pago anterior aún existe
                        $pagoAnteriorObj = PagoDocente::find($pagoAnterior);

                        if ($pagoAnteriorObj) {
                            $semestre = \App\Models\Semestre::with('programa')->find($expediente->semestre_id);
                            if ($semestre && $semestre->programa) {
                                $periodo = $semestre->programa->periodo;

                                $mismoDocenteCurso = $pagoAnteriorObj->docente_id == $expediente->docente_id && $pagoAnteriorObj->curso_id == $expediente->curso_id && $pagoAnteriorObj->periodo === $periodo && $pagoAnteriorObj->programa_id == $semestre->programa->id;

                                if ($mismoDocenteCurso) {
                                    // Sigue siendo válido -> Actualizar
                                    $updateData = [
                                        'numero_oficio_presentacion_facultad' => $expediente->numero_documento,
                                        'numero_oficio_presentacion_coordinador' => $request->numero_oficio_presentacion_coordinador,
                                        'fecha_mesa_partes' => $expediente->fecha_mesa_partes,
                                    ];

                                    if (empty($pagoAnteriorObj->fechas_ensenanza) && !empty($expediente->fechas_ensenanza)) {
                                        $updateData['fechas_ensenanza'] = $expediente->fechas_ensenanza;
                                    }

                                    $pagoAnteriorObj->update($updateData);
                                } else {
                                    // Buscar otro coincidente por docente, curso, periodo
                                    $pagoCoincidente = PagoDocente::where('docente_id', $expediente->docente_id)
                                        ->where('curso_id', $expediente->curso_id)
                                        ->where('periodo', $periodo)
                                        ->where('programa_id', $semestre->programa->id)
                                        ->first();

                                    if ($pagoCoincidente) {
                                        // Capturar datos financieros antes de limpiar/borrar el anterior (solo si es presentacion)
                                        $datosFinancieros = [
                                            'numero_horas' => $pagoAnteriorObj->numero_horas,
                                            'costo_por_hora' => $pagoAnteriorObj->costo_por_hora,
                                            'importe_total' => $pagoAnteriorObj->importe_total,
                                            'importe_letras' => $pagoAnteriorObj->importe_letras,
                                        ];

                                        // Limpiar anterior relacionado a presentacion
                                        $pagoAnteriorObj->update([
                                            'numero_oficio_presentacion_facultad' => null,
                                            'numero_oficio_presentacion_coordinador' => null,
                                        ]);

                                        // Eliminar huérfano si no tiene expedientes
                                        $countExp = DB::table('expedientes')->where('pago_docente_id', $pagoAnteriorObj->id)->where('id', '!=', $expediente->id)->count();
                                        if ($countExp === 0) {
                                            try {
                                                $appSheet = app(\App\Services\GoogleSheetsService::class);
                                                $otherFull = PagoDocente::with(['docente', 'curso.semestres.programa.facultad', 'curso.semestres.programa.grado'])->find($pagoAnteriorObj->id);
                                                if ($otherFull) {
                                                    $sheetName = $appSheet->resolveSheetName($otherFull);
                                                    $appSheet->deleteDataRow($sheetName, $pagoAnteriorObj->id, env('GOOGLE_SHEETS_PAGOS_ID'));
                                                }
                                            } catch (\Exception $e) {
                                                \Illuminate\Support\Facades\Log::error('Error deleting orphaned row from sheets: ' . $e->getMessage());
                                            }
                                            $pagoAnteriorObj->delete();
                                        }

                                        // Vincular y transferir datos financieros
                                        $updateData = [
                                            'numero_oficio_presentacion_facultad' => $expediente->numero_documento,
                                            'numero_oficio_presentacion_coordinador' => $request->numero_oficio_presentacion_coordinador,
                                        ];

                                        if (empty($pagoCoincidente->fechas_ensenanza) && !empty($expediente->fechas_ensenanza)) {
                                            $updateData['fechas_ensenanza'] = $expediente->fechas_ensenanza;
                                        }

                                        // Solo transferir si el coincidente tiene 0 y el anterior tenia algo
                                        if ($pagoCoincidente->importe_total == 0 && $datosFinancieros['importe_total'] > 0) {
                                            $updateData = array_merge($updateData, $datosFinancieros);
                                        }

                                        $pagoCoincidente->update($updateData);

                                        \Illuminate\Support\Facades\DB::table('expedientes')->where('id', $expediente->id)->update(['pago_docente_id' => $pagoCoincidente->id]);
                                        $expediente->pago_docente_id = $pagoCoincidente->id;
                                    } else {
                                        // Capturar datos financieros
                                        $datosFinancieros = [
                                            'numero_horas' => $pagoAnteriorObj->numero_horas,
                                            'costo_por_hora' => $pagoAnteriorObj->costo_por_hora,
                                            'importe_total' => $pagoAnteriorObj->importe_total,
                                            'importe_letras' => $pagoAnteriorObj->importe_letras,
                                        ];

                                        // Ninguno coincide -> Limpiar anterior y crear nuevo (vía procesarPresentacion)
                                        $pagoAnteriorObj->update([
                                            'numero_oficio_presentacion_facultad' => null,
                                            'numero_oficio_presentacion_coordinador' => null,
                                        ]);

                                        $countExp = DB::table('expedientes')->where('pago_docente_id', $pagoAnteriorObj->id)->where('id', '!=', $expediente->id)->count();
                                        if ($countExp === 0) {
                                            try {
                                                $appSheet = app(\App\Services\GoogleSheetsService::class);
                                                $otherFull = PagoDocente::with(['docente', 'curso.semestres.programa.facultad', 'curso.semestres.programa.grado'])->find($pagoAnteriorObj->id);
                                                if ($otherFull) {
                                                    $sheetName = $appSheet->resolveSheetName($otherFull);
                                                    $appSheet->deleteDataRow($sheetName, $pagoAnteriorObj->id, env('GOOGLE_SHEETS_PAGOS_ID'));
                                                }
                                            } catch (\Exception $e) {
                                                \Illuminate\Support\Facades\Log::error('Error deleting orphaned row from sheets: ' . $e->getMessage());
                                            }
                                            $pagoAnteriorObj->delete();
                                        }

                                        \Illuminate\Support\Facades\DB::table('expedientes')->where('id', $expediente->id)->update(['pago_docente_id' => null]);
                                        $expediente->pago_docente_id = null;
                                        $nuevoPago = $expediente->procesarPresentacion($request->numero_oficio_presentacion_coordinador);

                                        // Transferir datos financieros al nuevo pago
                                        if ($nuevoPago && $datosFinancieros['importe_total'] > 0) {
                                            $nuevoPago->update($datosFinancieros);
                                        }
                                    }
                                }
                            }
                        } else {
                            $expediente->pago_docente_id = null;
                            $expediente->save();
                            $expediente->procesarPresentacion($request->numero_oficio_presentacion_coordinador);
                        }
                    } else {
                        // No tenía pago vinculado -> Crear/Vincular
                        $expediente->procesarPresentacion($request->numero_oficio_presentacion_coordinador);
                    }
                } elseif ($expediente->tipo_asunto === 'conformidad') {
                    // Re-evaluar vinculación basada en docente, curso y periodo
                    if ($pagoAnterior) {
                        // Verificar si el pago anterior aún existe
                        $pagoAnteriorObj = PagoDocente::find($pagoAnterior);

                        if ($pagoAnteriorObj) {
                            // Pago anterior existe → Re-evaluar vinculación
                            $semestre = \App\Models\Semestre::with('programa')->find($expediente->semestre_id);
                            if ($semestre && $semestre->programa) {
                                $periodo = $semestre->programa->periodo;

                                $mismoDocenteCurso = $pagoAnteriorObj->docente_id == $expediente->docente_id && $pagoAnteriorObj->curso_id == $expediente->curso_id && $pagoAnteriorObj->periodo === $periodo && $pagoAnteriorObj->programa_id == $semestre->programa->id;

                                if ($mismoDocenteCurso) {
                                    // El pago anterior sigue siendo válido -> Actualizarlo
                                    $updateData = [
                                        'numero_oficio_conformidad_direccion' => $expediente->numero_documento,
                                        'numero_oficio_conformidad_coordinador' => $request->numero_oficio_conformidad_coordinador,
                                        'numero_oficio_conformidad_facultad' => $request->numero_oficio_conformidad_facultad,
                                        'alumno_nombre_completo' => $expediente->alumno_nombre_completo,
                                        'numero_recibo_pago' => $expediente->numero_recibo_pago,
                                        'estado' => 'en_proceso',
                                    ];

                                    if (empty($pagoAnteriorObj->fechas_ensenanza) && !empty($expediente->fechas_ensenanza)) {
                                        $updateData['fechas_ensenanza'] = $expediente->fechas_ensenanza;
                                    }

                                    $pagoAnteriorObj->update($updateData);
                                    // No es necesario cambiar pago_docente_id
                                } else {
                                    // El pago anterior ya no coincide -> Buscar otro por docente, curso, periodo
                                    $pagoCoincidente = PagoDocente::where('docente_id', $expediente->docente_id)
                                        ->where('curso_id', $expediente->curso_id)
                                        ->where('periodo', $periodo)
                                        ->where('programa_id', $semestre->programa->id)
                                        ->first();

                                    if ($pagoCoincidente) {
                                        // Cambió de pago → Desvincular anterior
                                        $pagoAnteriorObj->update([
                                            'numero_oficio_conformidad_direccion' => null,
                                            'numero_oficio_conformidad_coordinador' => null,
                                            'numero_oficio_conformidad_facultad' => null,
                                        ]);

                                        // Eliminar huérfano si no tiene expedientes
                                        $countExp = DB::table('expedientes')->where('pago_docente_id', $pagoAnteriorObj->id)->where('id', '!=', $expediente->id)->count();
                                        if ($countExp === 0) {
                                            try {
                                                $appSheet = app(\App\Services\GoogleSheetsService::class);
                                                $otherFull = PagoDocente::with(['docente', 'curso.semestres.programa.facultad', 'curso.semestres.programa.grado'])->find($pagoAnteriorObj->id);
                                                if ($otherFull) {
                                                    $sheetName = $appSheet->resolveSheetName($otherFull);
                                                    $appSheet->deleteDataRow($sheetName, $pagoAnteriorObj->id, env('GOOGLE_SHEETS_PAGOS_ID'));
                                                }
                                            } catch (\Exception $e) {
                                                \Illuminate\Support\Facades\Log::error('Error deleting orphaned row from sheets: ' . $e->getMessage());
                                            }
                                            $pagoAnteriorObj->delete();
                                        }

                                        // Vincular al nuevo pago
                                        $updateData = [
                                            'numero_oficio_conformidad_direccion' => $expediente->numero_documento,
                                            'numero_oficio_conformidad_coordinador' => $request->numero_oficio_conformidad_coordinador,
                                            'numero_oficio_conformidad_facultad' => $request->numero_oficio_conformidad_facultad,
                                            'alumno_nombre_completo' => $expediente->alumno_nombre_completo,
                                            'numero_recibo_pago' => $expediente->numero_recibo_pago,
                                            'estado' => 'en_proceso',
                                        ];

                                        if (empty($pagoCoincidente->fechas_ensenanza) && !empty($expediente->fechas_ensenanza)) {
                                            $updateData['fechas_ensenanza'] = $expediente->fechas_ensenanza;
                                        }

                                        $pagoCoincidente->update($updateData);

                                        // Force update using DB facade
                                        \Illuminate\Support\Facades\DB::table('expedientes')->where('id', $expediente->id)->update(['pago_docente_id' => $pagoCoincidente->id]);
                                        $expediente->pago_docente_id = $pagoCoincidente->id;
                                    } else {
                                        // No encontró coincidencia → Desvincular anterior
                                        $pagoAnteriorObj->update([
                                            'numero_oficio_conformidad_direccion' => null,
                                            'numero_oficio_conformidad_coordinador' => null,
                                            'numero_oficio_conformidad_facultad' => null,
                                        ]);

                                        $countExp = DB::table('expedientes')->where('pago_docente_id', $pagoAnteriorObj->id)->where('id', '!=', $expediente->id)->count();
                                        if ($countExp === 0) {
                                            try {
                                                $appSheet = app(\App\Services\GoogleSheetsService::class);
                                                $otherFull = PagoDocente::with(['docente', 'curso.semestres.programa.facultad', 'curso.semestres.programa.grado'])->find($pagoAnteriorObj->id);
                                                if ($otherFull) {
                                                    $sheetName = $appSheet->resolveSheetName($otherFull);
                                                    $appSheet->deleteDataRow($sheetName, $pagoAnteriorObj->id, env('GOOGLE_SHEETS_PAGOS_ID'));
                                                }
                                            } catch (\Exception $e) {
                                                \Illuminate\Support\Facades\Log::error('Error deleting orphaned row from sheets: ' . $e->getMessage());
                                            }
                                            $pagoAnteriorObj->delete();
                                        }

                                        // Force update using DB facade to null
                                        \Illuminate\Support\Facades\DB::table('expedientes')->where('id', $expediente->id)->update(['pago_docente_id' => null]);
                                        $expediente->pago_docente_id = null;
                                        // Esto creará uno nuevo o se asociará
                                        $expediente->procesarConformidad(
                                            $request->numero_oficio_conformidad_coordinador,
                                            $request->numero_oficio_conformidad_facultad
                                        );
                                    }
                                }
                            }
                        } else {
                            // Pago anterior fue eliminado → Limpiar referencia y re-procesar
                            $expediente->pago_docente_id = null;
                            $expediente->save();
                            $expediente->procesarConformidad(
                                $request->numero_oficio_conformidad_coordinador,
                                $request->numero_oficio_conformidad_facultad
                            );
                        }
                    } else {
                        // No tenía pago vinculado → Procesar conformidad
                        $expediente->procesarConformidad(
                            $request->numero_oficio_conformidad_coordinador,
                            $request->numero_oficio_conformidad_facultad
                        );
                    }
                }
            }

            if (in_array($expediente->tipo_asunto, ['presentacion', 'conformidad'], true)) {
                $this->reconcileCounterpartPayment($expediente);
            }

            // Sync Expediente with Google Sheets
            try {
                $this->saveToGoogleSheets($expediente, true);
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('Error updating Expediente in Sheets: ' . $e->getMessage());
            }

            // Sync with Google Sheets if a PagoDocente is linked
            if ($expediente->pago_docente_id) {
                $pago = PagoDocente::with(['docente', 'curso.semestres.programa.facultad', 'curso.semestres.programa.grado', 'programa.facultad', 'programa.grado'])
                    ->find($expediente->pago_docente_id);

                if ($pago) {
                    // Refrescar el modelo y FORZAR recarga de relaciones
                    $pago->refresh();
                    $pago->load(['docente', 'curso.semestres.programa.facultad', 'curso.semestres.programa.grado', 'programa.facultad', 'programa.grado']);

                    try {
                        $this->googleSheetsService->updatePagoDocente($pago);
                    } catch (\Exception $e) {
                        \Illuminate\Support\Facades\Log::error('Error sending PagoDocente to Sheets on update: ' . $e->getMessage());
                    }
                }
            }

            DB::commit();
            return response()->json([
                'message' => 'Expediente actualizado exitosamente',
                'data' => $expediente->load(['docente', 'curso', 'pagoDocente'])
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Error al actualizar expediente',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $expediente = Expediente::find($id);

        if (!$expediente) {
            return response()->json(['message' => 'Expediente no encontrado'], 404);
        }

        DB::beginTransaction();
        try {
            $pagoDocenteId = $expediente->pago_docente_id;
            $devolucionId = $expediente->devolucion_id;

            // 1. Soft delete the expediente from database
            $expediente->delete();

            // 2. Delete the expediente row from Google Sheets
            try {
                $googleSheetsService = app(\App\Services\GoogleSheetsService::class);
                $googleSheetsService->deleteDataRow('2026-EXP-SISCON', $expediente->id);
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('Error deleting Expediente from Sheets: ' . $e->getMessage());
            }

            // 3. Handle associated PagoDocente if exists
            if ($pagoDocenteId) {
                // Check if there are other active expedientes linked to the same PagoDocente
                $hasOtherExpedientes = Expediente::where('pago_docente_id', $pagoDocenteId)->exists();

                if (!$hasOtherExpedientes) {
                    $pagoDocente = PagoDocente::find($pagoDocenteId);
                    if ($pagoDocente) {
                        // Delete the PagoDocente row from Google Sheets
                        try {
                            $googleSheetsService = app(\App\Services\GoogleSheetsService::class);
                            $sheetName = $googleSheetsService->resolveSheetName($pagoDocente);
                            $googleSheetsService->deleteDataRow($sheetName, $pagoDocente->id, env('GOOGLE_SHEETS_PAGOS_ID'));
                        } catch (\Exception $e) {
                            \Illuminate\Support\Facades\Log::error('Error deleting PagoDocente from Sheets: ' . $e->getMessage());
                        }

                        // Soft delete the PagoDocente from database
                        $pagoDocente->delete();
                    }
                } else {
                    // If other expedientes are still active, sync the updated PagoDocente state to Google Sheets
                    $pagoDocente = PagoDocente::find($pagoDocenteId);
                    if ($pagoDocente) {
                        try {
                            $googleSheetsService = app(\App\Services\GoogleSheetsService::class);
                            $googleSheetsService->updatePagoDocente($pagoDocente);
                        } catch (\Exception $e) {
                            \Illuminate\Support\Facades\Log::error('Error updating PagoDocente in Sheets after expediente deletion: ' . $e->getMessage());
                        }
                    }
                }
            }

            // 4. Handle associated Devolucion if exists
            if ($devolucionId) {
                // Check if there are other active expedientes linked to the same Devolucion
                $hasOtherDevoluciones = Expediente::where('devolucion_id', $devolucionId)->exists();

                if (!$hasOtherDevoluciones) {
                    $devolucion = \App\Models\Devolucion::find($devolucionId);
                    if ($devolucion) {
                        // Soft delete the Devolucion from database
                        $devolucion->delete();
                    }
                }
            }

            DB::commit();
            return response()->json(['message' => 'Expediente y dependencias procesadas/eliminadas exitosamente'], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Error al eliminar el expediente',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Change the state of the expediente and optionally upload a response document link.
     */
    public function cambiarEstado(Request $request, string $id)
    {
        $expediente = Expediente::find($id);

        if (!$expediente) {
            return response()->json(['message' => 'Expediente no encontrado'], 404);
        }

        $validator = Validator::make($request->all(), [
            'estado' => 'required|string',
            'documento_respuesta_url' => 'nullable|string',
            'file' => 'nullable|file|max:256000',
            'file_upload_uuid' => 'nullable|uuid|exists:file_uploads,uuid',
            'motivo_sin_efecto' => 'required_if:estado,sin_efecto|nullable|string|max:1000',
            'comentario_estado' => 'nullable|string|max:5000',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $pagoDocenteIdAnterior = $expediente->pago_docente_id;
        $pagoDocenteAnterior = $pagoDocenteIdAnterior
            ? \App\Models\PagoDocente::find($pagoDocenteIdAnterior)
            : null;
        $pagoEstabaCompletado = $pagoDocenteAnterior?->estado === 'completado';
        $data = [
            'estado' => $request->estado,
            'comentario_estado' => $request->comentario_estado,
        ];

        // Handle motivo_sin_efecto
        if ($request->estado === 'sin_efecto') {
            $data['motivo_sin_efecto'] = $request->motivo_sin_efecto;
            // Un expediente sin efecto deja de formar parte del pago docente asociado.
            $data['pago_docente_id'] = null;
        } else {
            // Clear motivo when changing away from sin_efecto
            $data['motivo_sin_efecto'] = null;
        }

        $uploadUuid = null;

        if ($request->filled('file_upload_uuid')) {
            $fileUpload = \App\Models\FileUpload::where('uuid', $request->file_upload_uuid)
                ->where('uploadable_type', Expediente::class)
                ->where('uploadable_id', $expediente->id)
                ->where('status', 'uploading')
                ->first();
            if (!$fileUpload) {
                return response()->json(['message' => 'La sesión de carga no corresponde a este expediente.'], 422);
            }
            $uploadUuid = $fileUpload->uuid;
        } elseif ($request->hasFile('file')) {
            try {
                $file = $request->file('file');

                // Save file locally in temp-uploads folder
                $tempPath = $file->store('temp-uploads', 'local');

                // Create FileUpload tracking record
                $fileUpload = \App\Models\FileUpload::create([
                    'uploadable_type' => 'App\\Models\\Expediente',
                    'uploadable_id' => $expediente->id,
                    'status' => 'pending',
                    'local_path' => $tempPath,
                    'original_name' => $file->getClientOriginalName(),
                    'metadata' => [
                        'pago_docente_id' => $expediente->pago_docente_id,
                    ],
                ]);

                $uploadUuid = $fileUpload->uuid;

                // Dispatch background job
                \App\Jobs\UploadFileToDriveJob::dispatch($fileUpload->id);

            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('Exception saving temp file in ExpedienteController: ' . $e->getMessage());
                return response()->json([
                    'message' => 'Error al guardar el archivo temporalmente: ' . $e->getMessage()
                ], 500);
            }
        } elseif ($request->filled('documento_respuesta_url')) {
            $data['documento_respuesta_url'] = $request->documento_respuesta_url;
        }

        $expediente->update($data);

        // Sync related Pago with Sheets if it exists
        if ($pagoDocenteIdAnterior) {
            $pago = \App\Models\PagoDocente::find($pagoDocenteIdAnterior);
            if ($pago) {
                // Si ya no queda otro expediente vigente del mismo tipo, limpiar sus
                // datos operativos del pago. En pagos completados se preservan.
                $camposExpediente = match ($expediente->tipo_asunto) {
                    'presentacion' => [
                        'numero_oficio_presentacion_facultad' => null,
                        'numero_oficio_presentacion_facultad_url' => null,
                        'numero_oficio_presentacion_coordinador' => null,
                        'numero_oficio_presentacion_coordinador_url' => null,
                        'fecha_mesa_partes' => null,
                    ],
                    'conformidad' => [
                        'numero_oficio_conformidad_direccion' => null,
                        'numero_oficio_conformidad_direccion_url' => null,
                        'numero_oficio_conformidad_coordinador' => null,
                        'numero_oficio_conformidad_coordinador_url' => null,
                        'numero_oficio_conformidad_facultad' => null,
                        'numero_oficio_conformidad_facultad_url' => null,
                    ],
                    default => [],
                };

                if (
                    $request->estado === 'sin_efecto'
                    && !$pagoEstabaCompletado
                    && $camposExpediente
                    && !$pago->expedientes()
                        ->where('tipo_asunto', $expediente->tipo_asunto)
                        ->where('estado', '!=', 'sin_efecto')
                        ->exists()
                ) {
                    $pago->update($camposExpediente);
                }

                // Al desvincular el último expediente, guardar el estado en el
                // propio pago para que no vuelva a aparecer como pendiente.
                if ($request->estado === 'sin_efecto' && !$pago->expedientes()->exists()) {
                    $pago->update([
                        'estado' => $pagoEstabaCompletado ? 'completado' : 'sin_efecto',
                        'motivo_sin_efecto' => $pagoEstabaCompletado
                            ? $pago->motivo_sin_efecto
                            : $request->motivo_sin_efecto,
                    ]);
                }

                try {
                    $googleSheetsService = app(\App\Services\GoogleSheetsService::class);
                    $googleSheetsService->updatePagoDocente($pago);
                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::error('Error updating PagoDocente in Sheets after estado sync: ' . $e->getMessage());
                }
            }
        }

        // Sync Expediente with Google Sheets
        try {
            $this->saveToGoogleSheets($expediente, true);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Error updating Expediente in Sheets: ' . $e->getMessage());
        }

        $response = [
            'message' => 'Estado actualizado exitosamente',
            'data' => $expediente,
        ];

        if ($uploadUuid) {
            $response['upload_uuid'] = $uploadUuid;
            $response['message'] = 'Estado actualizado. El archivo se está cargando directamente a Google Drive.';
        }

        return response()->json($response, 200);
    }

    /**
     * Extract unique month-year combinations from a date array
     * Returns array of "YYYY-MM" strings
     */
    private function extractMonthsYearsFromArray($fechas)
    {
        // Handle JSON string input
        if (is_string($fechas)) {
            $fechas = json_decode($fechas, true);
        }

        // Handle null or empty array
        if (!is_array($fechas) || empty($fechas)) {
            return [];
        }

        $monthsYears = [];
        foreach ($fechas as $fecha) {
            // Extract YYYY-MM from date string
            $date = \Carbon\Carbon::parse($fecha);
            $monthYear = $date->format('Y-m');
            if (!in_array($monthYear, $monthsYears)) {
                $monthsYears[] = $monthYear;
            }
        }

        sort($monthsYears);
        return $monthsYears;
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
            ->select('id', 'nombres', 'apellido_paterno', 'apellido_materno', 'dni', 'tipo_docente')
            ->limit(10)
            ->get()
            ->map(function ($docente) {
                return [
                    'id' => $docente->id,
                    'label' => "{$docente->nombres} {$docente->apellido_paterno} {$docente->apellido_materno} - Docente {$docente->tipo_docente}",
                    'tipo_docente' => $docente->tipo_docente,
                ];
            });

        return response()->json(['data' => $docentes], 200);
    }

    /**
     * Buscar cursos con debounce
     */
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
                    ->orWhere('codigo', 'LIKE', "%{$query}%");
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

        $cursos = $cursosQuery->limit(10)
            ->get()
            ->map(function ($curso) {
                $semestre = $curso->semestres->first();

                if (!$semestre) {
                    return [
                        'id' => $curso->id,
                        'label' => "{$curso->nombre} (Curso Global)",
                        'periodo' => 'Global',
                        'programa_id' => null,
                        'semestre_id' => null,
                    ];
                }

                $programa = $semestre->programa;
                $grado = $programa->grado->nombre ?? '';
                $facultad = $programa->facultad->codigo ?? '';

                return [
                    'id' => $curso->id,
                    'label' => "{$curso->nombre} ({$grado} en {$programa->nombre} - {$semestre->programa->periodo}) [{$facultad}]",
                    'periodo' => $semestre->programa->periodo,
                    'programa_id' => $semestre->programa_id,
                    'semestre_id' => $semestre->id,
                ];
            })
            ->filter();

        return response()->json(['data' => $cursos->values()], 200);
    }

    /**
     * Buscar directores de facultades para remitente
     */
    public function buscarDirectores(Request $request)
    {
        $search = trim($request->get('q', ''));
        if (empty($search))
            return response()->json(['data' => []]);

        $directores = [];

        // Usamos un Switch o If/Else estrictos para los casos especiales
        // Esto evita que "DGA/UA" active también a "DGA-UNPRG"
        if (preg_match('/\\bFIQIA-D\\b/i', $search) || stripos($search, 'FIQIA') !== false) {
            $directores[] = [
                'id' => 'fiqia_directora',
                'label' => 'Dra. Doyle Isabel Benel Fernández - Directora de la Facultad de Ingeniería Química e Industrias Alimentarias (FIQIA)',
                'nombre' => 'Dra. Doyle Isabel Benel Fernández',
                'codigo' => 'FIQIA',
            ];
        } elseif (stripos($search, '-R') !== false || stripos($search, 'Rectorado') !== false) {
            $directores[] = [
                'id' => 'dr_loayza',
                'label' => 'Dr. Carlos Adolfo Loayza Rivas - Rector',
                'nombre' => 'Dr. Carlos Adolfo Loayza Rivas',
            ];
        } elseif (stripos($search, '-UT') !== false || stripos($search, 'Unidad de Tesorería') !== false) {
            $directores[] = [
                'id' => 'mg_damian',
                'label' => 'Mg. José Damían Sandoval - Jefe de la Unidad de Tesorería (UT)',
                'nombre' => 'Mg. José Damían Sandoval',
            ];
        } elseif (stripos($search, 'DGA/UA') !== false || stripos($search, 'Abastecimiento') !== false) {
            $directores[] = [
                'id' => 'mg_yalta',
                'label' => 'Mg. Juan Fernando Yalta Vallejos - Director de Unidad de Abastecimiento (UA)',
                'nombre' => 'Mg. Juan Fernando Yalta Vallejos',
            ];
        } elseif (stripos($search, 'FCCBB/D') !== false || stripos($search, 'Ciencias Biológicas') !== false) {
            $directores[] = [
                'id' => 'dr_vargas',
                'label' => 'Dr. César Alfredo Vargas Rosado - Decano de la Facultad de Ciencias Biológicas y Ambientales (FCCBB)',
                'nombre' => 'Dr. César Alfredo Vargas Rosado',
            ];
        } elseif (stripos($search, 'OTI-UNPRG') !== false || stripos($search, 'OTI') !== false) {
            $directores[] = [
                'id' => 'ing_ruiz',
                'label' => 'Ing. Carlos Heriberto Ruiz Oliva - Jefe de la Oficina de Tecnologías de la Información (OTI)',
                'nombre' => 'Ing. Carlos Heriberto Ruiz Oliva',
            ];
        } elseif (stripos($search, 'OPP-UM') !== false || stripos($search, 'Modernización') !== false) {
            $directores[] = [
                'id' => 'mg_horna',
                'label' => 'Mg. Milagros del Pilar Horna Oliva - Jefa de la Unidad de Modernización (UM)',
                'nombre' => 'Mg. Milagros del Pilar Horna Oliva',
            ];
        } elseif (stripos($search, '-I-EPG') !== false) {
            // Al ser un ELSEIF, si ya entró en DGA/UA, no entrará aquí
            $directores[] = [
                'id' => 'lic_gloria',
                'label' => 'Lic. Gloria Margot Arévalo Luna - Unidad de Idiomas EPG',
                'nombre' => 'Lic. Gloria Margot Arévalo Luna',
            ];
        } elseif (stripos($search, 'DGA-UNPRG') !== false) {
            // Al ser un ELSEIF, si ya entró en DGA/UA, no entrará aquí
            $directores[] = [
                'id' => 'mg_carranza',
                'label' => 'Mg. José Luis Carranza García - Director de Dirección General de Administración (DGA)',
                'nombre' => 'Mg. José Luis Carranza García',
            ];
        } elseif (stripos($search, 'DGA-URH') !== false || stripos($search, 'Recursos') !== false) {
            $directores[] = [
                'id' => 'ing_castanieda',
                'label' => 'Ing. Ángel Castañeda Castañeda - Unidad de Recursos Humanos (URH)',
                'nombre' => 'Ing. Ángel Castañeda Castañeda',
            ];
        } elseif (stripos($search, '-EPG') !== false || stripos($search, 'Posgrado') !== false) {
            $directores[] = [
                'id' => 'epg_director',
                'label' => 'Dr. Luis Jaime Collantes Santisteban - Director de Escuela de Posgrado (EPG)',
                'nombre' => 'Dr. Luis Jaime Collantes Santisteban',
            ];
        } elseif (stripos($search, 'UNPRG-UC') !== false || stripos($search, 'Unidad de Contabilidad') !== false) {
            $directores[] = [
                'id' => 'uc_jefa',
                'label' => 'CPC. Gisela Oliva Vasquez - Jefa de la Unidad de Contabilidad (UC)',
                'nombre' => 'CPC. Gisela Oliva Vasquez',
            ];
        } elseif (stripos($search, 'UPP') !== false || stripos($search, 'Unidad de Planeamiento y Presupuesto') !== false) {
            $directores[] = [
                'id' => 'opp_jefe',
                'label' => 'Msc. Richar Néstor Piscoya Olivos - Jefe de la Unidad de Planeamiento y Presupuesto (UPP)',
                'nombre' => 'Msc. Richar Néstor Piscoya Olivos',
            ];
        } elseif (stripos($search, 'SG') !== false || stripos($search, 'Secretaría General') !== false) {
            $directores[] = [
                'id' => 'sg_jefa',
                'label' => 'Dra. Diana Elizabeth Guerrero López - Secretaría General (SG)',
                'nombre' => 'Dra. Diana Elizabeth Guerrero López',
            ];
        }

        // Solo si no es un caso especial, buscamos en Facultades
        if (empty($directores)) {
            $facultades = \App\Models\Facultad::where(function ($query) use ($search) {
                $query->where('codigo', 'LIKE', "%{$search}%") // Mantiene la búsqueda normal (si usuario escribe solo "FICSA")
                    ->orWhereRaw("? LIKE CONCAT('%', codigo, '%')", [$search]); // Búsqueda inversa (si usuario pega el Oficio completo)
            })
                ->orWhere('nombre', 'LIKE', "%{$search}%")
                ->get();

            foreach ($facultades as $f) {
                $directores[] = [
                    'id' => 'facultad_' . $f->id,
                    'label' => $f->director_nombre . ' - Director(a) de ' . $f->nombre,
                    'nombre' => $f->director_nombre,
                    'codigo' => $f->codigo,
                ];
            }
        }

        return response()->json(['data' => $directores]);
    }

    public function exportExcel(Request $request)
    {
        $filters = $request->all();
        $fileName = 'expedientes_' . date('Y-m-d_H-i-s') . '.xlsx';

        return \Maatwebsite\Excel\Facades\Excel::download(new \App\Exports\ExpedienteExport($filters), $fileName);
    }
}
