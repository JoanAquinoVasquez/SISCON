<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PagoDocente extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'pagos_docentes';
    
    protected $appends = [
        'estado',
        'es_interno',
        'es_externo',
        'documento_respuesta_url',
        'documento_respuesta_nombre',
    ];
    
    protected static function booted()
    {
        static::creating(function ($pago) {
            $pago->director_epg_nombre ??= 'Dr. Luis Jaime Collantes Santisteban';
        });

        static::saving(function ($pago) {
            // Si tiene horas teóricas o prácticas (caso FE), el número total de horas es la suma
            if ($pago->horas_teoricas > 0 || $pago->horas_practicas > 0) {
                $pago->numero_horas = ($pago->horas_teoricas ?? 0) + ($pago->horas_practicas ?? 0);
            }
        });
    }

    protected $fillable = [
        'docente_id',
        'curso_id',
        'programa_id',
        'periodo',
        'estado',
        'motivo_sin_efecto',
        'facultad_nombre',
        'director_nombre',
        'coordinador_nombre',
        'numero_horas',
        'costo_por_hora',
        'horas_teoricas',
        'horas_practicas',
        'costo_hora_teorica',
        'costo_hora_practica',
        'importe_total',
        'importe_letras',
        'fechas_ensenanza',
        'alumno_nombre_completo',
        'numero_recibo_pago',
        'numero_informe_final',
        'numero_informe_final_url',
        // Documentos internos
        'numero_oficio_presentacion_facultad',
        'numero_oficio_presentacion_facultad_url',
        'numero_oficio_presentacion_coordinador',
        'numero_oficio_presentacion_coordinador_url',
        'numero_oficio_presentacion_direccion',
        'numero_oficio_conformidad_facultad',
        'numero_oficio_conformidad_facultad_url',
        'numero_oficio_conformidad_coordinador',
        'numero_oficio_conformidad_coordinador_url',
        'numero_oficio_conformidad_direccion',
        'numero_oficio_conformidad_direccion_url',
        'oficio_direccion_exp_docentes',
        'oficio_direccion_exp_docentes_url',
        'numero_resolucion_aprobacion',
        'fecha_resolucion_aprobacion',
        'numero_resolucion_pago',
        'numero_resolucion_url',
        'fecha_resolucion',
        'numero_oficio_contabilidad',
        'numero_oficio_contabilidad_url',
        'fecha_oficio_contabilidad',
        // Documentos externos
        'tiene_retencion_8_porciento',
        'numero_recibo_honorario',
        'numero_recibo_honorario_url',
        'fecha_recibo_honorario',
        'numero_pedido_servicio',
        'numero_pedido_servicio_url',
        // Doc Recibido
        'numero_expediente_nota_pago',
        'numero_expediente_nota_pago_url',
        'orden_servicio',
        'acta_conformidad',
        'numero_exp_siaf',
        'nota_pago',
        'fecha_mesa_partes',
        'nota_pago_2',
        'nota_pago_3',
        'fecha_constancia_pago',
        'fecha_nota_pago',
        'fecha_nota_pago_2',
        'fecha_nota_pago_3',
    ];

    protected $casts = [
        'numero_horas' => 'decimal:2',
        'costo_por_hora' => 'decimal:2',
        'horas_teoricas' => 'decimal:2',
        'horas_practicas' => 'decimal:2',
        'costo_hora_teorica' => 'decimal:2',
        'costo_hora_practica' => 'decimal:2',
        'importe_total' => 'decimal:2',
        'fechas_ensenanza' => 'array',
        'tiene_retencion_8_porciento' => 'boolean',
        'fecha_resolucion_aprobacion' => 'date',
        'fecha_resolucion' => 'date',
        'fecha_recibo_honorario' => 'date',
        'fecha_oficio_contabilidad' => 'date',
        'fecha_mesa_partes' => 'date',
        'fecha_constancia_pago' => 'date',
        'fecha_nota_pago' => 'date',
        'fecha_nota_pago_2' => 'date',
        'fecha_nota_pago_3' => 'date',
    ];

    // Relaciones
    public function docente()
    {
        return $this->belongsTo(Docente::class);
    }

    public function programa()
    {
        return $this->belongsTo(Programa::class, 'programa_id');
    }

    public function curso()
    {
        return $this->belongsTo(Curso::class);
    }

    // Accessors
    public function getEsInternoAttribute()
    {
        return $this->docente && $this->docente->tipo_docente === 'interno';
    }

    public function getEsExternoAttribute()
    {
        return $this->docente && $this->docente->tipo_docente === 'externo';
    }

    public function getDocumentoRespuestaUrlAttribute()
    {
        return $this->expedientes->first()?->documento_respuesta_url;
    }

    public function getDocumentoRespuestaNombreAttribute()
    {
        $nombre = $this->expedientes->first()?->documento_respuesta_nombre;
        if ($nombre) {
            return $nombre;
        }

        // Some older uploads have the Drive URL on the expediente but did not
        // persist the display name there. Recover the original uploaded name.
        $expedienteIds = $this->expedientes->pluck('id');
        $upload = FileUpload::query()
            ->where('status', 'completed')
            ->where(function ($query) use ($expedienteIds) {
                $query->where(function ($query) {
                    $query->where('uploadable_type', self::class)
                        ->where('uploadable_id', $this->id);
                });

                if ($expedienteIds->isNotEmpty()) {
                    $query->orWhere(function ($query) use ($expedienteIds) {
                        $query->where('uploadable_type', Expediente::class)
                            ->whereIn('uploadable_id', $expedienteIds);
                    });
                }
            })
            ->when($this->documento_respuesta_url, function ($query, $url) {
                $query->where('drive_url', $url);
            })
            ->latest('id')
            ->first();

        return $upload?->original_name;
    }

    public function expedientes()
    {
        return $this->hasMany(Expediente::class);
    }

    // Accessors for consolidated state
    public function getEstadoAttribute()
    {
        $primero = $this->relationLoaded('expedientes')
            ? $this->expedientes->sortBy('id')->first()
            : $this->expedientes()->orderBy('id')->first();

        return $primero?->estado
            ?? $this->attributes['estado']
            ?? 'pendiente';
    }

    public function setEstadoAttribute($value)
    {
        // When setting state on PagoDocente, update all its related expedientes
        $this->expedientes()->update(['estado' => $value]);
        // Keep a persistent state for payments that no longer have expedientes.
        $this->attributes['estado'] = $value;
    }
}
