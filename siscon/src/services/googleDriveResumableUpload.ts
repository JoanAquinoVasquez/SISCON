type XhrResult = {
  status: number;
  body: string;
  range: string | null;
};

const wait = (milliseconds: number) => new Promise((resolve) => setTimeout(resolve, milliseconds));

function putChunk(
  uploadUrl: string,
  file: File,
  start: number,
  endExclusive: number,
  onProgress?: (percent: number) => void,
): Promise<XhrResult> {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open('PUT', uploadUrl);
    xhr.setRequestHeader('Content-Type', file.type || 'application/octet-stream');
    xhr.setRequestHeader('Content-Range', `bytes ${start}-${endExclusive - 1}/${file.size}`);
    xhr.upload.onprogress = (event) => {
      if (event.lengthComputable && onProgress) {
        onProgress(Math.min(99, Math.round(((start + event.loaded) / file.size) * 100)));
      }
    };
    xhr.onload = () => resolve({
      status: xhr.status,
      body: xhr.responseText,
      range: xhr.getResponseHeader('Range'),
    });
    xhr.onerror = () => reject(new Error('Se interrumpió la conexión con Google Drive.'));
    xhr.ontimeout = () => reject(new Error('La conexión con Google Drive tardó demasiado.'));
    xhr.timeout = 120_000;
    xhr.send(file.slice(start, endExclusive));
  });
}

async function getDriveOffset(uploadUrl: string, fileSize: number): Promise<{ offset: number; completed?: any }> {
  const result = await new Promise<XhrResult>((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open('PUT', uploadUrl);
    xhr.setRequestHeader('Content-Range', `bytes */${fileSize}`);
    xhr.onload = () => resolve({
      status: xhr.status,
      body: xhr.responseText,
      range: xhr.getResponseHeader('Range'),
    });
    xhr.onerror = () => reject(new Error('No se pudo consultar el avance de Google Drive.'));
    xhr.timeout = 30_000;
    xhr.ontimeout = () => reject(new Error('Google Drive no respondió al consultar la carga.'));
    xhr.send();
  });

  if (result.status === 200 || result.status === 201) {
    return { offset: fileSize, completed: JSON.parse(result.body || '{}') };
  }
  if (result.status !== 308) {
    throw new Error(`Google Drive no pudo reanudar la carga (HTTP ${result.status}).`);
  }

  const match = result.range?.match(/bytes=0-(\d+)/);
  return { offset: match ? Number(match[1]) + 1 : 0 };
}

/** Uploads directly to Drive in resumable 8 MiB chunks, without sending bytes through SISCON. */
export async function uploadFileToDriveResumably(
  uploadUrl: string,
  file: File,
  onProgress?: (percent: number) => void,
): Promise<void> {
  const chunkSize = 8 * 1024 * 1024; // Multiple of Drive's required 256 KiB granularity.
  let offset = 0;
  let retries = 0;

  while (offset < file.size) {
    const endExclusive = Math.min(offset + chunkSize, file.size);
    let result: XhrResult;
    try {
      result = await putChunk(uploadUrl, file, offset, endExclusive, onProgress);
    } catch (error) {
      if (++retries > 5) throw error;
      await wait(Math.min(1000 * 2 ** (retries - 1), 8000));
      const state = await getDriveOffset(uploadUrl, file.size);
      if (state.completed) {
        onProgress?.(100);
        return;
      }
      offset = state.offset;
      continue;
    }

    if (result.status === 200 || result.status === 201) {
      onProgress?.(100);
      return;
    }

    if (result.status === 308) {
      const match = result.range?.match(/bytes=0-(\d+)/);
      let acceptedOffset = match ? Number(match[1]) + 1 : offset;
      if (!match) {
        const state = await getDriveOffset(uploadUrl, file.size);
        if (state.completed) {
          onProgress?.(100);
          return;
        }
        acceptedOffset = state.offset;
      }
      if (acceptedOffset <= offset) {
        if (++retries > 5) throw new Error('Google Drive no avanzó la carga después de varios intentos.');
        const state = await getDriveOffset(uploadUrl, file.size);
        if (state.completed) {
          onProgress?.(100);
          return;
        }
        offset = state.offset;
        await wait(Math.min(1000 * 2 ** (retries - 1), 8000));
        continue;
      }
      retries = 0;
      offset = acceptedOffset;
      onProgress?.(Math.min(99, Math.round((offset / file.size) * 100)));
      continue;
    }

    if (result.status >= 500 && ++retries <= 5) {
      await wait(Math.min(1000 * 2 ** (retries - 1), 8000));
      const state = await getDriveOffset(uploadUrl, file.size);
      if (state.completed) {
        onProgress?.(100);
        return;
      }
      offset = state.offset;
      continue;
    }

    throw new Error(`Google Drive rechazó la carga (HTTP ${result.status}).`);
  }
}
