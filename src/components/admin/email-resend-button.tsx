import { useState, useTransition } from 'react'
import { AppToast } from '@/components/ui/app-toast'
import { Button } from '@/components/ui/button'
import { resendFailedEmail } from '@/lib/actions/admin-emails'
import { useRefresh } from '@/lib/api/refresh'

export const EmailResendButton = ({
  deliveryId,
}: Readonly<{ deliveryId: string }>) => {
  const router = useRefresh()
  const [pending, startTransition] = useTransition()
  const [feedback, setFeedback] = useState<{
    ok: boolean
    message: string
  } | null>(null)

  const resend = () => {
    startTransition(async () => {
      const result = await resendFailedEmail(deliveryId)
      setFeedback(result)
      if (result.ok) router.refresh()
    })
  }

  return (
    <>
      <Button
        type="button"
        variant="outline"
        disabled={pending}
        onClick={resend}
        className="mt-2"
      >
        {pending ? 'Un instant…' : 'Renvoyer'}
      </Button>
      <AppToast
        open={feedback !== null}
        onOpenChange={open => {
          if (!open) setFeedback(null)
        }}
        title={feedback?.ok ? 'E-mail renvoyé' : 'L’e-mail n’est pas parti'}
        description={feedback?.message}
        variant={feedback?.ok ? 'success' : 'danger'}
      />
    </>
  )
}
