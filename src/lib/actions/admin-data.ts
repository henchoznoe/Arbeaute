import { apiSend } from '@/lib/api/client'

/** Port de `lib/actions/admin-data.ts` : mêmes noms, mêmes retours. */
const NETWORK_ERROR =
  'La connexion a été interrompue. Vérifiez le réseau, puis réessayez.'

export interface AnonymizationPreview {
  customerId: string
  displayName: string
  appointmentCount: number
  activityCount: number
  confirmation: string
}

interface AnonymizationResult {
  ok: boolean
  message: string
  preview?: AnonymizationPreview
}

export const previewCustomerAnonymization = async (input: {
  email: FormDataEntryValue | null
}): Promise<AnonymizationResult> =>
  (await apiSend<AnonymizationResult>('/api/admin/anonymization/preview', {
    email: typeof input.email === 'string' ? input.email : '',
  })) ?? { ok: false, message: NETWORK_ERROR }

export const confirmCustomerAnonymization = async (input: {
  customerId: string
  confirmation: string
}): Promise<AnonymizationResult> =>
  (await apiSend<AnonymizationResult>('/api/admin/anonymization', input)) ?? {
    ok: false,
    message: NETWORK_ERROR,
  }
