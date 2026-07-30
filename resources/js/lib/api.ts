import type { ApiErrorResponse } from '@/types';

export async function responseError(response: Response): Promise<string> {
    const payload = (await response
        .json()
        .catch(() => null)) as ApiErrorResponse | null;

    if (payload?.errors) {
        return Object.values(payload.errors).flat().join(' ');
    }

    return payload?.message ?? `Richiesta fallita con stato ${response.status}`;
}

export function errorMessage(reason: unknown): string {
    return reason instanceof Error ? reason.message : 'Errore inatteso';
}
