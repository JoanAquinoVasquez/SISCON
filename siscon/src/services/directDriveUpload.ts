import axios from '../lib/axios';
import { uploadFileToDriveResumably } from './googleDriveResumableUpload';

export type DirectUploadType = 'expediente' | 'pago_docente' | 'pago_coordinador' | 'devolucion';

type UploadSession = {
  upload_uuid: string;
  upload_url: string;
  chunk_size: number;
};

export async function startDirectDriveUpload(type: DirectUploadType, id: number, file: File) {
  const response = await axios.post<UploadSession>('/file-uploads/resumable', {
    uploadable_type: type,
    uploadable_id: id,
    original_name: file.name,
    size: file.size,
  });
  return response.data;
}

export async function uploadDirectDriveFile(
  session: UploadSession,
  file: File,
  onProgress: (percent: number) => void,
) {
  await uploadFileToDriveResumably(session.upload_url, file, onProgress);

  // A lost response from the completion endpoint must not strand a completed file.
  let lastError: unknown;
  for (let attempt = 0; attempt < 3; attempt++) {
    try {
      const response = await axios.post(`/file-uploads/${session.upload_uuid}/complete`);
      onProgress(100);
      return response.data;
    } catch (error) {
      lastError = error;
      if (attempt < 2) await new Promise((resolve) => setTimeout(resolve, 700 * (attempt + 1)));
    }
  }
  throw lastError;
}

export async function failDirectDriveUpload(uuid: string, message: string) {
  try {
    await axios.post(`/file-uploads/${uuid}/fail`, { message: message.slice(0, 1000) });
  } catch {
    // Preserve the original upload error for the user.
  }
}
