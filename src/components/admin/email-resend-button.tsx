import { useTransition } from 'react'
import { Button } from '@/components/ui/button'
import { resendFailedEmail } from '@/lib/actions/admin-emails'
import { useRefresh } from '@/lib/api/refresh'

export type ResendResult = { ok: boolean; message: string }

export const EmailResendButton = ({
  deliveryId,
  onResult,
}: Readonly<{
  deliveryId: string
  onResult: (result: ResendResult) => void
}>) => {
  const router = useRefresh()
  const [pending, startTransition] = useTransition()

  const resend = () => {
    startTransition(async () => {
      onResult(await resendFailedEmail(deliveryId))
      // Aussi après un refus : l'e-mail a pu être renvoyé depuis un autre onglet.
      router.refresh()
    })
  }

  return (
    <Button
      type="button"
      variant="outline"
      disabled={pending}
      onClick={resend}
      className="mt-2"
    >
      {pending ? 'Un instant…' : 'Renvoyer'}
    </Button>
  )
}
