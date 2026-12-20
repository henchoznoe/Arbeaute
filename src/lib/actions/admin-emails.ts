import { apiSend } from '@/lib/api/client'

/** Port de `lib/actions/admin-emails.ts` : même nom, même retour. */
export const resendFailedEmail = async (
  deliveryId: string,
): Promise<{ ok: boolean; message: string }> =>
  (await apiSend<{ ok: boolean; message: string }>(
    `/api/admin/emails/${deliveryId}/resend`,
  )) ?? {
    ok: false,
    message:
      'La connexion a été interrompue. Vérifiez le réseau, puis réessayez.',
  }
