import { useEffect, useState } from 'react';
import { useLocation } from 'react-router-dom';
import axios from '../lib/axios';
import { Button } from '../components/ui/button';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { OptionSelect } from '../components/ui/option-select';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '../components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '../components/ui/dialog';
import { Loader2, Pencil, Search } from 'lucide-react';
import { startDirectDriveUpload, uploadDirectDriveFile, failDirectDriveUpload } from '../services/directDriveUpload';

type Detail = { curso_id: number; nombre: string; fechas: string[] };
type Payment = { id: number; mes: string; anio: number; importe: string | null; estado: string; es_excepcional: boolean; detalle_cursos?: Detail[]; coordinador?: { titulo_profesional?: string; nombres: string; apellido_paterno: string; apellido_materno: string }; programa?: { nombre: string; periodo: string }; expedientes?: { numero_expediente_mesa_partes?: string }[] };

export default function PagosCoordinadoresPage() {
  const location = useLocation();
  const highlightId = new URLSearchParams(location.search).get('highlight_id');
  const [payments, setPayments] = useState<Payment[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [search, setSearch] = useState('');
  const [editing, setEditing] = useState<Payment | null>(null);
  const [importe, setImporte] = useState('');
  const [saving, setSaving] = useState(false);
  const [statusPayment, setStatusPayment] = useState<Payment | null>(null);
  const [nextStatus, setNextStatus] = useState('pendiente');
  const [statusFile, setStatusFile] = useState<File | null>(null);

  const load = async () => {
    setLoading(true);
    try {
      const response = await axios.get('/pagos-coordinadores', { params: { per_page: 200 } });
      setPayments(response.data.data || []);
    } catch {
      setError('No se pudieron cargar los pagos. Confirma que se haya aplicado la migración de base de datos.');
    } finally { setLoading(false); }
  };
  useEffect(() => { load(); }, []);

  const saveAmount = async () => {
    if (!editing) return;
    setSaving(true);
    try {
      await axios.put(`/pagos-coordinadores/${editing.id}`, { importe: importe === '' ? null : Number(importe) });
      setEditing(null);
      await load();
    } catch (e: any) { setError(e.response?.data?.message || 'No se pudo actualizar el importe.'); }
    finally { setSaving(false); }
  };

  const saveStatus = async () => {
    if (!statusPayment || (nextStatus === 'completado' && !statusFile)) return;
    let uploadUuid: string | null = null;
    setSaving(true);
    try {
      const session = statusFile ? await startDirectDriveUpload('pago_coordinador', statusPayment.id, statusFile) : null;
      uploadUuid = session?.upload_uuid ?? null;
      await axios.put(`/pagos-coordinadores/${statusPayment.id}`, { estado: nextStatus });
      if (session && statusFile) await uploadDirectDriveFile(session, statusFile, () => undefined);
      setStatusPayment(null); setStatusFile(null); await load();
    } catch (e: any) {
      if (uploadUuid) await failDirectDriveUpload(uploadUuid, e.response?.data?.message || 'No se pudo completar la carga.');
      setError(e.response?.data?.message || 'No se pudo actualizar el estado o cargar el archivo.');
    } finally { setSaving(false); }
  };

  const visiblePayments = payments.filter(p => `${p.coordinador?.nombres} ${p.coordinador?.apellido_paterno} ${p.coordinador?.apellido_materno} ${p.expedientes?.[0]?.numero_expediente_mesa_partes}`.toLowerCase().includes(search.toLowerCase()));

  return <div className="p-6 space-y-6 max-w-7xl mx-auto">
    <div><h1 className="text-2xl font-semibold text-slate-900">Pagos de coordinadores</h1><p className="text-sm text-muted-foreground mt-1">Consulta los pagos generados desde sus expedientes. Los casos excepcionales se distinguen de los pagos docentes.</p></div>
    {error && <p className="rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-700">{error}</p>}
    <Card><CardHeader className="flex-row items-center justify-between space-y-0"><div><CardTitle>Pagos registrados</CardTitle><CardDescription>El pago excepcional se registra desde el expediente mediante el procedimiento SQL autorizado.</CardDescription></div><div className="relative"><Search className="absolute left-3 top-2.5 h-4 w-4 text-muted-foreground"/><Input className="pl-9" placeholder="Buscar coordinador o expediente" value={search} onChange={e => setSearch(e.target.value)}/></div></CardHeader>
      <CardContent><div className="overflow-x-auto"><table className="w-full text-sm"><thead><tr className="border-b text-left">{['Coordinador','Programa','Cursos y fechas','Expediente','Importe','Estado',''].map((x,i)=><th className="p-3" key={i}>{x}</th>)}</tr></thead><tbody>
        {loading ? <tr><td colSpan={7} className="p-8 text-center"><Loader2 className="inline h-5 w-5 animate-spin"/></td></tr> : visiblePayments.map(p => <tr key={p.id} id={`pago-coordinador-${p.id}`} className={`border-b align-top ${String(p.id) === highlightId ? 'bg-amber-50' : ''}`}>
          <td className="p-3">{p.coordinador?.titulo_profesional} {p.coordinador?.nombres} {p.coordinador?.apellido_paterno} {p.coordinador?.apellido_materno}<div className="text-xs text-muted-foreground">{p.es_excepcional ? 'Pago excepcional de coordinador' : 'Pago de coordinador'} · {p.mes} {p.anio}</div></td>
          <td className="p-3">{p.programa?.nombre} {p.programa?.periodo && <div className="text-xs text-muted-foreground">{p.programa.periodo}</div>}</td>
          <td className="p-3">{p.detalle_cursos?.map(c => <div className="mb-2" key={c.curso_id}><b>{c.nombre}</b><div className="text-xs text-muted-foreground">{c.fechas?.map(f => new Date(`${f}T12:00:00`).toLocaleDateString('es-PE')).join(', ')}</div></div>) || '—'}</td>
          <td className="p-3">{p.expedientes?.map(x => x.numero_expediente_mesa_partes).filter(Boolean).join(', ') || '—'}</td><td className="p-3">{p.importe == null ? 'Pendiente de cálculo' : `S/ ${Number(p.importe).toFixed(2)}`}</td>
          <td className="p-3 capitalize">{(p.estado || 'pendiente').replace('_',' ')}</td>
          <td className="p-3 whitespace-nowrap"><Button variant="outline" size="sm" onClick={() => { setEditing(p); setImporte(p.importe ?? ''); }}><Pencil className="mr-1 h-4 w-4"/>Importe</Button> <Button variant="outline" size="sm" onClick={() => {setStatusPayment(p);setNextStatus(p.estado||'pendiente');setStatusFile(null);}}>Estado</Button></td>
        </tr>)}
        {!loading && visiblePayments.length === 0 && <tr><td colSpan={7} className="p-8 text-center text-muted-foreground">No se encontraron pagos.</td></tr>}
      </tbody></table></div></CardContent>
    </Card>
    <Dialog open={!!editing} onOpenChange={open => !open && setEditing(null)}><DialogContent><DialogHeader><DialogTitle>Actualizar importe del pago</DialogTitle><DialogDescription>El pago sigue vinculado a su expediente y al detalle de cursos.</DialogDescription></DialogHeader><div className="space-y-2"><Label htmlFor="importe-coordinador">Importe (S/)</Label><Input id="importe-coordinador" type="number" min="0" step="0.01" value={importe} onChange={e => setImporte(e.target.value)} placeholder="Pendiente de cálculo"/></div><DialogFooter><Button variant="outline" onClick={() => setEditing(null)}>Cancelar</Button><Button disabled={saving} onClick={saveAmount}>{saving && <Loader2 className="mr-2 h-4 w-4 animate-spin"/>}Guardar importe</Button></DialogFooter></DialogContent></Dialog>
    <Dialog open={!!statusPayment} onOpenChange={open=>!open&&setStatusPayment(null)}><DialogContent><DialogHeader><DialogTitle>Cambiar estado del pago</DialogTitle><DialogDescription>Para marcarlo como completado, adjunta el documento de sustento final.</DialogDescription></DialogHeader><div className="space-y-4"><div className="space-y-2"><Label>Estado</Label><OptionSelect label="Estado del pago" value={nextStatus} onValueChange={setNextStatus} options={[{value:'pendiente',label:'Pendiente'},{value:'en_proceso',label:'En proceso'},{value:'completado',label:'Completado'}]}/></div>{nextStatus==='completado'&&<div className="space-y-2"><Label>Documento de sustento</Label><Input type="file" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" onChange={e=>setStatusFile(e.target.files?.[0]||null)}/></div>}</div><DialogFooter><Button variant="outline" onClick={()=>setStatusPayment(null)}>Cancelar</Button><Button disabled={saving||(nextStatus==='completado'&&!statusFile)} onClick={saveStatus}>{saving&&<Loader2 className="mr-2 h-4 w-4 animate-spin"/>}Guardar estado</Button></DialogFooter></DialogContent></Dialog>
  </div>;
}
