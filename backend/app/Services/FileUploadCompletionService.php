<?php

namespace App\Services;

use App\Models\Expediente;
use App\Models\FileUpload;
use App\Models\PagoDocente;
use Illuminate\Support\Facades\Log;

class FileUploadCompletionService
{
    public function apply(FileUpload $upload, string $driveUrl): void
    {
        $metadata = $upload->metadata ?? [];

        switch ($upload->uploadable_type) {
            case Expediente::class:
                $expediente = Expediente::find($upload->uploadable_id);
                if (!$expediente) {
                    throw new \RuntimeException('El expediente asociado ya no existe.');
                }
                $expediente->update([
                    'documento_respuesta_url' => $driveUrl,
                    'documento_respuesta_nombre' => $upload->original_name,
                ]);
                if ($expediente->pago_docente_id) {
                    $pago = PagoDocente::find($expediente->pago_docente_id);
                    if ($pago) {
                        $this->syncPago($pago);
                    }
                }
                try {
                    app(GoogleSheetsService::class)->syncExpediente($expediente, true);
                } catch (\Throwable $e) {
                    Log::error('Error sincronizando expediente después de carga directa: ' . $e->getMessage());
                }
                return;

            case PagoDocente::class:
                $pago = PagoDocente::with('expedientes')->find($upload->uploadable_id);
                if (!$pago) {
                    throw new \RuntimeException('El pago asociado ya no existe.');
                }
                foreach ($pago->expedientes as $expediente) {
                    $expediente->update([
                        'documento_respuesta_url' => $driveUrl,
                        'documento_respuesta_nombre' => $upload->original_name,
                    ]);
                }
                $this->syncPago($pago);
                return;

            case \App\Models\PagoCoordinador::class:
                $pago = \App\Models\PagoCoordinador::with('expedientes')->find($upload->uploadable_id);
                if (!$pago) {
                    throw new \RuntimeException('El pago de coordinador asociado ya no existe.');
                }
                foreach ($pago->expedientes as $expediente) {
                    $expediente->update([
                        'documento_respuesta_url' => $driveUrl,
                        'documento_respuesta_nombre' => $upload->original_name,
                    ]);
                }
                return;

            case \App\Models\Devolucion::class:
                $expedienteIds = $metadata['expediente_ids'] ?? [];
                if ($expedienteIds) {
                    Expediente::whereIn('id', $expedienteIds)->update([
                        'documento_respuesta_url' => $driveUrl,
                        'documento_respuesta_nombre' => $upload->original_name,
                    ]);
                }
                return;

            default:
                throw new \RuntimeException('Tipo de registro no admitido para una carga directa.');
        }
    }

    private function syncPago(PagoDocente $pago): void
    {
        try {
            app(GoogleSheetsService::class)->updatePagoDocente($pago);
        } catch (\Throwable $e) {
            Log::error('Error sincronizando pago después de carga directa: ' . $e->getMessage());
        }
    }
}
