import { useState, useEffect, useRef } from 'react';
import { useNavigate, useLocation } from 'react-router-dom';
import toast from 'react-hot-toast';
import axios from '../../lib/axios';
import { failDirectDriveUpload, startDirectDriveUpload, uploadDirectDriveFile } from '../../services/directDriveUpload';
import { DriveUploadProgress } from '../../components/ui/drive-upload-progress';
import { getUserFacingError } from '../../lib/user-facing-error';
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow
} from "@/components/ui/table";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { useDebounce } from '@/hooks/useDebounce';
import { useAuth } from '../../context/AuthContext';
import { Pagination } from '@/components/ui/pagination';
import { OptionSelect } from '@/components/ui/option-select';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue
} from "@/components/ui/select";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogDescription
} from "@/components/ui/dialog";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { Badge } from "@/components/ui/badge";
import { StatusBadge } from "@/components/ui/status-badge";
import {
  Search,
  Eye,
  Pencil,
  Trash2,
  FileText,
  Loader2,
  MoreVertical,
  Download,
  Upload,
  FileIcon,
  X,
  CheckCircle,
  RefreshCw,
} from 'lucide-react';

// Función para formatear fechas en formato legible
const formatearFechasLegibles = (fechas: string[]): string => {
  if (!fechas || fechas.length === 0) return '';

  const meses = [
    'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio',
    'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'
  ];

  // Agrupar fechas por mes+año
  const fechasPorMesAnio: Record<string, { year: number; mes: number; dias: number[] }> = {};

  fechas.forEach(fecha => {
    const [year, month, day] = fecha.split('-').map(Number);
    const key = `${month - 1}-${year}`;
    if (!fechasPorMesAnio[key]) {
      fechasPorMesAnio[key] = { year, mes: month - 1, dias: [] };
    }
    fechasPorMesAnio[key].dias.push(day);
  });

  // Ordenar las claves por año luego mes
  const sortedKeys = Object.keys(fechasPorMesAnio).sort((a, b) => {
    const [mA, yA] = a.split('-').map(Number);
    const [mB, yB] = b.split('-').map(Number);
    return yA !== yB ? yA - yB : mA - mB;
  });

  // Agrupar por año
  const gruposPorAnio: Record<number, { mes: number; dias: number[] }[]> = {};
  sortedKeys.forEach(key => {
    const { year, mes, dias } = fechasPorMesAnio[key];
    if (!gruposPorAnio[year]) gruposPorAnio[year] = [];
    gruposPorAnio[year].push({ mes, dias });
  });

  // Construir texto: año aparece solo al final de cada bloque anual
  return Object.entries(gruposPorAnio)
    .sort(([a], [b]) => Number(a) - Number(b))
    .map(([year, grupos]) => {
      const mesesStr = grupos
        .map(({ mes, dias }) => {
          dias.sort((a, b) => a - b);
          return `${dias.join(', ')} de ${meses[mes]}`;
        })
        .join(', ');
      return `${mesesStr} de ${year}`;
    })
    .join(', ');
};

const formatDetailDate = (value?: string): string => {
  if (!value) return '';
  // Las fechas de Laravel llegan como ISO UTC; mostrar solo el día guardado
  // evita incluir hora y zona horaria en el detalle.
  const dateOnly = value.match(/^\d{4}-\d{2}-\d{2}/)?.[0];
  if (dateOnly) return dateOnly;
  return value;
};

interface PagoDocente {
  id: number;
  docente_nombre: string;
  docente_dni: string;
  tipo_docente: string;
  curso_nombre: string;
  curso_tipo?: string;
  programa_nombre: string;
  periodo: string;
  numero_horas: number;
  costo_por_hora: number;
  importe_total: number;
  importe_letras: string;
  estado: string;
  created_at: string;
  // Campos adicionales para detalle
  numero_informe_final?: string;
  numero_informe_final_url?: string;
  numero_recibo_honorario?: string;
  alumno_nombre_completo?: string;
  numero_recibo_pago?: string;
  numero_recibo_honorario_url?: string;
  numero_oficio_presentacion_facultad?: string;
  numero_oficio_presentacion_coordinador?: string;
  numero_oficio_presentacion_direccion?: string;
  numero_oficio_conformidad_facultad?: string;
  numero_oficio_conformidad_coordinador?: string;
  numero_oficio_conformidad_direccion?: string;
  numero_resolucion_aprobacion?: string;
  fecha_resolucion_aprobacion?: string;
  numero_resolucion_pago?: string;
  numero_oficio_contabilidad?: string;
  numero_expediente_nota_pago?: string;
  numero_expediente_nota_pago_url?: string;
  numero_pedido_servicio?: string;
  orden_servicio?: string;
  acta_conformidad?: string;
  numero_exp_siaf?: string;
  nota_pago?: string;
  nota_pago_2?: string;
  nota_pago_3?: string;
  fecha_nota_pago?: string;
  fecha_nota_pago_2?: string;
  fecha_nota_pago_3?: string;
  fecha_constancia_pago?: string;
  facultad_codigo?: string;
  grado_nombre?: string;
  documento_respuesta_url?: string;
  documento_respuesta_nombre?: string;
  docente?: {
    titulo_profesional?: string;
    nombres: string;
    apellido_paterno: string;
    apellido_materno: string;
    dni: string;
    tipo_docente?: string;
  };
  curso?: {
    nombre: string;
    codigo: string;
    tipo?: string;
  };
  fechas_ensenanza?: string[];
  expedientes?: Array<{
    id: number;
    numero_expediente_mesa_partes?: string;
    numero_documento?: string;
    remitente?: string;
    tipo_asunto?: string;
    estado?: string;
  }>;
}

interface PaginationData {
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
  from: number;
  to: number;
}

