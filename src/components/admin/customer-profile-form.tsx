import { type FormEvent, useEffect, useState, useTransition } from 'react'
import { PersonFields, readPerson } from '@/components/admin/appointment-fields'
import { ErrorNote } from '@/components/reservation/wizard-parts'
import { AppToast } from '@/components/ui/app-toast'
import { Button } from '@/components/ui/button'
import { ConfirmDialog } from '@/components/ui/confirm-dialog'
import { FormField, formControlClass } from '@/components/ui/form-field'
import { saveAdminCustomerProfile } from '@/lib/actions/admin-customers'
import type { AdminCustomer } from '@/lib/admin/search'
import { useRefresh } from '@/lib/api/refresh'
import { formatPhoneForDisplay } from '@/lib/reservation/identity'

export const CustomerProfileForm = ({
  customer,
}: Readonly<{ customer: AdminCustomer }>) => {
  const router = useRefresh()
  const [pending, startTransition] = useTransition()
  const [error, setError] = useState<string | null>(null)
  const [saved, setSaved] = useState<string | null>(null)
  const [editing, setEditing] = useState(false)
  const [dirty, setDirty] = useState(false)

  useEffect(() => {
    if (!dirty) return
    const warnBeforeLeaving = (event: BeforeUnloadEvent) => {
      event.preventDefault()
    }
    window.addEventListener('beforeunload', warnBeforeLeaving)
    return () => window.removeEventListener('beforeunload', warnBeforeLeaving)
  }, [dirty])

  const close = () => {
    setDirty(false)
    setEditing(false)
    setError(null)
  }

  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    startTransition(async () => {
      setError(null)
      const result = await saveAdminCustomerProfile({
        customerId: customer.id,
        ...readPerson(form),
        internalNote: String(form.get('internalNote') ?? ''),
        preferences: String(form.get('preferences') ?? ''),
        allergies: String(form.get('allergies') ?? ''),
      })
      if (!result.ok) {
        setError(result.message)
        return
      }
      close()
      setSaved(result.message)
      router.refresh()
    })
  }

  return (
    <>
      {editing ? (
        <form onSubmit={submit} onChange={() => setDirty(true)}>
          <PersonFields
            person={{
              firstName: customer.firstName ?? '',
              lastName: customer.lastName,
              email: customer.email,
              phone: customer.phone,
            }}
          />
          <FormField
            controlId="customer-allergies"
            label="Allergies"
            optional
            help="Signalées dans l’agenda. Notez seulement ce que la personne accepte."
            className="mt-5"
          >
            <textarea
              id="customer-allergies"
              name="allergies"
              rows={2}
              maxLength={500}
              defaultValue={customer.allergies ?? ''}
              className={`${formControlClass} py-3`}
            />
          </FormField>
          <FormField
            controlId="customer-preferences"
            label="Préférences"
            optional
            help="Par exemple : plutôt le matin, musique basse"
            className="mt-5"
          >
            <textarea
              id="customer-preferences"
              name="preferences"
              rows={3}
              maxLength={500}
              defaultValue={customer.preferences ?? ''}
              className={`${formControlClass} py-3`}
            />
          </FormField>
          <FormField
            controlId="customer-internal-note"
            label="Votre note"
            optional
            help="Elle n’apparaît jamais sur le site"
            className="mt-5"
          >
            <textarea
              id="customer-internal-note"
              name="internalNote"
              rows={4}
              maxLength={2000}
              defaultValue={customer.internalNote ?? ''}
              className={`${formControlClass} py-3`}
            />
          </FormField>
          <p className="mt-5 leading-relaxed text-muted-foreground">
            Les rendez-vous à venir prennent aussi ces nouvelles coordonnées.
          </p>
          {error ? <ErrorNote>{error}</ErrorNote> : null}
          <div className="mt-6 flex flex-col gap-2 sm:flex-row">
            <Button type="submit" size="lg" disabled={pending}>
              {pending ? 'Un instant…' : 'Enregistrer'}
            </Button>
            {dirty ? (
              <ConfirmDialog
                title="Abandonner les changements ?"
                description="Ce que vous venez d’écrire sera perdu."
                confirmLabel="Oui, abandonner"
                cancelLabel="Non, continuer"
                onConfirm={close}
                trigger={
                  <Button
                    type="button"
                    size="lg"
                    variant="outline"
                    disabled={pending}
                  >
                    Ne rien changer
                  </Button>
                }
              />
            ) : (
              <Button type="button" size="lg" variant="outline" onClick={close}>
                Ne rien changer
              </Button>
            )}
          </div>
        </form>
      ) : (
        <>
          <dl className="grid gap-5 sm:grid-cols-2">
            {[
              ['Téléphone', formatPhoneForDisplay(customer.phone)],
              ['E-mail', customer.email],
              ['Allergies', customer.allergies],
              ['Préférences', customer.preferences],
              ['Votre note', customer.internalNote],
              [
                'Rappels',
                customer.remindersEnabled
                  ? null
                  : 'Cette personne n’en veut pas',
              ],
            ].map(([label, value]) =>
              value ? (
                <div key={label}>
                  <dt className="text-muted-foreground">{label}</dt>
                  <dd className="mt-0.5 text-lg leading-snug wrap-anywhere whitespace-pre-wrap">
                    {value}
                  </dd>
                </div>
              ) : null,
            )}
          </dl>
          <Button
            type="button"
            variant="outline"
            className="mt-5"
            onClick={() => setEditing(true)}
          >
            Modifier
          </Button>
        </>
      )}
      <AppToast
        open={saved !== null}
        onOpenChange={open => {
          if (!open) setSaved(null)
        }}
        title="C’est enregistré"
        description={saved ?? undefined}
      />
    </>
  )
}
