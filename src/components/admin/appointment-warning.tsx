import { Notice } from '@/components/admin/admin-page'
import { Button } from '@/components/ui/button'

/** Ce que l'API a relevé et qu'Arzu peut accepter d'un second appui. */
export interface AppointmentOverride {
  message: string
  outsideHours: boolean
  overlap: boolean
}

export const AppointmentWarning = ({
  override,
  pending,
  onChangeTime,
  onConfirm,
}: Readonly<{
  override: AppointmentOverride
  pending: boolean
  onChangeTime: () => void
  onConfirm: () => void
}>) => (
  <Notice tone="warning" className="mt-6 p-5">
    <p className="text-lg font-medium">Cette heure n’est pas libre</p>
    <p className="mt-1">{override.message}</p>
    <div className="mt-4 flex flex-col gap-2 sm:flex-row">
      <Button type="button" size="lg" onClick={onChangeTime} disabled={pending}>
        Choisir une autre heure
      </Button>
      <Button
        type="button"
        size="lg"
        variant="outline"
        onClick={onConfirm}
        disabled={pending}
      >
        {pending ? 'Un instant…' : 'Enregistrer quand même'}
      </Button>
    </div>
  </Notice>
)