export default function PagosDocentesList() {
  const { user } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const queryParams = new URLSearchParams(location.search);
  const initialSearch = queryParams.get('search') || '';
  const exactId = queryParams.get('highlight_id') || '';

  const [pagos, setPagos] = useState<PagoDocente[]>([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState(initialSearch);
  const [exactIdFilter, setExactIdFilter] = useState(exactId);
  const [filters, setFilters] = useState({
    periodo: '',
    tipo_docente: '',
    programa_id: '',
    estado: '',
    tipo_curso: 'todos'
  });
  const [pagination, setPagination] = useState<PaginationData | null>(null);
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(15);
  const [totalImporte, setTotalImporte] = useState(0);
  const [periodosList, setPeriodosList] = useState<string[]>([]);

  useEffect(() => {
    const fetchPeriodos = async () => {
      try {
        const response = await axios.get('/pagos-docentes/periodos');
        setPeriodosList(response.data.data || []);
      } catch (error) {
        console.error('Error al cargar periodos:', error);
      }
    };
    fetchPeriodos();
  }, []);

  const debouncedSearch = useDebounce(search, 500);

  const [loadingDetail, setLoadingDetail] = useState(false);
  const [selectedPago, setSelectedPago] = useState<PagoDocente | null>(null);
  const [isDetailOpen, setIsDetailOpen] = useState(false);

  // Modal de Cambio de Estado
  const [isEstadoOpen, setIsEstadoOpen] = useState(false);
  const [loadingEstado, setLoadingEstado] = useState(false);
  const [uploadProgress, setUploadProgress] = useState<number | null>(null);
  const [estadoForm, setEstadoForm] = useState({
    id: 0,
    estado: 'pendiente',
    file: null as File | null,
    motivo_sin_efecto: ''
  });

  const solicitudPagos = useRef<AbortController | null>(null);
  const fetchPagos = async () => {
    solicitudPagos.current?.abort();
    const controller = new AbortController();
    solicitudPagos.current = controller;
    try {
      setLoading(true);
      const params: any = {
        page,
        per_page: perPage,
        ...filters
      };
      if (debouncedSearch) params.search = debouncedSearch;
      if (exactIdFilter) params.id = exactIdFilter;

      const response = await axios.get('/pagos-docentes', { params, signal: controller.signal });
      if (controller.signal.aborted) return;
      setPagos(response.data.data.data);
      setTotalImporte(response.data.total_importe);
      setPagination({
        current_page: response.data.data.current_page,
        last_page: response.data.data.last_page,
        per_page: response.data.data.per_page,
        total: response.data.data.total,
        from: response.data.data.from,
        to: response.data.data.to
      });
    } catch (error) {
      if (!controller.signal.aborted) console.error('Error al cargar pagos:', error);
    } finally {
      if (solicitudPagos.current === controller) setLoading(false);
    }
  };

  useEffect(() => {
    fetchPagos();
    return () => { solicitudPagos.current?.abort(); };
  }, [page, debouncedSearch, filters, exactIdFilter, perPage]);

  const handleDelete = async (id: number) => {
    if (confirm('¿Está seguro de eliminar este registro?')) {
      try {
        await axios.delete(`/pagos-docentes/${id}`);
        fetchPagos();
      } catch (error) {
        console.error('Error al eliminar:', error);
        toast.error('Error al eliminar el registro');
      }
    }
  };

  const handleViewDetail = async (id: number) => {
    try {
      setLoadingDetail(true);
      setIsDetailOpen(true);
      const response = await axios.get(`/pagos-docentes/${id}`);
      setSelectedPago(response.data.data);
    } catch (error) {
      console.error('Error al cargar detalle:', error);
      toast.error('Error al cargar los detalles del pago');
      setIsDetailOpen(false);
    } finally {
      setLoadingDetail(false);
    }
  };

  const handleSaveEstado = async () => {
    let uploadUuid: string | null = null;
    try {
      setLoadingEstado(true);
      setUploadProgress(estadoForm.file ? 0 : null);
      const session = estadoForm.file
        ? await startDirectDriveUpload('pago_docente', estadoForm.id, estadoForm.file)
        : null;
      uploadUuid = session?.upload_uuid ?? null;

      await axios.post(`/pagos-docentes/${estadoForm.id}/actualizar-estado`, {
        estado: estadoForm.estado,
        ...(estadoForm.estado === 'sin_efecto' ? { motivo_sin_efecto: estadoForm.motivo_sin_efecto } : {}),
        ...(uploadUuid ? { file_upload_uuid: uploadUuid } : {}),
      });

      if (session && estadoForm.file) {
        await uploadDirectDriveFile(session, estadoForm.file, setUploadProgress);
        toast.success('Archivo subido a Google Drive exitosamente');
      } else {
        toast.success('Estado actualizado correctamente');
      }

      setIsEstadoOpen(false);
      setEstadoForm({ id: 0, estado: 'pendiente', file: null, motivo_sin_efecto: '' });
      fetchPagos();
    } catch (error: any) {
      if (uploadUuid) {
        await failDirectDriveUpload(uploadUuid, getUserFacingError(error, 'La carga no pudo completarse.'));
      }
      console.error(error);
      toast.error(getUserFacingError(error, 'No se pudo actualizar el estado. Inténtalo nuevamente.'));
    } finally {
      setLoadingEstado(false);
      setUploadProgress(null);
    }
  };

  // Generar resolución
  const [isGeneratingResolucion, setIsGeneratingResolucion] = useState(false);
  const handleGenerateResolucion = async (id: number) => {
    setIsGeneratingResolucion(true);
    try {
      const response = await axios.post(
        `/pagos-docentes/${id}/generar-resolucion`,
        {},
        { responseType: 'blob' }
      );

      // Extraer nombre de archivo del header Content-Disposition
      const contentDisposition = response.headers['content-disposition'];
      let filename = `Resolucion_${id}.docx`; // Fallback
      if (contentDisposition) {
        const filenameMatch = contentDisposition.match(/filename\*=UTF-8''([^;\n]+)/);
        if (filenameMatch && filenameMatch[1]) {
          filename = decodeURIComponent(filenameMatch[1]);
        }
      }

      // Crear URL del blob y descargar
      const url = window.URL.createObjectURL(new Blob([response.data]));
      const link = document.createElement('a');
      link.href = url;
      link.setAttribute('download', filename);
      document.body.appendChild(link);
      link.click();
      link.remove();
      window.URL.revokeObjectURL(url);

      toast.success('Resolución generada exitosamente');
    } catch (error) {
      console.error('Error al generar resolución:', error);
      toast.error('Error al generar la resolución');
    } finally {
      setIsGeneratingResolucion(false);
    }
  };

  // Generar oficio de contabilidad
  const [isGeneratingOficio, setIsGeneratingOficio] = useState(false);
  const handleGenerateOficio = async (id: number) => {
    setIsGeneratingOficio(true);
    try {
      const response = await axios.post(
        `/pagos-docentes/${id}/generar-oficio`,
        {},
        { responseType: 'blob' }
      );

      // Extraer nombre de archivo del header Content-Disposition
      const contentDisposition = response.headers['content-disposition'];
      let filename = `Oficio_Conta_${id}.docx`; // Fallback
      if (contentDisposition) {
        const filenameMatch = contentDisposition.match(/filename\*=UTF-8''([^;\n]+)/);
        if (filenameMatch && filenameMatch[1]) {
          filename = decodeURIComponent(filenameMatch[1]);
        }
      }

      // Crear URL del blob y descargar
      const url = window.URL.createObjectURL(new Blob([response.data]));
      const link = document.createElement('a');
      link.href = url;
      link.setAttribute('download', filename);
      document.body.appendChild(link);
      link.click();
      link.remove();
      window.URL.revokeObjectURL(url);

      toast.success('Oficio generado exitosamente');
    } catch (error) {
      console.error('Error al generar oficio:', error);
      toast.error('Error al generar el oficio');
    } finally {
      setIsGeneratingOficio(false);
    }
  };

  // Generar resolución de desarrollo de curso / aceptación
  const [isGeneratingResolucionAceptacion, setIsGeneratingResolucionAceptacion] = useState(false);
  const handleGenerateResolucionAceptacion = async (id: number) => {
    setIsGeneratingResolucionAceptacion(true);
    try {
      const response = await axios.post(
        `/pagos-docentes/${id}/generar-resolucion-aceptacion`,
        {},
        { responseType: 'blob' }
      );

      // Extraer nombre de archivo del header Content-Disposition
      const contentDisposition = response.headers['content-disposition'];
      let filename = `Resolucion_Desarrollo_Curso_${id}.docx`; // Fallback
      if (contentDisposition) {
        const filenameMatch = contentDisposition.match(/filename\*=UTF-8''([^;\n]+)/);
        if (filenameMatch && filenameMatch[1]) {
          filename = decodeURIComponent(filenameMatch[1]);
        }
      }

      // Crear URL del blob y descargar
      const url = window.URL.createObjectURL(new Blob([response.data]));
      const link = document.createElement('a');
      link.href = url;
      link.setAttribute('download', filename);
      document.body.appendChild(link);
      link.click();
      link.remove();
      window.URL.revokeObjectURL(url);

      toast.success('Resolución Desarrollo de Curso generada exitosamente');
    } catch (error) {
      console.error('Error al generar resolución:', error);
      toast.error('Error al generar la resolución de desarrollo de curso');
    } finally {
      setIsGeneratingResolucionAceptacion(false);
    }
  };

  // Generar términos de referencia
  const [isGeneratingTerminos, setIsGeneratingTerminos] = useState(false);
  const handleGenerateTerminos = async (id: number) => {
    setIsGeneratingTerminos(true);
    try {
      const response = await axios.post(
        `/pagos-docentes/${id}/generar-terminos`,
        {},
        { responseType: 'blob' }
      );

      // Extraer nombre de archivo del header Content-Disposition
      const contentDisposition = response.headers['content-disposition'];
      let filename = `Terminos_Referencia_${id}.docx`; // Fallback
      if (contentDisposition) {
        const filenameMatch = contentDisposition.match(/filename\*=UTF-8''([^;\n]+)/);
        if (filenameMatch && filenameMatch[1]) {
          filename = decodeURIComponent(filenameMatch[1]);
        }
      }

      // Crear URL del blob y descargar
      const url = window.URL.createObjectURL(new Blob([response.data]));
      const link = document.createElement('a');
      link.href = url;
      link.setAttribute('download', filename);
      document.body.appendChild(link);
      link.click();
      link.remove();
      window.URL.revokeObjectURL(url);

      toast.success('Términos de Referencia generados exitosamente');
    } catch (error: any) {
      console.error('Error al generar términos de referencia:', error);
      toast.error('Error al generar los términos de referencia');
    } finally {
      setIsGeneratingTerminos(false);
    }
  };

  // Exportar Excel
  const [isExporting, setIsExporting] = useState(false);
  const [isFixingDuplicates, setIsFixingDuplicates] = useState(false);
  const [isFixDuplicatesOpen, setIsFixDuplicatesOpen] = useState(false);
  const handleFixDuplicates = async () => {
    setIsFixingDuplicates(true);
    try {
      const response = await axios.post('/pagos-docentes/fix-duplicates');
      toast.success(response.data.message || 'Sincronización completada');
      setIsFixDuplicatesOpen(false);
      await fetchPagos();
    } catch (error: any) {
      toast.error(error.response?.data?.message || 'No se pudo sincronizar los pagos');
    } finally {
      setIsFixingDuplicates(false);
    }
  };
  const handleExportExcel = async () => {
    setIsExporting(true);
    try {
      const params = { ...filters };
      const response = await axios.get('/pagos-docentes/exportar-excel', {
        params,
        responseType: 'blob'
      });

      const url = window.URL.createObjectURL(new Blob([response.data]));
      const link = document.createElement('a');
      link.href = url;
      link.setAttribute('download', `Reporte_Pagos_${new Date().toISOString().split('T')[0]}.xlsx`);
      document.body.appendChild(link);
      link.click();
      link.remove();
      window.URL.revokeObjectURL(url);

      toast.success('Reporte exportado exitosamente');
    } catch (error) {
      console.error('Error al exportar:', error);
      toast.error('Error al exportar el reporte');
    } finally {
      setIsExporting(false);
    }
  };

  const handleViewOficioPagoContabilidad = (numero_expediente_nota_pago_url: string) => {
    // Redirigir al link donde está subido el archivo numero_expediente_nota_pago_url
    window.open(numero_expediente_nota_pago_url, '_blank');
  };

  const getEstadoBadge = (estado: string) => {
    return <StatusBadge estado={estado} />;
  };

  return (
    <div className="-mx-4 space-y-6 px-2 py-4 md:-mx-7 md:px-3">
      <div className="flex justify-between items-center px-3 md:px-4">
        <div>
          <h1 className="text-3xl font-bold tracking-tight">Pagos Docentes</h1>
          <p className="text-muted-foreground">
            Gestión de pagos y expedientes de docentes
          </p>
        </div>
        <div className="flex gap-2 items-center">
          <div className="bg-primary/10 text-primary px-4 py-2 rounded-md font-bold mr-2">
            Total: S/ {Number(totalImporte).toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
          </div>
          <Button variant="outline" onClick={handleExportExcel} disabled={isExporting}>
            {isExporting ? <Loader2 className="mr-2 h-4 w-4 animate-spin" /> : <Download className="mr-2 h-4 w-4" />}
            Exportar Excel
          </Button>
          {user && ['admin', 'user'].includes(user.role) && (
            <Button variant="outline" onClick={() => setIsFixDuplicatesOpen(true)} disabled={isFixingDuplicates}>
              <RefreshCw className="mr-2 h-4 w-4" />
              Sincronizar duplicados
            </Button>
          )}
        </div>
      </div>

      <Dialog open={isFixDuplicatesOpen} onOpenChange={setIsFixDuplicatesOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>¿Sincronizar pagos duplicados?</DialogTitle>
            <DialogDescription>
              Se combinarán los pagos repetidos, se reasignarán sus expedientes y se eliminarán los registros duplicados. También se actualizará Google Sheets. Esta acción puede tardar unos minutos.
            </DialogDescription>
          </DialogHeader>
          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={() => setIsFixDuplicatesOpen(false)} disabled={isFixingDuplicates}>Cancelar</Button>
            <Button onClick={handleFixDuplicates} disabled={isFixingDuplicates}>
              {isFixingDuplicates ? <Loader2 className="mr-2 h-4 w-4 animate-spin" /> : <RefreshCw className="mr-2 h-4 w-4" />}
              {isFixingDuplicates ? 'Sincronizando...' : 'Confirmar sincronización'}
            </Button>
          </div>
        </DialogContent>
      </Dialog>

      {/* Filtros */}
      <div className="flex flex-col md:flex-row gap-4 bg-white p-4 rounded-lg border shadow-sm">
        <div className="relative flex-1">
          <Search className="absolute left-2.5 top-2.5 h-4 w-4 text-muted-foreground" />
          <Input
            placeholder="Buscar por docente, DNI o curso..."
            className="pl-8"
            value={search}
            onChange={(e) => { setSearch(e.target.value); setPage(1); }}
          />
        </div>
        <Select
          value={filters.periodo || 'todos'}
          onValueChange={(value) => { setFilters({ ...filters, periodo: value === 'todos' ? '' : value }); setPage(1); }}
        >
          <SelectTrigger className="w-full md:w-40">
            <SelectValue placeholder="Periodo" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="todos"><span>Todos Periodos</span></SelectItem>
            {periodosList.map((p) => (
              <SelectItem key={p} value={p}><span>{p}</span></SelectItem>
            ))}
          </SelectContent>
        </Select>
        <Select
          value={filters.tipo_docente}
          onValueChange={(value) => { setFilters({ ...filters, tipo_docente: value }); setPage(1); }}
        >
          <SelectTrigger className="w-full md:w-40">
            <SelectValue placeholder="Tipo Docente" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="todos"><span>Todos Docentes</span></SelectItem>
            <SelectItem value="interno"><span>Interno</span></SelectItem>
            <SelectItem value="externo"><span>Externo</span></SelectItem>
            <SelectItem value="interno_enfermeria"><span>Interno Enfermería</span></SelectItem>
            <SelectItem value="externo_enfermeria"><span>Externo Enfermería</span></SelectItem>
          </SelectContent>
        </Select>
        <Select
          value={filters.tipo_curso}
          onValueChange={(value) => { setFilters({ ...filters, tipo_curso: value }); setPage(1); }}
        >
          <SelectTrigger className="w-full md:w-40">
            <SelectValue placeholder="Tipo Curso" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="todos"><span>Todos los Cursos</span></SelectItem>
            <SelectItem value="regular"><span>Curso Regular</span></SelectItem>
            <SelectItem value="dirigido"><span>Curso Dirigido</span></SelectItem>
          </SelectContent>
        </Select>
        <Select
          value={filters.estado}
          onValueChange={(value) => { setFilters({ ...filters, estado: value === 'todos' ? '' : value }); setPage(1); }}
        >
          <SelectTrigger className="w-full md:w-40">
            <SelectValue placeholder="Estado" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="todos"><span>Todos</span></SelectItem>
            <SelectItem value="pendiente"><span>Pendiente</span></SelectItem>
            <SelectItem value="en_proceso"><span>En Proceso</span></SelectItem>
            <SelectItem value="completado"><span>Completado</span></SelectItem>
            <SelectItem value="rechazado"><span>Rechazado</span></SelectItem>
            <SelectItem value="sin_efecto"><span>Sin Efecto</span></SelectItem>
          </SelectContent>
        </Select>
      </div>

      {exactIdFilter && (
        <div className="bg-amber-100/80 border border-amber-300 text-amber-800 px-4 py-3 rounded-md flex items-center justify-between mt-4">
          <div className="flex items-center">
            <span className="font-semibold mr-2">Filtro Exacto:</span>
            <span>Mostrando únicamente el registro asociado al expediente.</span>
          </div>
          <Button
            variant="ghost"
            size="sm"
            className="hover:bg-amber-200/50"
            onClick={() => {
              setExactIdFilter('');
              navigate('/pagos-docentes', { replace: true });
            }}
          >
            Quitar filtro y ver todos
          </Button>
        </div>
      )}

      {/* Tabla */}
      <div className="rounded-md border bg-white shadow-sm overflow-x-auto">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead className="w-[50px]">Cód.</TableHead>
              <TableHead className="text-center min-w-[175px]">Docente</TableHead>
              <TableHead className="text-center min-w-[300px]">Curso</TableHead>
              <TableHead className="text-center min-w-[250px]">Presentación</TableHead>
              <TableHead className="text-center min-w-[170px]">Aprobación</TableHead>
              <TableHead className="text-center min-w-[200px]">Conformidad</TableHead>
              <TableHead className="text-center min-w-[220px]">Documentos Generados</TableHead>
              <TableHead className="text-right min-w-[100px]">Importe</TableHead>
              <TableHead className="text-center min-w-[100px]">Estado</TableHead>
              <TableHead className="text-center min-w-[70px]">Acciones</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {loading ? (
              <TableRow>
                <TableCell colSpan={10} className="text-center py-8">
                  <div className="flex justify-center items-center gap-2">
                    <Loader2 className="h-6 w-6 animate-spin" />
                    <span>Cargando datos...</span>
                  </div>
                </TableCell>
              </TableRow>
            ) : pagos.length === 0 ? (
              <TableRow>
                <TableCell colSpan={10} className="text-center py-8 text-muted-foreground">
                  No se encontraron registros
                </TableCell>
              </TableRow>
            ) : (
              pagos.map((pago) => (
                <TableRow
                  key={pago.id}
                  className={exactIdFilter && pago.id.toString() === exactIdFilter ? "bg-amber-50" : ""}
                >
                  <TableCell>{pago.id}</TableCell>
                  <TableCell>
                    <div className="font-medium">{pago.docente_nombre}</div>
                    <div className="text-xs text-muted-foreground">Docente {pago.tipo_docente} {pago.periodo}</div>
                  </TableCell>
                  <TableCell title={pago.curso_nombre}>
                    <div className="flex items-center gap-1.5 flex-wrap">
                      <span className="font-medium">{pago.curso_nombre}</span>
                      <Badge
                        variant="outline"
                        className={pago.curso_tipo === 'dirigido' ? 'bg-purple-100 text-purple-700 border-purple-200 text-[10px] px-1.5 py-0' : 'bg-slate-100 text-slate-600 border-slate-200 text-[10px] px-1.5 py-0'}
                      >
                        {pago.curso_tipo === 'dirigido' ? 'Dirigido' : 'Regular'}
                      </Badge>
                    </div>
                    <div className="text-xs text-muted-foreground" title={pago.programa_nombre + ' ' + pago.periodo}>{pago.programa_nombre} {pago.periodo}</div>
                  </TableCell>
                  <TableCell className='text-center' title={pago.numero_oficio_presentacion_facultad ? `${pago.numero_oficio_presentacion_facultad}` : 'Pendiente'}>
                    {pago.numero_oficio_presentacion_facultad ? `${pago.numero_oficio_presentacion_facultad}` : 'Pendiente'}
                    <div className="text-xs text-muted-foreground" title={pago.numero_oficio_presentacion_coordinador ? `N° ${pago.numero_oficio_presentacion_coordinador}` : 'Pendiente'}>Cord. Ofic.{' '}
                      {pago.numero_oficio_presentacion_coordinador ? `N° ${pago.numero_oficio_presentacion_coordinador}` : 'Pendiente'}</div>
                    <div className="text-xs text-muted-foreground" title={pago.numero_oficio_presentacion_direccion ? `N° ${pago.numero_oficio_presentacion_direccion}` : 'Pendiente'}>Ofic. Pres.{' '}
                      {pago.numero_oficio_presentacion_direccion ? `${pago.numero_oficio_presentacion_direccion}` : ''}</div>
                  </TableCell>
                  <TableCell className='text-center'>
                    {/* Si el docente es externo, que muestre la resolucion de aprobacion si es que hay, y si no hay, salga pendiente, pero si es docente interno, me salga no acto */}
                    {
                      pago.tipo_docente?.includes('externo') ? (
                        pago.numero_resolucion_aprobacion ? `RES N° ${pago.numero_resolucion_aprobacion}` : 'Pendiente'
                      ) : (
                        "-"
                      )
                    }
                  </TableCell>
                  <TableCell className='text-center'>
                    {pago.numero_oficio_conformidad_facultad ? `Of. ${pago.numero_oficio_conformidad_facultad}` : 'Pendiente'}
                    <div className="text-xs text-muted-foreground">Cord. Ofic.{' '}
                      {pago.numero_oficio_conformidad_coordinador ? `N° ${pago.numero_oficio_conformidad_coordinador}` : 'Pendiente'}</div>
                    <div className="text-xs text-muted-foreground">
                      {pago.numero_oficio_conformidad_direccion ? `${pago.numero_oficio_conformidad_direccion}` : 'Pendiente'}</div>
                  </TableCell>
                  <TableCell className='text-center'>
                    <div>
                      Resol. Pago {pago.numero_resolucion_pago ? `N° ${pago.numero_resolucion_pago}` : 'Pendiente'}
                    </div>
                    <div className="text-xs text-muted-foreground">
                      Ofic. {pago.numero_oficio_contabilidad ? `N° ${pago.numero_oficio_contabilidad}` : 'Pendiente'}
                    </div>
                    {pago.documento_respuesta_url && (
                      <div className="text-xs text-blue-600 font-semibold mt-1 max-w-[200px] truncate mx-auto">
                        R: {' '}
                        <a
                          href={pago.documento_respuesta_url}
                          target="_blank"
                          rel="noopener noreferrer"
                          className="hover:underline"
                          title={pago.documento_respuesta_nombre || 'Ver archivo'}
                        >
                          {pago.documento_respuesta_nombre || '-'}
                        </a>
                      </div>
                    )}
                  </TableCell>
                  <TableCell className="text-right font-medium">
                    S/. {Number(pago.importe_total || 0).toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                  </TableCell>
                  <TableCell className="text-center">
                    {getEstadoBadge(pago.estado)}
                  </TableCell>
                  <TableCell className="text-right">
                    <DropdownMenu>
                      <DropdownMenuTrigger asChild>
                        <Button variant="ghost" size="icon">
                          <MoreVertical className="h-4 w-4" />
                        </Button>
                      </DropdownMenuTrigger>
                      <DropdownMenuContent align="end">
                        <DropdownMenuLabel>Acciones</DropdownMenuLabel>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem onClick={() => handleViewDetail(pago.id)}>
                          <Eye className="mr-2 h-4 w-4" /> Ver detalle
                        </DropdownMenuItem>
                        {pago.estado === 'completado' && pago.documento_respuesta_url && (
                          <DropdownMenuItem onClick={() => window.open(pago.documento_respuesta_url, '_blank')}>
                            <FileText className="mr-2 h-4 w-4 text-blue-600" /> <span className="text-blue-600 font-medium">Ver archivo</span>
                          </DropdownMenuItem>
                        )}
                        <DropdownMenuItem onClick={() => navigate(`/pagos-docentes/${pago.id}/editar`)}>
                          <Pencil className="mr-2 h-4 w-4" /> Editar
                        </DropdownMenuItem>
                        <DropdownMenuItem onClick={() => {
                          setEstadoForm({ id: pago.id, estado: pago.estado, file: null, motivo_sin_efecto: '' });
                          setIsEstadoOpen(true);
                        }}>
                          <CheckCircle className="mr-2 h-4 w-4" /> Cambiar estado
                        </DropdownMenuItem>
                        <DropdownMenuItem className="text-red-600 focus:text-red-600" onClick={() => handleDelete(pago.id)}>
                          <Trash2 className="mr-2 h-4 w-4" /> Eliminar
                        </DropdownMenuItem>
                      </DropdownMenuContent>
                    </DropdownMenu>
                  </TableCell>
                </TableRow>
              ))
            )}
          </TableBody>
        </Table>
      </div>

      {/* Paginación */}
      {pagination && pagination.last_page > 1 && (
        <Pagination
          currentPage={page}
          lastPage={pagination.last_page}
          total={pagination.total}
          from={pagination.from}
          to={pagination.to}
          onPageChange={setPage}
          perPage={perPage}
          onPerPageChange={(newPerPage) => {
            setPerPage(newPerPage);
            setPage(1);
          }}
        />
      )}

      {/* Modal de Detalle */}
      <Dialog open={isDetailOpen} onOpenChange={setIsDetailOpen}>
        <DialogContent className="w-[96vw] sm:max-w-5xl xl:max-w-7xl max-h-[92dvh] overflow-y-auto p-5 md:p-8">
          <DialogHeader className="border-b pb-4">
            <div className="flex flex-wrap items-center justify-between gap-4">
              <div>
                <DialogTitle className="text-2xl font-bold text-gray-900 flex items-center gap-2">
                  Pago Docente #{selectedPago?.id || ''}
                </DialogTitle>
                <DialogDescription className="text-sm text-gray-500 mt-1">
                  Expediente de pago docente y registro de flujo documentario
                </DialogDescription>
              </div>
              <div className="flex items-center gap-2 shrink-0">
                {selectedPago?.docente?.tipo_docente && (
                  <Badge variant="outline" className="border-slate-300 bg-slate-100 text-slate-700 capitalize">
                    Docente {selectedPago.docente.tipo_docente}
                  </Badge>
                )}
                {selectedPago?.estado && getEstadoBadge(selectedPago.estado)}
              </div>
            </div>
          </DialogHeader>

          {loadingDetail ? (
            <div className="flex justify-center py-16">
              <div className="flex flex-col items-center gap-3">
                <Loader2 className="h-9 w-9 animate-spin text-blue-600" />
                <span className="text-muted-foreground font-medium animate-pulse">Cargando detalles del pago...</span>
              </div>
            </div>
          ) : selectedPago ? (
            <div className="space-y-6 pt-2">
              {/* Banner Destacado de Importe Total */}
              <div className="bg-gradient-to-r from-blue-50/90 via-indigo-50/70 to-slate-50 border border-blue-200/80 rounded-xl p-5 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 shadow-xs">
                <div className="space-y-1">
                  <span className="text-xs font-bold text-blue-800 uppercase tracking-wider">Docente Beneficiario</span>
                  <p className="text-lg font-bold text-blue-950 break-words">
                    {selectedPago.docente?.titulo_profesional ? `${selectedPago.docente.titulo_profesional} ` : ''}
                    {selectedPago.docente?.nombres} {selectedPago.docente?.apellido_paterno} {selectedPago.docente?.apellido_materno}
                  </p>
                  {selectedPago.docente?.dni && (
                    <p className="text-xs text-blue-700 font-mono">DNI: {selectedPago.docente.dni}</p>
                  )}
                </div>

                <div className="sm:text-right bg-white/80 px-5 py-3 rounded-xl border border-blue-200/60 shadow-2xs shrink-0 w-full sm:w-auto">
                  <span className="text-xs text-blue-700 font-bold uppercase tracking-wider block">Importe Total del Pago</span>
                  <span className="text-2xl font-black text-blue-950">
                    S/ {Number(selectedPago.importe_total || 0).toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                  </span>
                </div>
              </div>

              {/* Sección 1: Información Académica */}
              <div className="bg-slate-50/80 border border-slate-200 rounded-xl p-5 space-y-4">
                <h3 className="text-xs font-bold uppercase tracking-wider text-slate-500">
                  Información del Programa y Curso
                </h3>

                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                  <div className="bg-white p-3.5 rounded-lg border border-slate-200/80 sm:col-span-2">
                    <span className="text-xs text-slate-500 font-semibold block mb-1">Programa Académico</span>
                    <span className="text-sm font-semibold text-gray-900 break-words">
                      {selectedPago.programa_nombre || '-'}
                    </span>
                  </div>

                  <div className="bg-white p-3.5 rounded-lg border border-slate-200/80">
                    <span className="text-xs text-slate-500 font-semibold block mb-1">Periodo Lectivo</span>
                    <span className="text-sm font-semibold text-gray-900">{selectedPago.periodo || '-'}</span>
                  </div>
                </div>

                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                  <div className="bg-white p-3.5 rounded-lg border border-slate-200/80">
                    <span className="text-xs text-slate-500 font-semibold block mb-1">Curso Dictado</span>
                    <div className="flex items-center justify-between gap-2">
                      <span className="text-sm font-semibold text-gray-900 break-words">{selectedPago.curso?.nombre || '-'}</span>
                      {selectedPago.curso?.tipo === 'dirigido' ? (
                        <span className="text-xs font-semibold px-2 py-0.5 rounded bg-purple-100 text-purple-700 border border-purple-200 shrink-0">Dirigido</span>
                      ) : selectedPago.curso?.tipo === 'regular' ? (
                        <span className="text-xs font-semibold px-2 py-0.5 rounded bg-slate-100 text-slate-600 border border-slate-200 shrink-0">Regular</span>
                      ) : null}
                    </div>
                  </div>

                  <div className="bg-white p-3.5 rounded-lg border border-slate-200/80">
                    <span className="text-xs text-slate-500 font-semibold block mb-1">Código del Curso</span>
                    <span className="text-sm font-mono font-medium text-gray-900">{selectedPago.curso?.codigo || '-'}</span>
                  </div>
                </div>
              </div>

              {/* Sección 2: Desglose Financiero y Fechas */}
              <div className="bg-slate-50/80 border border-slate-200 rounded-xl p-5 space-y-4">
                <h3 className="text-xs font-bold uppercase tracking-wider text-slate-500">
                  Desglose Financiero y Fechas de Clases
                </h3>

                <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                  <div className="bg-white p-3.5 rounded-lg border border-slate-200/80">
                    <span className="text-xs text-slate-500 font-semibold block mb-1">Número de Horas</span>
                    <span className="text-base font-bold text-gray-900">{selectedPago.numero_horas} hrs</span>
                  </div>

                  <div className="bg-white p-3.5 rounded-lg border border-slate-200/80">
                    <span className="text-xs text-slate-500 font-semibold block mb-1">Costo por Hora</span>
                    <span className="text-base font-bold text-gray-900">
                      S/ {Number(selectedPago.costo_por_hora || 0).toFixed(2)}
                    </span>
                  </div>

                  <div className="bg-white p-3.5 rounded-lg border border-slate-200/80">
                    <span className="text-xs text-slate-500 font-semibold block mb-1">Total Calculado</span>
                    <span className="text-base font-bold text-blue-900">
                      S/ {Number(selectedPago.importe_total || 0).toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                    </span>
                  </div>
                </div>

                {selectedPago.importe_letras && (
                  <div className="bg-white p-3.5 rounded-lg border border-slate-200/80">
                    <span className="text-xs text-slate-500 font-semibold block mb-1">Importe en Letras</span>
                    <span className="text-sm font-medium text-gray-800 italic uppercase">{selectedPago.importe_letras}</span>
                  </div>
                )}

                {selectedPago.fechas_ensenanza && selectedPago.fechas_ensenanza.length > 0 && (
                  <div className="bg-blue-50/70 p-4 rounded-xl border border-blue-200/80 space-y-1">
                    <span className="text-xs text-blue-800 font-bold uppercase tracking-wide block">
                      📅 Fechas de Enseñanza Registradas
                    </span>
                    <p className="text-sm font-semibold text-blue-950 leading-relaxed">
                      {formatearFechasLegibles(selectedPago.fechas_ensenanza)}
                    </p>
                  </div>
                )}
              </div>

              {/* Sección 3: Expedientes de Mesa de Partes Vinculados */}
              {selectedPago.expedientes && selectedPago.expedientes.length > 0 && (
                <div className="bg-slate-50/80 border border-slate-200 rounded-xl p-5 space-y-3">
                  <h3 className="text-xs font-bold uppercase tracking-wider text-slate-500">
                    Expedientes de Mesa de Partes Vinculados ({selectedPago.expedientes.length})
                  </h3>
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    {selectedPago.expedientes.map((exp: any) => (
                      <div key={exp.id} className="bg-white p-3.5 rounded-lg border border-slate-200 space-y-1">
                        <div className="flex justify-between items-center">
                          <span className="text-xs font-bold text-blue-900">N° {exp.numero_expediente_mesa_partes || exp.id}</span>
                          <Badge variant="outline" className="text-[10px]">{exp.tipo_asunto}</Badge>
                        </div>
                        <p className="text-xs text-gray-700 truncate">Doc: {exp.numero_documento}</p>
                        <p className="text-[11px] text-slate-500">Remitente: {exp.remitente}</p>
                      </div>
                    ))}
                  </div>
                </div>
              )}

              {/* Documentos recibidos */}
              <div className="bg-purple-50/70 border border-purple-200 rounded-xl p-5 space-y-4">
                <h3 className="text-xs font-bold uppercase tracking-wider text-purple-800">Documentos recibidos</h3>
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                  {selectedPago.curso?.tipo === 'dirigido' && (
                    <>
                      {[
                        ['Nombre completo del alumno', selectedPago.alumno_nombre_completo],
                        ['Número de recibo de pago', selectedPago.numero_recibo_pago],
                      ].map(([label, value]) => (
                        <div key={String(label)} className="rounded-lg border border-purple-100 bg-white p-3">
                          <span className="block text-[11px] font-bold uppercase text-slate-500">{label}</span>
                          <span className="mt-1 block break-words text-sm font-semibold text-slate-900">{value || '-'}</span>
                        </div>
                      ))}
                    </>
                  )}
                  {[
                    ['Pedido de Servicio', selectedPago.numero_pedido_servicio],
                    ['Orden de Servicio', selectedPago.orden_servicio],
                    ['Acta de Conformidad', selectedPago.acta_conformidad],
                    ['Expediente SIAF', selectedPago.numero_exp_siaf],
                    ['Nota de Pago 1', selectedPago.nota_pago],
                    ['Nota de Pago 2', selectedPago.nota_pago_2],
                    ['Nota de Pago 3', selectedPago.nota_pago_3],
                    ['Fecha Nota de Pago 1', selectedPago.fecha_nota_pago],
                    ['Fecha Nota de Pago 2', selectedPago.fecha_nota_pago_2],
                    ['Fecha Nota de Pago 3', selectedPago.fecha_nota_pago_3],
                    ['Fecha Constancia de Pago', selectedPago.fecha_constancia_pago],
                  ].map(([label, value]) => value ? (
                    <div key={label} className="rounded-lg border border-purple-100 bg-white p-3">
                      <span className="block text-[11px] font-bold uppercase text-slate-500">{label}</span>
                      <span className="mt-1 block break-words text-sm font-semibold text-slate-900">
                        {String(label).startsWith('Fecha') ? formatDetailDate(String(value)) : value}
                      </span>
                    </div>
                  ) : null)}
                </div>
                {selectedPago.numero_expediente_nota_pago_url && (
                  <a
                    href={selectedPago.numero_expediente_nota_pago_url}
                    target="_blank"
                    rel="noreferrer"
                    className="inline-flex items-center gap-2 rounded-lg border border-purple-200 bg-white px-4 py-2 text-sm font-semibold text-purple-800 hover:bg-purple-100"
                  >
                    <FileText className="h-4 w-4" />
                    Ver PDF del expediente de nota de pago
                  </a>
                )}
                {!selectedPago.numero_expediente_nota_pago_url && !selectedPago.numero_pedido_servicio && !selectedPago.orden_servicio && !selectedPago.acta_conformidad && !selectedPago.numero_exp_siaf && !selectedPago.nota_pago && !selectedPago.nota_pago_2 && !selectedPago.nota_pago_3 && (
                  <p className="text-sm text-slate-500">Aún no hay documentos recibidos registrados.</p>
                )}
              </div>

              {/* Sección 4: Matriz de Documentos Relacionados */}
              <div className="bg-slate-50/80 border border-slate-200 rounded-xl p-5 space-y-4">
                <h3 className="text-xs font-bold uppercase tracking-wider text-slate-500">
                  Documentos Generados y Sustentos
                </h3>

                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                  {[
                    {
                      label: "Pres. Facultad",
                      value: selectedPago.numero_oficio_presentacion_facultad,
                      show: true
                    },
                    {
                      label: "Pres. Coordinador",
                      value: selectedPago.numero_oficio_presentacion_coordinador,
                      show: true
                    },
                    {
                      label: "Pres. Dirección",
                      value: selectedPago.numero_oficio_presentacion_direccion,
                      show: true
                    },
                    {
                      label: "Resol. Aprobación",
                      value: selectedPago.numero_resolucion_aprobacion ? `RES N° ${selectedPago.numero_resolucion_aprobacion}` : null,
                      show: selectedPago.docente?.tipo_docente?.includes('externo'),
                      canGenerate: selectedPago.estado === 'pendiente' && !(selectedPago.grado_nombre === 'Segunda Especialidad Profesional' && selectedPago.facultad_codigo === 'FE'),
                      generateAction: () => handleGenerateResolucionAceptacion(selectedPago.id),
                      isGenerating: isGeneratingResolucionAceptacion
                    },
                    {
                      label: "Términos de Referencia",
                      value: selectedPago.numero_resolucion_aprobacion ? "Descargar TDR" : null,
                      show: selectedPago.docente?.tipo_docente?.includes('externo') && !!selectedPago.numero_resolucion_aprobacion,
                      canGenerate: true,
                      generateAction: () => handleGenerateTerminos(selectedPago.id),
                      isGenerating: isGeneratingTerminos
                    },
                    {
                      label: "Conf. Facultad",
                      value: selectedPago.numero_oficio_conformidad_facultad,
                      show: true
                    },
                    {
                      label: "Conf. Coordinador",
                      value: selectedPago.numero_oficio_conformidad_coordinador,
                      show: true
                    },
                    {
                      label: "Resol. Pago",
                      value: selectedPago.numero_resolucion_pago,
                      show: true,
                      canGenerate: selectedPago.estado === 'proceso' && !(selectedPago.grado_nombre === 'Segunda Especialidad Profesional' && selectedPago.facultad_codigo !== 'FIQIA'),
                      generateAction: () => handleGenerateResolucion(selectedPago.id),
                      isGenerating: isGeneratingResolucion
                    },
                    {
                      label: "Oficio Contabilidad",
                      value: selectedPago.numero_oficio_contabilidad,
                      show: true,
                      canGenerate: selectedPago.estado === 'proceso' && selectedPago.grado_nombre !== 'Segunda Especialidad Profesional',
                      generateAction: () => handleGenerateOficio(selectedPago.id),
                      isGenerating: isGeneratingOficio
                    },
                    {
                      label: "Expediente Nota de Pago",
                      value: selectedPago.numero_expediente_nota_pago,
                      action: () => handleViewOficioPagoContabilidad(selectedPago.numero_expediente_nota_pago_url || ''),
                      show: true
                    },
                    {
                      label: "Sustento de Pago (Drive)",
                      value: selectedPago.documento_respuesta_url
                        ? (selectedPago.documento_respuesta_nombre || "Documento de sustento")
                        : null,
                      action: () => selectedPago.documento_respuesta_url && window.open(selectedPago.documento_respuesta_url, '_blank'),
                      show: selectedPago.estado === 'completado' && !!selectedPago.documento_respuesta_url
                    }
                  ].map((doc, index) => {
                    if (!doc.value && !doc.canGenerate) return null;
                    if (!doc.show) return null;

                    const isClickable = (!!doc.value && (!!doc.generateAction || !!doc.action));

                    const handleClick = () => {
                      if (doc.value) {
                        if (doc.generateAction) doc.generateAction();
                        else if (doc.action) doc.action();
                      }
                    };

                    return (
                      <div
                        key={index}
                        className={`flex flex-col p-3 rounded-xl border transition-all ${isClickable
                          ? "bg-blue-50/90 border-blue-200 hover:bg-blue-100/80 cursor-pointer shadow-2xs"
                          : "bg-white border-slate-200"
                          }`}
                        onClick={isClickable ? handleClick : undefined}
                      >
                        <span className="text-[11px] uppercase font-bold text-slate-500 mb-1">
                          {doc.label}
                        </span>
                        <div className="min-h-[24px] flex items-center">
                          {doc.value ? (
                            <span className="text-sm font-semibold text-gray-900 break-words flex items-center gap-1.5" title={doc.value}>
                              {doc.value}
                              {isClickable && (
                                doc.isGenerating ? (
                                  <Loader2 className="h-3.5 w-3.5 animate-spin text-blue-600 shrink-0" />
                                ) : (
                                  <span className="text-[11px] font-bold text-blue-700 underline shrink-0">(Abrir)</span>
                                )
                              )}
                            </span>
                          ) : doc.canGenerate ? (
                            <Button
                              size="sm"
                              variant="outline"
                              className="h-7 text-xs w-full mt-1 border-blue-300 text-blue-700 hover:bg-blue-50"
                              onClick={(e) => {
                                e.stopPropagation();
                                if (doc.generateAction) doc.generateAction();
                              }}
                              disabled={doc.isGenerating}
                            >
                              {doc.isGenerating ? (
                                <><Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin text-blue-600" /> Generando...</>
                              ) : (
                                <><FileText className="mr-1.5 h-3.5 w-3.5 text-blue-600" /> Generar</>
                              )}
                            </Button>
                          ) : null}
                        </div>
                      </div>
                    );
                  })}
                </div>
              </div>
            </div>
          ) : (
            <div className="text-center py-12 text-slate-500">
              No se pudo cargar la información del pago.
            </div>
          )}
        </DialogContent>
      </Dialog>

      {/* Modal de Cambio de Estado - Premium Design */}
      <Dialog open={isEstadoOpen} onOpenChange={(open) => { if (!loadingEstado) setIsEstadoOpen(open); }}>
        <DialogContent className="w-[calc(100vw-2rem)] max-w-xl max-h-[90dvh] overflow-y-auto rounded-2xl border border-slate-200 bg-white p-5 shadow-2xl sm:p-7">
          <DialogHeader>
            <DialogTitle>Cambiar Estado de Pago</DialogTitle>
            <DialogDescription className="text-sm">
              Selecciona el nuevo estado. Para marcar el pago como <strong>Completado</strong>, adjunta el documento de sustento final.
            </DialogDescription>
          </DialogHeader>
          <div className="space-y-5 py-4">
            <div className="space-y-2">
              <label htmlFor="estado" className="text-sm font-semibold text-gray-700">
                Nuevo Estado
              </label>
              <OptionSelect id="estado" label="Nuevo estado" value={estadoForm.estado}
                onValueChange={(value) => setEstadoForm({ ...estadoForm, estado: value })}
                options={[
                  { value: 'pendiente', label: 'Pendiente' }, { value: 'en_proceso', label: 'En Proceso' },
                  { value: 'completado', label: 'Completado' }, { value: 'rechazado', label: 'Rechazado' },
                  { value: 'sin_efecto', label: 'Sin Efecto' },
                ]} />
            </div>

            {estadoForm.estado === 'sin_efecto' && (
              <div className="space-y-2">
                <label htmlFor="motivo_sin_efecto_pago" className="text-sm font-semibold text-gray-700">
                  Motivo <span className="text-red-500">*</span>
                </label>
                <textarea
                  id="motivo_sin_efecto_pago"
                  value={estadoForm.motivo_sin_efecto}
                  onChange={(e) => setEstadoForm({ ...estadoForm, motivo_sin_efecto: e.target.value })}
                  placeholder="Describa el motivo por el cual el pago queda sin efecto..."
                  className="flex w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm transition-all focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 min-h-[100px] resize-y"
                  maxLength={1000}
                />
                <p className="text-[11px] text-gray-500 text-right">
                  {estadoForm.motivo_sin_efecto.length}/1000 caracteres
                </p>
              </div>
            )}

            {estadoForm.estado === 'completado' && (
              <div className="space-y-3">
                <label className="text-sm font-semibold text-gray-700">
                  Documento de Sustento <span className="text-red-600">*</span>
                </label>

                {!estadoForm.file ? (
                  <div
                    onDragOver={(e) => { e.preventDefault(); e.currentTarget.classList.add('border-blue-500', 'bg-blue-50'); }}
                    onDragLeave={(e) => { e.preventDefault(); e.currentTarget.classList.remove('border-blue-500', 'bg-blue-50'); }}
                    onDrop={(e) => {
                      e.preventDefault();
                      e.currentTarget.classList.remove('border-blue-500', 'bg-blue-50');
                      const file = e.dataTransfer.files?.[0];
                      if (file) setEstadoForm({ ...estadoForm, file });
                    }}
                    onClick={() => document.getElementById('file-upload-pago')?.click()}
                    className="relative border-2 border-dashed border-gray-300 rounded-xl p-8 flex flex-col items-center justify-center gap-3 cursor-pointer hover:border-blue-400 hover:bg-gray-50 transition-all group"
                  >
                    <div className="w-12 h-12 rounded-full bg-blue-100 flex items-center justify-center text-blue-600 group-hover:scale-110 transition-transform">
                      <Upload className="w-6 h-6" />
                    </div>
                    <div className="text-center">
                      <p className="text-sm font-medium text-gray-700">Haz clic o arrastra un archivo</p>
                      <p className="text-xs text-gray-500 mt-1">PDF, DOCX o Imágenes (máx. 250MB)</p>
                    </div>
                    <input
                      id="file-upload-pago"
                      type="file"
                      className="hidden"
                      accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"
                      onChange={(e) => setEstadoForm({ ...estadoForm, file: e.target.files?.[0] || null })}
                    />
                  </div>
                ) : (
                  <div className="flex items-center gap-4 p-4 bg-blue-50 border border-blue-100 rounded-xl">
                    <div className="w-10 h-10 rounded-lg bg-blue-500 flex items-center justify-center text-white">
                      <FileIcon className="w-5 h-5" />
                    </div>
                    <div className="flex-1 min-w-0">
                      <p className="text-sm font-medium text-blue-900 truncate">{estadoForm.file.name}</p>
                      <p className="text-xs text-blue-600">{(estadoForm.file.size / 1024 / 1024).toFixed(2)} MB</p>
                    </div>
                    <Button
                      variant="ghost"
                      size="icon"
                      onClick={() => setEstadoForm({ ...estadoForm, file: null })}
                      disabled={loadingEstado}
                      className="text-blue-400 hover:text-red-500 hover:bg-red-50"
                    >
                      <X className="w-4 h-4" />
                    </Button>
                  </div>
                )}

                <p className="text-[11px] text-gray-500 flex items-start gap-1.5 px-1">
                  <CheckCircle className="w-3 h-3 text-green-500 mt-0.5 shrink-0" />
                  El archivo se enviará directamente a Google Drive y se vinculará al pago.
                </p>
                {loadingEstado && uploadProgress !== null && (
                  <DriveUploadProgress progress={uploadProgress} />
                )}
              </div>
            )}
          </div>
          <div className="flex justify-end gap-3 pt-2">
            <Button
              variant="outline"
              onClick={() => { setIsEstadoOpen(false); setEstadoForm({ ...estadoForm, file: null }); }}
              disabled={loadingEstado}
              className="px-6 rounded-lg"
            >
              Cancelar
            </Button>
            <Button
              onClick={handleSaveEstado}
              disabled={loadingEstado || (estadoForm.estado === 'sin_efecto' && !estadoForm.motivo_sin_efecto.trim())}
              className="px-6 rounded-lg bg-blue-600 hover:bg-blue-700 shadow-md shadow-blue-200"
            >
              {loadingEstado ? <Loader2 className="mr-2 h-4 w-4 animate-spin" /> : null}
              {loadingEstado ? (uploadProgress === 100 ? 'Confirmando archivo…' : 'Subiendo archivo…') : 'Actualizar Estado'}
            </Button>
          </div>
        </DialogContent>
      </Dialog>
    </div>
  );
}
