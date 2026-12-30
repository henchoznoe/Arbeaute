import { apiSend } from '@/lib/api/client'

/** Port client de `lib/actions/late-requests.ts` (version Next.js). */
export interface LateRequestResult {
  ok: boolean
  message: string
  reason?: 'INVALID_CUSTOMER' | 'SLOT_TAKEN' | 'TOO_MANY' | 'UNKNOWN'
  request?: {
    serviceLabel: string
    dateLabel: string
    answerByLabel: string
    priceLabel: string
    acknowledgementEmailTo: string | null
  }
}

export const createLateRequest = async (
  input: unknown,
): Promise<LateRequestResult> =>
  (await apiSend<LateRequestResult>('/api/late-requests', input)) ?? {
    ok: false,
    reason: 'UNKNOWN',
    message:
      'La demande n’a pas pu être envoyée. Vérifiez votre connexion internet, puis réessayez.',
  }

/** Retire une demande encore en attente, depuis « Mes rendez-vous ». */
export const withdrawLateRequest = async (
  requestId: string,
): Promise<{ ok: boolean; message: string }> =>
  (await apiSend<{ ok: boolean; message: string }>(
    `/api/me/late-requests/${encodeURIComponent(requestId)}/withdraw`,
  )) ?? {
    ok: false,
    message:
      'Le retrait n’a pas pu être envoyé. Vérifiez votre connexion internet, puis réessayez.',
  }
