<?php

namespace App\Http\Controllers;

use App\Models\PagoCoordinador;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class PagoCoordinadorController extends Controller
{
    public function index(Request $request)
    {
        $query = PagoCoordinador::with(['coordinador', 'programa.grado', 'expedientes'])
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = $request->string('search')->toString();
                $q->whereHas('coordinador', function ($coordinador) use ($term) {
                    $coordinador->where('nombres', 'like', "%{$term}%")
                        ->orWhere('apellido_paterno', 'like', "%{$term}%")
                        ->orWhere('apellido_materno', 'like', "%{$term}%");
                })->orWhereHas('expedientes', function ($expediente) use ($term) {
                    $expediente->where('numero_expediente_mesa_partes', 'like', "%{$term}%")
                        ->orWhere('numero_documento', 'like', "%{$term}%");
                });
            });

        return response()->json($query->latest()->paginate($request->integer('per_page', 15)));
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'coordinador_id' => 'required|exists:coordinadores,id',
            'programa_id' => 'required|exists:programas,id',
            'mes' => 'required|string|max:30',
            'anio' => 'required|integer|min:2000|max:2100',
            'importe' => 'nullable|numeric|min:0',
            'detalle_cursos' => 'nullable|array',
            'detalle_cursos.*.curso_id' => 'nullable|exists:cursos,id',
            'detalle_cursos.*.nombre' => 'required_with:detalle_cursos|string',
            'detalle_cursos.*.fechas' => 'nullable|array',
            'es_excepcional' => 'sometimes|boolean',
            'estado' => 'sometimes|in:pendiente,en_proceso,completado',
            'expediente' => 'nullable|array',
            'expediente.numero_expediente_mesa_partes' => 'required_with:expediente|string',
            'expediente.numero_documento' => 'required_with:expediente|string',
            'expediente.fecha_mesa_partes' => 'required_with:expediente|date',
            'expediente.fecha_recepcion_contabilidad' => 'required_with:expediente|date',
            'expediente.remitente' => 'required_with:expediente|string',
            'numero_resolucion' => 'nullable|string',
            'registro_siaf' => 'nullable|string',
            'pedido_servicio' => 'nullable|string',
            'recibo_honorarios' => 'nullable|string',
            'nce' => 'nullable|string',
            'orden_servicio' => 'nullable|string',
            'comprobante_pago' => 'nullable|string',
            'nota_abono' => 'nullable|string',
        ]);
        if ($validator->fails()) return response()->json(['errors' => $validator->errors()], 422);

        $pago = DB::transaction(function () use ($request) {
            $pago = PagoCoordinador::create($request->except('expediente'));
            if ($request->filled('expediente')) {
                $pago->expedientes()->create($request->input('expediente') + [
                    'tipo_asunto' => 'descripcion',
                    'descripcion_asunto' => 'Pago excepcional de coordinador. Detalle de cursos registrado en el pago.',
                    'programa_id' => $pago->programa_id,
                ]);
            }
            return $pago;
        });
        return response()->json(['data' => $pago->load(['coordinador', 'programa', 'expedientes'])], 201);
    }

    public function show(string $id)
    {
        $pago = PagoCoordinador::with(['coordinador', 'programa.grado', 'expedientes'])->findOrFail($id);
        return response()->json(['data' => $pago]);
    }

    public function update(Request $request, string $id)
    {
        $pago = PagoCoordinador::findOrFail($id);
        $validator = Validator::make($request->all(), [
            'coordinador_id' => 'sometimes|exists:coordinadores,id',
            'programa_id' => 'sometimes|exists:programas,id',
            'mes' => 'sometimes|string|max:30',
            'anio' => 'sometimes|integer|min:2000|max:2100',
            'importe' => 'sometimes|nullable|numeric|min:0',
            'detalle_cursos' => 'sometimes|nullable|array',
            'detalle_cursos.*.curso_id' => 'nullable|exists:cursos,id',
            'detalle_cursos.*.nombre' => 'required_with:detalle_cursos|string',
            'detalle_cursos.*.fechas' => 'nullable|array',
            'es_excepcional' => 'sometimes|boolean',
            'estado' => 'sometimes|in:pendiente,en_proceso,completado',
            'expediente' => 'sometimes|array',
            'expediente.numero_expediente_mesa_partes' => 'required_with:expediente|string',
            'expediente.numero_documento' => 'required_with:expediente|string',
            'expediente.fecha_mesa_partes' => 'required_with:expediente|date',
            'expediente.fecha_recepcion_contabilidad' => 'required_with:expediente|date',
            'expediente.remitente' => 'required_with:expediente|string',
        ]);
        if ($validator->fails()) return response()->json(['errors' => $validator->errors()], 422);
        DB::transaction(function () use ($request, $pago) {
            $pago->update($request->except('expediente'));
            if ($request->filled('expediente')) {
                $pago->expedientes()->updateOrCreate([], $request->input('expediente') + [
                    'tipo_asunto' => 'descripcion',
                    'descripcion_asunto' => 'Pago excepcional de coordinador. Detalle de cursos registrado en el pago.',
                    'programa_id' => $pago->programa_id,
                ]);
            }
        });
        return response()->json(['data' => $pago->load(['coordinador', 'programa', 'expedientes'])]);
    }

    public function destroy(string $id)
    {
        PagoCoordinador::findOrFail($id)->delete();
        return response()->json(['message' => 'Pago de coordinador eliminado']);
    }

    public function byCoordinador(string $coordinadorId)
    {
        return response()->json(PagoCoordinador::with(['programa', 'expedientes'])
            ->where('coordinador_id', $coordinadorId)->latest()->paginate(15));
    }

    public function byPrograma(string $programaId)
    {
        return response()->json(PagoCoordinador::with(['coordinador', 'expedientes'])
            ->where('programa_id', $programaId)->latest()->paginate(15));
    }
}
