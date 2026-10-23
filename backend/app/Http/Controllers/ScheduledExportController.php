<?php

namespace App\Http\Controllers;

use App\Exports\ExpedienteExport;
use App\Exports\PagoDocenteExport;
use Maatwebsite\Excel\Facades\Excel;

class ScheduledExportController extends Controller
{
    public function expedientes()
    {
        return Excel::download(new ExpedienteExport([]), 'expedientes_' . now()->format('Y-m-d') . '.xlsx');
    }

    public function pagosDocentes()
    {
        return Excel::download(new PagoDocenteExport([]), 'pagos_docentes_' . now()->format('Y-m-d') . '.xlsx');
    }
}
