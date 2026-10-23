import { useEffect, useState } from 'react';
import axios from '@/lib/axios';
import toast from 'react-hot-toast';
import { CalendarDays, Download, History, Loader2, Search } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useDebounce } from '@/hooks/useDebounce';

interface BitacoraItem {
  id: number;
  created_at: string | null;
  user: { id: number; name: string; email: string } | null;
  numero_expediente_mesa_partes: string | null;
  numero_documento: string | null;
  remitente: string | null;
  tipo_asunto: string | null;
  estado: string | null;
  deleted_at: string | null;
}

interface Registrador {
  id: number;
  name: string;
  email: string;
}

interface BitacoraResponse {
  data: BitacoraItem[];
  current_page: number;
  last_page: number;
  total: number;
  from: number | null;
  to: number | null;
}

const asuntoLabels: Record<string, string> = {
  descripcion: 'Descripción',
  presentacion: 'Presentación',
  conformidad: 'Conformidad',
  devolucion: 'Devolución',
  certificado_estudios: 'Certificado de estudios',
  otros: 'Otros',
};

const estadoLabels: Record<string, string> = {
  pendiente: 'Pendiente',
  en_proceso: 'En proceso',
  completado: 'Completado',
  rechazado: 'Rechazado',
  sin_efecto: 'Sin efecto',
  para_conocimiento: 'Para conocimiento',
};

const estadoStyles: Record<string, string> = {
  pendiente: 'bg-amber-100 text-amber-800',
  en_proceso: 'bg-blue-100 text-blue-800',
  completado: 'bg-emerald-100 text-emerald-800',
  rechazado: 'bg-red-100 text-red-800',
  sin_efecto: 'bg-slate-100 text-slate-700',
  para_conocimiento: 'bg-violet-100 text-violet-800',
};

