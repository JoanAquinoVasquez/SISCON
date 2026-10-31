import type { ReactNode } from 'react';
import { Badge } from './badge';

const statusStyles: Record<string, string> = {
  pendiente: 'border-amber-200 bg-amber-100 text-amber-800 hover:bg-amber-200',
  en_proceso: 'border-blue-200 bg-blue-100 text-blue-800 hover:bg-blue-200',
  observado: 'border-orange-200 bg-orange-100 text-orange-800 hover:bg-orange-200',
  aprobado: 'border-indigo-200 bg-indigo-100 text-indigo-800 hover:bg-indigo-200',
  completado: 'border-green-200 bg-green-100 text-green-800 hover:bg-green-200',
  finalizado: 'border-green-200 bg-green-100 text-green-800 hover:bg-green-200',
  rechazado: 'border-red-200 bg-red-100 text-red-800 hover:bg-red-200',
  sin_efecto: 'border-slate-300 bg-slate-100 text-slate-700 hover:bg-slate-200',
  para_conocimiento: 'border-cyan-200 bg-cyan-100 text-cyan-800 hover:bg-cyan-200',
};

const statusLabels: Record<string, string> = {
  pendiente: 'Pendiente',
  en_proceso: 'En Proceso',
  observado: 'Observado',
  aprobado: 'Aprobado',
  completado: 'Completado',
  finalizado: 'Completado',
  rechazado: 'Rechazado',
  sin_efecto: 'Sin Efecto',
  para_conocimiento: 'Para Conocimiento',
};

interface StatusBadgeProps {
  estado: string | null | undefined;
  children?: ReactNode;
  className?: string;
}

export function StatusBadge({ estado, children, className }: StatusBadgeProps) {
  const normalized = (estado || 'pendiente').toLowerCase();
  return (
    <Badge variant="outline" className={`${statusStyles[normalized] || 'border-slate-300 bg-slate-100 text-slate-700'} ${className || ''}`}>
      {children ?? statusLabels[normalized] ?? estado}
    </Badge>
  );
}
