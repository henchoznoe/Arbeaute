import { useTransition } from 'react'
import { Button } from '@/components/ui/button'
import { decidePackageCredit } from '@/lib/actions/admin-customers'

/** Une séance annulée ou manquée : perdue pour la personne, ou à reprendre. */
export const PackageCreditChoice = ({
  sessionId,
  onDone,
}: Readonly<{
  sessionId: string
  onDone: (result: { ok: boolean; message: string }) => void
}>) => {
  const [pending, startTransition] = useTransition()
  const decide = (decision: 'COUNTED' | 'RETURNED') =>
    startTransition(async () => {
      onDone(await decidePackageCredit(sessionId, decision))
    })

  return (
    <div className="mt-4 grid gap-2 sm:flex">
      <Button
        type="button"
        size="lg"
        variant="outline"
        disabled={pending}
        onClick={() => decide('RETURNED')}
      >
        La redonner
      </Button>
      <Button
        type="button"
        size="lg"
        variant="outline"
        disabled={pending}
        onClick={() => decide('COUNTED')}
      >
        La compter comme utilisée
      </Button>
    </div>
  )
}
