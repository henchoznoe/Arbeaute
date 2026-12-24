import { useState, useTransition } from 'react'
import { Honeypot } from '@/components/reservation/customer-fields'
import { ErrorNote } from '@/components/reservation/wizard-parts'
import { Button } from '@/components/ui/button'
import { FormField, formControlClass } from '@/components/ui/form-field'
import { requestSignInCode, signInWithCode } from '@/lib/actions/reservation'

/**
 * Prouver qu'on lit bien sa boîte : l'adresse, puis le code reçu. L'appareil
 * reste ensuite reconnu trente jours, et les liens des e-mails évitent le code.
 */
export const SignInForm = ({
  onSignedIn,
  notice = null,
}: Readonly<{
  onSignedIn: () => void
  /** Pourquoi on se retrouve ici ; s'efface dès qu'un code est demandé. */
  notice?: string | null
}>) => {
  const [email, setEmail] = useState('')
  const [website, setWebsite] = useState('')
  const [code, setCode] = useState('')
  const [sent, setSent] = useState(false)
  const [resent, setResent] = useState(false)
  const [error, setError] = useState(notice)
  const [pending, startTransition] = useTransition()

  const send = (again = false) =>
    startTransition(async () => {
      setError(null)
      setResent(false)
      const result = await requestSignInCode(email, website)
      if (!result.ok) {
        setError(result.message)
        return
      }
      setCode('')
      setSent(true)
      setResent(again)
    })

  const open = () =>
    startTransition(async () => {
      setError(null)
      setResent(false)
      const result = await signInWithCode(email, code)
      if (result.ok) onSignedIn()
      else setError(result.message)
    })

  return (
    <form
      onSubmit={event => {
        event.preventDefault()
        if (pending) return
        if (sent) open()
        else send()
      }}
      className="max-w-md space-y-5"
    >
      {sent ? (
        <>
          <p className="text-lg leading-relaxed wrap-anywhere" role="status">
            {resent ? 'Un nouveau code est parti' : 'Un code est parti'} à{' '}
            {email}. Il arrive en une minute environ. Regardez aussi dans les
            indésirables.
          </p>
          <FormField
            controlId="sign-in-code"
            label="Code à 6 chiffres"
            className="text-base"
          >
            <input
              id="sign-in-code"
              // Le champ vient de remplacer celui de l'adresse, qui avait le focus.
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
      ) : (
        <>
          <FormField
            controlId="sign-in-email"
            label="Votre adresse e-mail"
            help="Celle utilisée pour réserver. Vous y recevrez un code."
            helpId="sign-in-email-help"
            className="text-base [&>span]:text-base"
          >
            <input
              id="sign-in-email"
              type="email"
              value={email}
              onChange={event => setEmail(event.target.value)}
              required
              maxLength={254}
              autoComplete="email"
              aria-describedby="sign-in-email-help"
              className={formControlClass}
            />
          </FormField>
          <Honeypot value={website} onChange={setWebsite} />
        </>
      )}
      {error ? <ErrorNote>{error}</ErrorNote> : null}
      <Button
        type="submit"
        size="lg"
        aria-disabled={pending}
        className="w-full aria-disabled:opacity-50"
      >
        {pending ? 'Un instant…' : sent ? 'Ouvrir' : 'Recevoir un code'}
      </Button>
      {sent ? (
        <div className="flex flex-wrap gap-x-6">
          <button
            type="button"
            onClick={() => (pending ? undefined : send(true))}
            className="inline-flex min-h-11 items-center underline underline-offset-4"
          >
            Renvoyer un code
          </button>
          <button
            type="button"
            onClick={() => {
              setSent(false)
              setError(null)
            }}
            className="inline-flex min-h-11 items-center underline underline-offset-4"
          >
            Changer d’adresse
          </button>
        </div>
      ) : null}
    </form>
  )
}