export default function BitacoraExpedientes() {
  const [search, setSearch] = useState('');
  const debouncedSearch = useDebounce(search, 400);
  const isSearchPending = search.trim() !== debouncedSearch.trim();
  const [fechaDesde, setFechaDesde] = useState('');
  const [fechaHasta, setFechaHasta] = useState('');
  const [userId, setUserId] = useState('');
  const [registradores, setRegistradores] = useState<Registrador[]>([]);
  const [loadingUsers, setLoadingUsers] = useState(true);
  const [page, setPage] = useState(1);
  const [result, setResult] = useState<BitacoraResponse | null>(null);
  const [loading, setLoading] = useState(true);
  const [exporting, setExporting] = useState(false);

  useEffect(() => {
    let active = true;
    axios.get<Registrador[]>('/expedientes/bitacora/usuarios')
      .then(({ data }) => { if (active) setRegistradores(data); })
      .catch(() => { if (active) toast.error('No se pudo cargar la lista de personas'); })
      .finally(() => { if (active) setLoadingUsers(false); });
    return () => { active = false; };
  }, []);

  useEffect(() => {
    let active = true;
    setLoading(true);
    axios.get<BitacoraResponse>('/expedientes/bitacora', {
      params: {
        search: debouncedSearch.trim() || undefined,
        fecha_desde: fechaDesde || undefined,
        fecha_hasta: fechaHasta || undefined,
        user_id: userId || undefined,
        page,
        per_page: 25,
      },
    })
      .then(({ data }) => {
        if (active) setResult(data);
      })
      .catch(() => {
        if (active) toast.error('No se pudo cargar la bitácora de expedientes');
      })
      .finally(() => {
        if (active) setLoading(false);
      });

    return () => { active = false; };
  }, [debouncedSearch, fechaDesde, fechaHasta, userId, page]);

  const exportExcel = async () => {
    setExporting(true);
    try {
      const response = await axios.get('/expedientes/bitacora/exportar-excel', {
        params: {
          search: debouncedSearch.trim() || undefined,
          fecha_desde: fechaDesde || undefined,
          fecha_hasta: fechaHasta || undefined,
          user_id: userId || undefined,
        },
        responseType: 'blob',
      });
      const url = URL.createObjectURL(new Blob([response.data]));
      const link = document.createElement('a');
      link.href = url;
      link.download = `Bitacora_Expedientes_${new Date().toISOString().slice(0, 10)}.xlsx`;
      document.body.appendChild(link);
      link.click();
      link.remove();
      URL.revokeObjectURL(url);
      toast.success('Bitácora exportada a Excel');
    } catch {
      toast.error('No se pudo exportar la bitácora');
    } finally {
      setExporting(false);
    }
  };

  const formatCreatedAt = (value: string | null) => {
    if (!value) return '—';
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? '—' : new Intl.DateTimeFormat('es-PE', {
      dateStyle: 'short',
      timeStyle: 'short',
    }).format(date);
  };

  return (
    <div className="space-y-6 p-4 md:p-6">
      <header className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <div className="flex items-center gap-3">
            <div className="rounded-xl bg-blue-100 p-3 text-blue-700"><History className="h-6 w-6" /></div>
            <div>
              <h1 className="text-2xl font-bold text-slate-900">Bitácora de expedientes</h1>
              <p className="text-sm text-slate-500">Consulta quién registró cada expediente y cuándo.</p>
            </div>
          </div>
        </div>
        <Button onClick={exportExcel} disabled={exporting || loading || isSearchPending}>
          {exporting ? <Loader2 className="mr-2 h-4 w-4 animate-spin" /> : <Download className="mr-2 h-4 w-4" />}
          Descargar Excel
        </Button>
      </header>

      <div className="grid gap-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm md:grid-cols-[minmax(240px,1fr)_220px_170px_170px] md:items-end">
        <div className="space-y-2">
          <label htmlFor="bitacora-search" className="text-sm font-medium text-slate-700">Buscar</label>
          <div className="relative">
            <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
            <Input id="bitacora-search" value={search} onChange={(event) => { setSearch(event.target.value); setPage(1); }} placeholder="Persona, correo, expediente o documento" className="pl-9" />
          </div>
        </div>
        <div className="space-y-2">
          <label htmlFor="bitacora-user" className="text-sm font-medium text-slate-700">Registrado por</label>
          <select id="bitacora-user" value={userId} disabled={loadingUsers} onChange={(event) => { setUserId(event.target.value); setPage(1); }} className="h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-60">
            <option value="">Todas las personas</option>
            {loadingUsers && <option value="" disabled>Cargando personas…</option>}
            {!loadingUsers && registradores.length === 0 && <option value="" disabled>Sin personas registradoras</option>}
            {registradores.map((person) => <option key={person.id} value={person.id}>{person.name}{person.email ? ` — ${person.email}` : ''}</option>)}
          </select>
        </div>
        <div className="space-y-2">
          <label htmlFor="bitacora-from" className="flex items-center gap-2 text-sm font-medium text-slate-700"><CalendarDays className="h-4 w-4" />Desde</label>
          <Input id="bitacora-from" type="date" value={fechaDesde} max={fechaHasta || undefined} onChange={(event) => { setFechaDesde(event.target.value); setPage(1); }} />
        </div>
        <div className="space-y-2">
          <label htmlFor="bitacora-to" className="flex items-center gap-2 text-sm font-medium text-slate-700"><CalendarDays className="h-4 w-4" />Hasta</label>
          <Input id="bitacora-to" type="date" value={fechaHasta} min={fechaDesde || undefined} onChange={(event) => { setFechaHasta(event.target.value); setPage(1); }} />
        </div>
      </div>

      <section className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div className="flex items-center justify-between border-b border-slate-200 px-4 py-3 text-sm text-slate-600">
          <span>{loading ? 'Cargando registros…' : `${result?.total ?? 0} registro(s)`}</span>
          <span aria-live="polite">{isSearchPending ? 'Actualizando búsqueda…' : 'La fecha corresponde al momento de registro en SISCON.'}</span>
        </div>
        <div className="overflow-x-auto">
          <table className="min-w-full divide-y divide-slate-200 text-sm">
            <thead className="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">
              <tr>
                <th className="px-4 py-3">Fecha y hora</th>
                <th className="px-4 py-3">Registrado por</th>
                <th className="px-4 py-3">N° Expediente MP</th>
                <th className="px-4 py-3">N° Documento</th>
                <th className="px-4 py-3">Remitente</th>
                <th className="px-4 py-3">Tipo de asunto</th>
                <th className="px-4 py-3">Estado del expediente</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {loading ? (
                <tr><td colSpan={7} className="px-4 py-12 text-center text-slate-500"><Loader2 className="mx-auto mb-2 h-5 w-5 animate-spin" />Cargando bitácora</td></tr>
              ) : result?.data.length ? result.data.map((item) => (
                <tr key={item.id} className="hover:bg-slate-50">
                  <td className="whitespace-nowrap px-4 py-3 text-slate-700">{formatCreatedAt(item.created_at)}</td>
                  <td className="px-4 py-3">
                    <div className="font-medium text-slate-900">{item.user?.name ?? 'No identificado'}</div>
                    {item.user?.email && <div className="text-xs text-slate-500">{item.user.email}</div>}
                  </td>
                  <td className="whitespace-nowrap px-4 py-3 text-slate-700">{item.numero_expediente_mesa_partes || '—'}</td>
                  <td className="whitespace-nowrap px-4 py-3 text-slate-700">{item.numero_documento || '—'}</td>
                  <td className="px-4 py-3 text-slate-700">{item.remitente || '—'}</td>
                  <td className="px-4 py-3 text-slate-700">{item.tipo_asunto ? (asuntoLabels[item.tipo_asunto] ?? item.tipo_asunto) : '—'}</td>
                  <td className="px-4 py-3">
                    <span className={`rounded-full px-2 py-1 text-xs font-medium ${item.estado ? (estadoStyles[item.estado] ?? 'bg-blue-100 text-blue-800') : 'bg-slate-100 text-slate-700'}`}>{item.estado ? (estadoLabels[item.estado] ?? item.estado.replace(/_/g, ' ')) : 'Sin estado'}</span>
                    {item.deleted_at && <div className="mt-1 text-xs text-red-600">Expediente eliminado</div>}
                  </td>
                </tr>
              )) : (
                <tr><td colSpan={7} className="px-4 py-12 text-center text-slate-500">No se encontraron registros para esos filtros.</td></tr>
              )}
            </tbody>
          </table>
        </div>
        <footer className="flex flex-col gap-3 border-t border-slate-200 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
          <span className="text-sm text-slate-500">
            {result?.from && result.to ? `Mostrando ${result.from}–${result.to} de ${result.total}` : 'Sin registros'}
          </span>
          <div className="flex items-center gap-2">
            <Button variant="outline" size="sm" disabled={loading || page <= 1} onClick={() => setPage((current) => current - 1)}>Anterior</Button>
            <span className="min-w-24 text-center text-sm text-slate-600">Página {result?.current_page ?? 1} de {result?.last_page ?? 1}</span>
            <Button variant="outline" size="sm" disabled={loading || page >= (result?.last_page ?? 1)} onClick={() => setPage((current) => current + 1)}>Siguiente</Button>
          </div>
        </footer>
      </section>
    </div>
  );
}
