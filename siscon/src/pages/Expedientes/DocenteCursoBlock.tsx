import { Label } from '@/components/ui/label';
import { Input } from '@/components/ui/input';
import { SelectConBusqueda } from '@/components/ui/select-con-busqueda';
import { X } from 'lucide-react';
import { CalendarioMultiple } from '@/components/ui/calendario-multiple';

interface DocenteCursoBlockProps {
  index: number;
  docente: any;
  curso: any;
  fechasEnsenanza: any[];
  numeroOficioCoordinador: string;
  alumnoNombreCompleto?: string;
  numeroReciboPago?: string;
  tipoAsunto: 'presentacion' | 'conformidad';
  onDocenteChange: (value: any) => void;
  onCursoChange: (value: any) => void;
  onFechasChange: (value: any[]) => void;
  onOficioChange: (value: string) => void;
  onAlumnoNombreChange?: (value: string) => void;
  onNumeroReciboChange?: (value: string) => void;
  onRemove?: () => void;
  showRemove: boolean;
}

export default function DocenteCursoBlock({
  index,
  docente,
  curso,
  fechasEnsenanza,
  numeroOficioCoordinador,
  alumnoNombreCompleto = '',
  numeroReciboPago = '',
  tipoAsunto,
  onDocenteChange,
  onCursoChange,
  onFechasChange,
  onOficioChange,
  onAlumnoNombreChange,
  onNumeroReciboChange,
  onRemove,
  showRemove
}: DocenteCursoBlockProps) {
  return (
    <div className="bg-white p-6 rounded-lg border-2 border-gray-200 relative">
      {showRemove && onRemove && (
        <button
          type="button"
          onClick={onRemove}
          className="absolute top-4 right-4 p-2 text-red-600 hover:bg-red-50 rounded-lg transition-colors"
          title="Eliminar docente-curso"
        >
          <X className="w-5 h-5" />
        </button>
      )}

      <h4 className="text-lg font-semibold text-gray-700 mb-4">
        Docente y Curso {index > 0 ? `#${index + 1}` : ''}
      </h4>

      <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
        <div>
          <Label>Docente *</Label>
          <SelectConBusqueda
            label=""
            searchEndpoint="/pagos-docentes/buscar-docente"
            value={docente}
            onChange={onDocenteChange}
            placeholder="Buscar docente..."
          />
        </div>

        {tipoAsunto === 'conformidad' && curso?.tipo === 'dirigido' && (
          <>
            <div>
              <Label>Nombre completo del alumno</Label>
              <Input value={alumnoNombreCompleto} onChange={(e) => onAlumnoNombreChange?.(e.target.value)} maxLength={255} />
            </div>
            <div>
              <Label>Número de recibo de pago</Label>
              <Input value={numeroReciboPago} onChange={(e) => onNumeroReciboChange?.(e.target.value)} maxLength={255} />
            </div>
          </>
        )}

        <div>
          <Label>Curso *</Label>
          <SelectConBusqueda
            label=""
            searchEndpoint="/pagos-docentes/buscar-curso"
            value={curso}
            onChange={onCursoChange}
            placeholder="Buscar curso..."
          />
        </div>

        <div>
          <Label>
            N° Oficio {tipoAsunto === 'presentacion' ? 'Presentación' : 'Conformidad'} Coordinador (Opcional)
          </Label>
          <Input
            value={numeroOficioCoordinador}
            onChange={(e) => onOficioChange(e.target.value)}
            placeholder={tipoAsunto === 'presentacion' ? 'Ej: 001-VIRTUAL-2026-DUPG-FICSA' : 'Ej: 001-VIRTUAL-2026-DUPG-FICSA'}
          />
        </div>

        <div className="md:col-span-2">
          <CalendarioMultiple
            label="Fechas de Enseñanza"
            selectedDates={fechasEnsenanza}
            onChange={onFechasChange}
          />
        </div>
      </div>
    </div>
  );
}
