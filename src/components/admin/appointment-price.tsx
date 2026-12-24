import { useState, useTransition } from 'react'
import { ErrorNote } from '@/components/reservation/wizard-parts'
import { AppToast } from '@/components/ui/app-toast'
import { Button } from '@/components/ui/button'
import { FormField, formControlClass } from '@/components/ui/form-field'
import { setAppointmentPrice } from '@/lib/actions/admin'
import { useRefresh } from '@/lib/api/refresh'
import { parsePriceCents } from '@/lib/utils/format'

export const INVALID_PRICE =
  'Écrivez un montant en francs, par exemple 80 ou 75.50.'

export const PriceField = ({
  id = 'appointment-price',
  value,
  onChange,
  help,
}: Readonly<{
  /** Unique dans la page : une visite a plusieurs prix. */
  id?: string
  value: string
  onChange: (value: string) => void
  help?: string
}>) => (
  <FormField controlId={id} label="Prix (CHF)" help={help}>
    <input
      id={id}
      inputMode="decimal"
      autoComplete="off"
      required
      maxLength={12}
      value={value}
      onChange={event => onChange(event.target.value)}
      className={formControlClass}
    />
  </FormField>
)

/** Un rabais, un geste, un soin raccourci : ce prix ne vaut que pour cette fois. */
export const AppointmentPriceForm = ({
  appointmentId,
  priceCents,
}: Readonly<{ appointmentId: string; priceCents: number }>) => {
  const router = useRefresh()
  const [value, setValue] = useState(String(priceCents / 100))
  const [error, setError] = useState<string | null>(null)
  const [saved, setSaved] = useState<string | null>(null)
  const [pending, startTransition] = useTransition()

  return (
    <form
      onSubmit={event => {
        event.preventDefault()
        const cents = parsePriceCents(value)
        if (cents === null) {
          setError(INVALID_PRICE)
          return
        }
        setError(null)
        startTransition(async () => {
          const result = await setAppointmentPrice(appointmentId, cents)
          if (result.ok) {
            setSaved(result.message)
            router.refresh()
          } else setError(result.message)
        })
      }}
      className="space-y-4 pt-1 pb-6"
    >
      <PriceField
        value={value}
        onChange={setValue}
        help="Seulement pour ce rendez-vous. Mettez 0 pour l’offrir."
      />
      {error ? <ErrorNote>{error}</ErrorNote> : null}
      <Button type="submit" disabled={pending}>
        {pending ? 'Un instant…' : 'Enregistrer ce prix'}
      </Button>
      <AppToast
        open={saved !== null}
        onOpenChange={open => {
          if (!open) setSaved(null)
        }}
        title="C’est enregistré"
        description={saved ?? undefined}
      />
    </form>
  )
}
