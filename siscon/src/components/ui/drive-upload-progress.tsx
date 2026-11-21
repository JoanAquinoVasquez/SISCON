import { CloudUpload } from 'lucide-react';

interface DriveUploadProgressProps {
  progress: number;
}

export function DriveUploadProgress({ progress }: DriveUploadProgressProps) {
  const percent = Math.max(0, Math.min(100, progress));

  return (
    <div
      role="status"
      aria-live="polite"
      className="rounded-xl border border-blue-200 bg-gradient-to-br from-blue-50 to-indigo-50 p-4 shadow-sm"
    >
      <div className="flex items-center gap-3">
        <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-600 text-white shadow-sm shadow-blue-200">
          <CloudUpload className="h-5 w-5" />
        </div>
        <div className="min-w-0 flex-1">
          <p className="text-sm font-semibold text-slate-900">
            {percent < 100 ? 'Subiendo a Google Drive' : 'Confirmando documento'}
          </p>
          <p className="text-xs text-slate-600">
            {percent < 100 ? 'Carga directa y reanudable' : 'Vinculando el archivo al registro'}
          </p>
        </div>
        <span className="rounded-full bg-white px-2.5 py-1 text-xs font-bold tabular-nums text-blue-700 ring-1 ring-blue-200">
          {percent}%
        </span>
      </div>

      <div
        className="mt-4 h-2.5 overflow-hidden rounded-full bg-blue-100"
        role="progressbar"
        aria-label="Avance de carga a Google Drive"
        aria-valuemin={0}
        aria-valuemax={100}
        aria-valuenow={percent}
      >
        <div
          className="h-full rounded-full bg-gradient-to-r from-blue-600 to-indigo-500 transition-[width] duration-300 ease-out"
          style={{ width: `${percent}%` }}
        />
      </div>

      <p className="mt-2 text-[11px] leading-4 text-slate-500">
        {percent < 100 ? 'No cierres esta ventana hasta que termine.' : 'Un momento, estamos guardando el enlace.'}
      </p>
    </div>
  );
}
