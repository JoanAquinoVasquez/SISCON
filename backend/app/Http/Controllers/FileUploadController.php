<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Models\Devolucion;
use App\Models\Expediente;
use App\Models\FileUpload;
use App\Models\PagoDocente;
use App\Models\PagoCoordinador;
use App\Services\FileUploadCompletionService;
use App\Services\GoogleDriveService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class FileUploadController extends Controller
{
    public function initiate(Request $request, GoogleDriveService $drive)
    {
        $validated = $request->validate([
            'uploadable_type' => 'required|in:expediente,pago_docente,pago_coordinador,devolucion',
            'uploadable_id' => 'required|integer|min:1',
            'original_name' => 'required|string|max:255',
            'size' => 'required|integer|min:1|max:262144000',
        ]);

        $types = [
            'expediente' => Expediente::class,
            'pago_docente' => PagoDocente::class,
            'pago_coordinador' => PagoCoordinador::class,
            'devolucion' => Devolucion::class,
        ];
        $modelClass = $types[$validated['uploadable_type']];
        $uploadable = $modelClass::find($validated['uploadable_id']);
        if (!$uploadable) {
            return response()->json(['message' => 'No se encontró el registro asociado al archivo.'], 404);
        }

        $extension = strtolower(pathinfo($validated['original_name'], PATHINFO_EXTENSION));
        $allowedExtensions = $validated['uploadable_type'] === 'expediente'
            ? ['pdf']
            : ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'];
        if (!in_array($extension, $allowedExtensions, true)) {
            throw ValidationException::withMessages([
                'original_name' => ['El tipo de archivo no está permitido para este registro.'],
            ]);
        }

        $mimeType = match ($extension) {
            'pdf' => 'application/pdf',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
        };
        $metadata = ['upload_size' => (int) $validated['size'], 'mime_type' => $mimeType];
        if ($modelClass === Devolucion::class) {
            $metadata['expediente_ids'] = $uploadable->expedientes()->pluck('expedientes.id')->all();
        } elseif ($modelClass === Expediente::class) {
            $metadata['pago_docente_id'] = $uploadable->pago_docente_id;
        }

        $name = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', basename($validated['original_name'])) ?? '');
        if ($name === '') {
            throw ValidationException::withMessages(['original_name' => ['El nombre del archivo no es válido.']]);
        }

        $upload = FileUpload::create([
            'uploadable_type' => $modelClass,
            'uploadable_id' => $uploadable->id,
            'status' => 'initiating',
            // Direct-to-Drive uploads have no server-side temporary file. An
            // empty string also remains compatible with older production DBs
            // where this column has not yet been made nullable.
            'local_path' => '',
            'original_name' => $name,
            'metadata' => $metadata,
        ]);

        try {
            $sessionUri = $drive->startResumableUpload(
                $name,
                $mimeType,
                (int) $validated['size'],
                $request->headers->get('Origin')
            );
            $upload->update(['status' => 'uploading', 'drive_session_uri' => $sessionUri]);
        } catch (\Throwable $e) {
            $upload->update(['status' => 'failed', 'error_message' => $e->getMessage()]);
            Log::error('No se pudo iniciar una carga reanudable de Drive: ' . $e->getMessage());
            return response()->json(['message' => 'No se pudo iniciar la carga en Google Drive.'], 502);
        }

        return response()->json([
            'upload_uuid' => $upload->uuid,
            'upload_url' => $sessionUri,
            'chunk_size' => 8 * 1024 * 1024,
            'status' => $upload->status,
        ], 201);
    }

    public function complete(
        Request $request,
        string $uuid,
        GoogleDriveService $drive,
        FileUploadCompletionService $completion
    ) {
        $upload = FileUpload::where('uuid', $uuid)->first();
        if (!$upload) {
            return response()->json(['message' => 'Carga no encontrada.'], 404);
        }
        if ($upload->status === 'completed') {
            return response()->json(['status' => 'completed', 'drive_url' => $upload->drive_url]);
        }
        if (!$upload->drive_session_uri || empty($upload->metadata['upload_size'])) {
            return response()->json(['message' => 'La sesión de carga no es válida.'], 422);
        }

        try {
            $result = $drive->getResumableUploadStatus(
                $upload->drive_session_uri,
                (int) $upload->metadata['upload_size']
            );
            if (!$result['complete']) {
                return response()->json([
                    'status' => 'uploading',
                    'received_bytes' => $result['received_bytes'],
                    'message' => 'Google Drive todavía no recibió el archivo completo.',
                ], 409);
            }

            $file = $result['file'];
            if (
                empty($file['id'])
                || ($file['name'] ?? null) !== $upload->original_name
                || (int) ($file['size'] ?? 0) !== (int) $upload->metadata['upload_size']
            ) {
                throw new \RuntimeException('Google Drive no confirmó el archivo esperado.');
            }
            $driveUrl = $file['webViewLink'] ?? ('https://drive.google.com/file/d/' . $file['id'] . '/view');

            DB::transaction(function () use ($upload, $driveUrl, $completion) {
                $upload->update([
                    'status' => 'completed',
                    'drive_url' => $driveUrl,
                    'drive_session_uri' => null,
                    'error_message' => null,
                ]);
                $completion->apply($upload, $driveUrl);
            });

            return response()->json(['status' => 'completed', 'drive_url' => $driveUrl]);
        } catch (\Throwable $e) {
            Log::error('Error finalizando carga directa a Drive: ' . $e->getMessage());
            return response()->json(['message' => 'No se pudo confirmar la carga en Google Drive.'], 502);
        }
    }

    public function fail(
        Request $request,
        string $uuid,
        GoogleDriveService $drive,
        FileUploadCompletionService $completion
    )
    {
        $request->validate(['message' => 'nullable|string|max:1000']);
        $upload = FileUpload::where('uuid', $uuid)->first();
        if (!$upload) {
            return response()->json(['message' => 'Carga no encontrada.'], 404);
        }
        if ($upload->status === 'completed') {
            return response()->json(['status' => 'completed', 'drive_url' => $upload->drive_url]);
        }

        // The browser may have lost the final response after Drive committed the
        // file. Reconcile with Drive before recording a failed upload.
        if ($upload->drive_session_uri && !empty($upload->metadata['upload_size'])) {
            try {
                $result = $drive->getResumableUploadStatus(
                    $upload->drive_session_uri,
                    (int) $upload->metadata['upload_size']
                );
                if (
                    $result['complete']
                    && !empty($result['file']['id'])
                    && ($result['file']['name'] ?? null) === $upload->original_name
                    && (int) ($result['file']['size'] ?? 0) === (int) $upload->metadata['upload_size']
                ) {
                    $file = $result['file'];
                    $driveUrl = $file['webViewLink'] ?? ('https://drive.google.com/file/d/' . $file['id'] . '/view');
                    DB::transaction(function () use ($upload, $driveUrl, $completion) {
                        $upload->update([
                            'status' => 'completed',
                            'drive_url' => $driveUrl,
                            'drive_session_uri' => null,
                            'error_message' => null,
                        ]);
                        $completion->apply($upload, $driveUrl);
                    });
                    return response()->json(['status' => 'completed', 'drive_url' => $driveUrl]);
                }
            } catch (\Throwable $e) {
                Log::warning('No se pudo reconciliar la carga antes de marcarla fallida: ' . $e->getMessage());
            }
        }

        if ($upload->status !== 'completed') {
            $upload->update([
                'status' => 'failed',
                'error_message' => $request->input('message', 'La carga desde el navegador no pudo completarse.'),
                'drive_session_uri' => null,
            ]);
        }
        return response()->json(['status' => $upload->fresh()->status]);
    }

    /**
     * Upload a document file
     */
    public function upload(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:pdf|max:102400', // 100MB max
        ]);

        try {
            $file = $request->file('file');

            // Generate unique filename
            $filename = time() . '_' . Str::random(10) . '.' . $file->getClientOriginalExtension();

            // Store file in public/documentos/pagos-docentes
            $path = $file->storeAs('documentos/pagos-docentes', $filename, 'public');

            // Generate full public URL with backend domain
            $url = url(Storage::url($path));

            return response()->json([
                'success' => true,
                'url' => $url,
                'filename' => $filename,
                'path' => $path,
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al subir el archivo: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Delete a document file
     */
    public function delete(Request $request)
    {
        $request->validate([
            'path' => 'required|string',
        ]);

        try {
            if (Storage::disk('public')->exists($request->path)) {
                Storage::disk('public')->delete($request->path);

                return response()->json([
                    'success' => true,
                    'message' => 'Archivo eliminado correctamente',
                ], 200);
            }

            return response()->json([
                'success' => false,
                'message' => 'Archivo no encontrado',
            ], 404);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al eliminar el archivo: ' . $e->getMessage(),
            ], 500);
        }
    }
}
