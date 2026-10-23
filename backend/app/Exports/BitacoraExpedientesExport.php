<?php

namespace App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class BitacoraExpedientesExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize
{
    public function __construct(private Builder $query)
    {
    }

    public function query(): Builder
    {
        return $this->query;
    }

    public function headings(): array
    {
        return [
            'Fecha y hora de registro',
            'Persona que registró',
            'Correo',
            'N° Expediente MP',
            'N° Documento',
            'Remitente',
            'Tipo de asunto',
            'Estado del expediente',
            'Eliminado el',
        ];
    }

    public function map($expediente): array
    {
        $tiposAsunto = [
            'descripcion' => 'Descripción',
            'presentacion' => 'Presentación',
            'conformidad' => 'Conformidad',
            'devolucion' => 'Devolución',
            'certificado_estudios' => 'Certificado de estudios',
            'otros' => 'Otros',
        ];

        return [
            $expediente->created_at?->format('d/m/Y H:i:s') ?? '',
            $expediente->user?->name ?? 'No identificado',
            $expediente->user?->email ?? '',
            $expediente->numero_expediente_mesa_partes,
            $expediente->numero_documento,
            $expediente->remitente,
            $tiposAsunto[$expediente->tipo_asunto] ?? $expediente->tipo_asunto,
            $expediente->estado ?? 'Sin estado',
            $expediente->deleted_at?->format('d/m/Y H:i:s') ?? '',
        ];
    }
}
