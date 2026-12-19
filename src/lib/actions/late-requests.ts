import { apiSend } from '@/lib/api/client'

/** Port client de `lib/actions/late-requests.ts` (version Next.js). */
export interface LateRequestResult {
  ok: boolean
  message: string
  reason?: 'INVALID_CUSTOMER' | 'SLOT_TAKEN' | 'TOO_MANY' | 'UNKNOWN'
  request?: {
    serviceLabel: string
    dateLabel: string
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
