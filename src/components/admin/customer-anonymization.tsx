import { type FormEvent, useState, useTransition } from 'react'
import { Notice } from '@/components/admin/admin-page'
import { Button } from '@/components/ui/button'
import { FormField, formControlClass } from '@/components/ui/form-field'
import {
  type AnonymizationPreview,
  confirmCustomerAnonymization,
  previewCustomerAnonymization,
} from '@/lib/actions/admin-data'

export const CustomerAnonymization = () => {
  const [preview, setPreview] = useState<AnonymizationPreview | null>(null)
  const [confirmation, setConfirmation] = useState('')
  const [message, setMessage] = useState<string | null>(null)
  const [isError, setIsError] = useState(false)
  const [isPending, startTransition] = useTransition()

  const handlePreview = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    setPreview(null)
    setConfirmation('')
    startTransition(async () => {
      const result = await previewCustomerAnonymization({
        email: form.get('email'),
      })
      setIsError(!result.ok)
      setMessage(result.message)
      setPreview(result.preview ?? null)
    })
  }

  const handleConfirmation = () => {
    if (!preview) return
    startTransition(async () => {
      const result = await confirmCustomerAnonymization({
        customerId: preview.customerId,
        confirmation,
      })
      setIsError(!result.ok)
      setMessage(result.message)
      if (result.ok) {
        setPreview(null)
        setConfirmation('')
      }
    })
  }

  return (
    <>
      <form onSubmit={handlePreview} className="flex flex-wrap items-end gap-2">
        <FormField
          controlId="anonymization-email"
          label="Son adresse e-mail"
          className="min-w-60 flex-1"
        >
          <input
            id="anonymization-email"
            name="email"
            type="email"
            required
            autoComplete="off"
            className={formControlClass}
          />
        </FormField>
        <Button type="submit" variant="outline" size="lg" disabled={isPending}>
          {isPending ? 'Un instant…' : 'Chercher'}
        </Button>
      </form>

      {message ? (
        <Notice tone={isError ? 'danger' : 'success'} className="mt-4">
          {message}
        </Notice>
      ) : null}

      {preview ? (
        <div className="mt-5 rounded-xl border border-destructive/40 p-5">
          <p className="text-lg font-medium">{preview.displayName}</p>
          <p className="mt-1 leading-relaxed text-muted-foreground">
            {preview.appointmentCount} rendez-vous et {preview.activityCount}{' '}
            ligne{preview.activityCount > 1 ? 's' : ''} de l’historique perdront
            son nom
          </p>
          <FormField
            controlId="anonymization-confirmation"
            label="Pour confirmer, recopiez cette phrase"
            help={
              <span className="text-base font-medium text-foreground select-all">
                {preview.confirmation}
              </span>
            }
            className="mt-5"
          >
            <input
              id="anonymization-confirmation"
              value={confirmation}
              onChange={event => setConfirmation(event.target.value)}
              autoComplete="off"
              spellCheck={false}
              className={formControlClass}
            />
          </FormField>
          <Button
            type="button"
            variant="destructive"
            size="lg"
            disabled={isPending || confirmation !== preview.confirmation}
            onClick={handleConfirmation}
            className="mt-4 w-full sm:w-auto"
          >
            {isPending ? 'Un instant…' : 'Effacer pour toujours'}
          </Button>
        </div>
      ) : null}
    </>
  )
}
