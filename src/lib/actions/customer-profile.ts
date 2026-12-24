import { apiSend } from '@/lib/api/client'

interface ProfileResult {
  ok: boolean
  message: string
}

const send = async (path: string, body: unknown): Promise<ProfileResult> =>
  (await apiSend<ProfileResult>(path, body)) ?? {
    ok: false,
    message:
      'Rien n’a été enregistré. Vérifiez votre connexion internet, puis réessayez.',
  }

export const saveCustomerProfile = (input: {
  phone: string
  remindersEnabled: boolean
}): Promise<ProfileResult> => send('/api/me/profile', input)

/** Envoie un code à la nouvelle adresse ; rien ne change encore. */
export const requestNewEmail = (email: string): Promise<ProfileResult> =>
  send('/api/me/email', { email })

export const confirmNewEmail = (
  email: string,
  code: string,
): Promise<ProfileResult> => send('/api/me/email/confirm', { email, code })
