import { useState, useTransition } from 'react'
import { ErrorNote } from '@/components/reservation/wizard-parts'
import { Button } from '@/components/ui/button'
import { FormField, formControlClass } from '@/components/ui/form-field'
import {
  confirmNewEmail,
  requestNewEmail,
  saveCustomerProfile,
} from '@/lib/actions/customer-profile'
import { useRefresh } from '@/lib/api/refresh'
import { contact } from '@/lib/constants/contact'

const linkClass =
  'inline-flex min-h-11 items-center underline underline-offset-4'

interface SectionProps {
  /** Le message de réussite s'affiche en haut de page. */
  onChanged: (message: string) => void
}

/** L'adresse change en deux temps : le code prouve qu'on lit la nouvelle boîte. */
const EmailSection = ({
  current,
  onChanged,
}: Readonly<SectionProps & { current: string }>) => {
  const router = useRefresh()
  const [step, setStep] = useState<'closed' | 'email' | 'code'>('closed')
  const [email, setEmail] = useState('')
  const [code, setCode] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [pending, startTransition] = useTransition()

  const submit = () =>
    startTransition(async () => {
      setError(null)
      const result =
        step === 'code'
          ? await confirmNewEmail(email, code)
          : await requestNewEmail(email)
      if (!result.ok) {
        setError(result.message)
        return
      }
      setCode('')
      if (step === 'email') {
        setStep('code')
        return
      }
      setStep('closed')
      setEmail('')
      onChanged(result.message)
      router.refresh()
    })

  if (step === 'closed')
    return (
      <div>
        <p className="font-medium">Adresse e-mail</p>
        <p className="mt-1 text-lg wrap-anywhere">{current}</p>
        <button
          type="button"
          onClick={() => setStep('email')}
          className={linkClass}
        >
          Changer d’adresse
        </button>
      </div>
    )

  return (
    <form
      onSubmit={event => {
        event.preventDefault()
        if (!pending) submit()
      }}
      className="space-y-4"
    >
      {step === 'email' ? (
        <FormField
          controlId="new-email"
          label="Nouvelle adresse e-mail"
          help="Vous y recevrez un code. Rien ne change avant."
          helpId="new-email-help"
        >
          <input
            id="new-email"
            type="email"
            // Le champ remplace le bouton qu'on vient de toucher.
            // biome-ignore lint/a11y/noAutofocus: la suite attendue du geste qu'on vient de faire.
            autoFocus
            value={email}
            onChange={event => setEmail(event.target.value)}
            required
            maxLength={254}
            autoComplete="email"
            aria-describedby="new-email-help"
            className={formControlClass}
          />
        </FormField>
      ) : (
        <>
          <p className="leading-relaxed wrap-anywhere" role="status">
            Un code est parti à {email}. Il arrive en une minute environ.
            Regardez aussi dans les indésirables.
          </p>
          <FormField controlId="new-email-code" label="Code à 6 chiffres">
            <input
              id="new-email-code"
              // biome-ignore lint/a11y/noAutofocus: la suite attendue du geste qu'on vient de faire.
              autoFocus
              value={code}
              onChange={event => setCode(event.target.value)}
              inputMode="numeric"
              autoComplete="one-time-code"
              required
              maxLength={10}
              className={`${formControlClass} text-2xl tracking-widest tabular-nums`}
            />
          </FormField>
        </>
      )}
      {error ? <ErrorNote>{error}</ErrorNote> : null}
      <div className="flex flex-wrap items-center gap-x-5 gap-y-2">
        <Button
          type="submit"
          size="lg"
          aria-disabled={pending}
          className="aria-disabled:opacity-50"
        >
          {pending
            ? 'Un instant…'
            : step === 'email'
              ? 'Recevoir un code'
              : 'Changer d’adresse'}
        </Button>
        <button
          type="button"
          onClick={() => {
            // Une faute de frappe se corrige sans tout recommencer.
            setStep(step === 'code' ? 'email' : 'closed')
            setError(null)
          }}
          className={linkClass}
        >
          {step === 'code' ? 'Corriger l’adresse' : 'Ne rien changer'}
        </button>
      </div>
    </form>
  )
}

const PhoneAndReminders = ({
  phone,
  remindersEnabled,
  onChanged,
}: Readonly<SectionProps & { phone: string; remindersEnabled: boolean }>) => {
  const router = useRefresh()
  const [error, setError] = useState<string | null>(null)
  const [pending, startTransition] = useTransition()

  return (
    <form
      onSubmit={event => {
        event.preventDefault()
        if (pending) return
        const form = new FormData(event.currentTarget)
        startTransition(async () => {
          setError(null)
          const result = await saveCustomerProfile({
            phone: String(form.get('phone') ?? ''),
            remindersEnabled: form.get('remindersEnabled') === 'on',
          })
          if (!result.ok) {
            setError(result.message)
            return
          }
          onChanged(result.message)
          router.refresh()
        })
      }}
      className="space-y-4"
    >
      <FormField controlId="own-phone" label="Téléphone">
        <input
          id="own-phone"
          name="phone"
          type="tel"
          autoComplete="tel"
          defaultValue={phone}
          required
          maxLength={64}
          className={formControlClass}
        />
      </FormField>
      <label className="flex min-h-11 cursor-pointer items-start gap-3 py-2 leading-relaxed">
        <input
          type="checkbox"
          name="remindersEnabled"
          defaultChecked={remindersEnabled}
          className="mt-1 size-5 shrink-0 accent-primary"
        />
        Me rappeler mes rendez-vous par e-mail, deux jours ouvrables avant et la
        veille
      </label>
      {error ? <ErrorNote>{error}</ErrorNote> : null}
      <Button
        type="submit"
        variant="outline"
        size="lg"
        aria-disabled={pending}
        className="aria-disabled:opacity-50"
      >
        {pending ? 'Un instant…' : 'Enregistrer'}
      </Button>
    </form>
  )
}

/** Ce que la personne corrige elle-même ; le nom reste à Arzu. */
export const CustomerDetails = ({
  customer,
  onChanged,
}: Readonly<
  SectionProps & {
    customer: {
      firstName: string | null
      lastName: string
      email: string
      phone: string
      remindersEnabled: boolean
    }
  }
>) => (
  <div className="space-y-8 pt-2 pb-4">
    <div>
      <p className="font-medium">Nom</p>
      <p className="mt-1 text-lg wrap-anywhere">
        {[customer.firstName, customer.lastName].filter(Boolean).join(' ')}
      </p>
      <p className="mt-1 text-sm text-muted-foreground">
        Pour le corriger, appelez le{' '}
        <a
          href={`tel:${contact.phoneRaw}`}
          className="whitespace-nowrap underline underline-offset-4"
        >
          {contact.phone}
        </a>
      </p>
    </div>
    <PhoneAndReminders
      phone={customer.phone}
      remindersEnabled={customer.remindersEnabled}
      onChanged={onChanged}
    />
    <EmailSection current={customer.email} onChanged={onChanged} />
    <a href="/api/me/data" download className={linkClass}>
      Télécharger mes données
    </a>
  </div>
)
