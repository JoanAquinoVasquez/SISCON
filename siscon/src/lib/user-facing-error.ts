const internalErrorPattern = /SQLSTATE|SQL:|Integrity constraint|Connection:|Illuminate\\|Symfony\\|vendor\/|Stack trace| in \/home\/| in [A-Z]:\\/i;

export function getUserFacingError(error: any, fallback: string): string {
  const status = error?.response?.status;
  const message = error?.response?.data?.message || error?.message;

  if (status === 413) return 'El archivo supera el tamaño máximo permitido.';
  if (typeof message === 'string' && message.trim() && !internalErrorPattern.test(message)) {
    return message;
  }

  return fallback;
}
