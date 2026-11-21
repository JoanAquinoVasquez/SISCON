<?php

namespace App\Services;

class GoogleDriveService
{
    protected $client;

    public function __construct()
    {
        $this->client = new \Google\Client();
        $this->client->setClientId(config('google.client_id'));
        $this->client->setClientSecret(config('google.client_secret'));
        $this->client->setAccessType('offline');

        $refreshToken = env('GOOGLE_SHEETS_REFRESH_TOKEN');
        if ($refreshToken) {
            $this->client->refreshToken($refreshToken);
        }
    }

    /**
     * Upload a file to Google Drive.
     * 
     * @param \Illuminate\Http\UploadedFile $file The file to upload.
     * @param string|null $folderId The folder ID to upload to (optional).
     * @return string|null The web view link of the uploaded file.
     */
    public function uploadFile($file, $folderId = null)
    {
        // Increase memory limit, execution time, and prevent user abort for large file uploads
        ini_set('memory_limit', '1024M');
        set_time_limit(600);
        @ignore_user_abort(true);

        try {
            $service = new \Google\Service\Drive($this->client);
            $driveFile = new \Google\Service\Drive\DriveFile();

            $driveFile->setName($file->getClientOriginalName());

            if ($folderId) {
                $driveFile->setParents([$folderId]);
            }

            // Defer execution to get the request object
            $this->client->setDefer(true);
            $request = $service->files->create($driveFile, [
                'fields' => 'id, webViewLink, webContentLink'
            ]);
            $this->client->setDefer(false);

            // Chunk size of 4MB (must be a multiple of 256KB = 262144 bytes)
            // 4MB = 4,194,304 bytes -> 4x faster than 1MB chunks for large files (e.g. 86MB)
            $chunkSize = 4 * 1024 * 1024;
            $media = new \Google\Http\MediaFileUpload(
                $this->client,
                $request,
                $file->getMimeType(),
                null,
                true,
                $chunkSize
            );
            $media->setFileSize($file->getSize());

            $status = false;
            $handle = fopen($file->getRealPath(), 'rb');
            if ($handle === false) {
                throw new \Exception("Cannot open file stream for upload");
            }

            while (!$status && !feof($handle)) {
                $chunk = fread($handle, $chunkSize);
                if ($chunk === false) {
                    fclose($handle);
                    throw new \Exception("Failed reading file chunk");
                }
                $status = $media->nextChunk($chunk);
            }

            fclose($handle);

            if ($status !== false) {
                return $status->webViewLink;
            }

            return null;
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Error uploading file to Drive (' . $file->getClientOriginalName() . '): ' . $e->getMessage(), [
                'exception' => $e
            ]);
            return null;
        }
    }

    /** Start a Drive resumable session without proxying the file through SISCON. */
    public function startResumableUpload(string $name, string $mimeType, int $size, ?string $origin = null): string
    {
        $accessToken = $this->getAccessToken();
        $metadata = ['name' => $name, 'mimeType' => $mimeType];
        $folderId = env('GOOGLE_DRIVE_FOLDER_ID');
        if ($folderId) {
            $metadata['parents'] = [$folderId];
        }

        $headers = [
            'Authorization' => 'Bearer ' . $accessToken,
            'Content-Type' => 'application/json; charset=UTF-8',
            'X-Upload-Content-Type' => $mimeType,
            'X-Upload-Content-Length' => (string) $size,
        ];
        if ($origin) {
            $headers['Origin'] = $origin;
        }

        $response = (new \GuzzleHttp\Client())->request(
            'POST',
            'https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable&fields=id%2Cname%2CmimeType%2Csize%2CwebViewLink%2Cparents',
            [
                'headers' => $headers,
                'json' => $metadata,
                'timeout' => 30,
            ]
        );

        $sessionUri = $response->getHeaderLine('Location');
        if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300 || !$sessionUri) {
            throw new \RuntimeException('Google Drive no devolvió una sesión de carga válida.');
        }

        return $sessionUri;
    }

    /** Ask Drive whether a resumable upload has completed or how many bytes arrived. */
    public function getResumableUploadStatus(string $sessionUri, int $size): array
    {
        if (!str_starts_with($sessionUri, 'https://www.googleapis.com/upload/drive/v3/files?')) {
            throw new \RuntimeException('La sesión de Google Drive no es válida.');
        }

        $response = (new \GuzzleHttp\Client())->request('PUT', $sessionUri, [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->getAccessToken(),
                'Content-Range' => 'bytes */' . $size,
                'Content-Length' => '0',
            ],
            'body' => '',
            'http_errors' => false,
            'timeout' => 30,
        ]);

        $status = $response->getStatusCode();
        if ($status === 200 || $status === 201) {
            return ['complete' => true, 'file' => json_decode((string) $response->getBody(), true) ?? []];
        }
        if ($status === 308) {
            $range = $response->getHeaderLine('Range');
            $received = 0;
            if (preg_match('/bytes=0-(\d+)/', $range, $matches)) {
                $received = ((int) $matches[1]) + 1;
            }
            return ['complete' => false, 'received_bytes' => $received];
        }

        throw new \RuntimeException('Google Drive respondió con HTTP ' . $status . ' al verificar la carga.');
    }

    private function getAccessToken(): string
    {
        $token = $this->client->getAccessToken();
        if (!is_array($token) || empty($token['access_token'])) {
            $refreshToken = env('GOOGLE_SHEETS_REFRESH_TOKEN');
            if (!$refreshToken) {
                throw new \RuntimeException('Falta configurar el token de Google Drive.');
            }
            $token = $this->client->fetchAccessTokenWithRefreshToken($refreshToken);
        }

        if (!is_array($token) || empty($token['access_token'])) {
            throw new \RuntimeException('No se pudo obtener acceso a Google Drive.');
        }

        return $token['access_token'];
    }
}
