import {
  type FormEvent,
  type ReactNode,
  type Ref,
  useRef,
  useState,
  useTransition,
} from 'react'
import { BackButton, StepHeading } from '@/components/reservation/wizard-parts'
import { Button } from '@/components/ui/button'
import { FormField, formControlClass } from '@/components/ui/form-field'
import { lookupCustomerByEmail } from '@/lib/actions/reservation'
import {
  type CustomerFormErrors,
  type CustomerFormField,
  type CustomerFormValues,
  customerFieldOrder,
  normalizeCustomerFormDisplay,
  validateCustomerField,
  validateCustomerFields,
} from '@/lib/reservation/customer-form'
import { formatPhoneForDisplay } from '@/lib/reservation/identity'
import { cn } from '@/lib/utils/cn'

/** 16 px partout : en dessous, iOS agrandit la page à la saisie. */
export const publicFieldClass = cn(
  formControlClass,
  'min-h-12 rounded-lg border-input bg-card px-4 sm:text-base',
)

/** Le pot de miel : invisible, donc rempli seulement par un robot. */
export const Honeypot = ({
  value,
  onChange,
}: Readonly<{ value?: string; onChange?: (value: string) => void }>) => (
  <label className="sr-only" aria-hidden="true">
    Site web
    <input
      name="website"
      value={value}
      onChange={onChange ? event => onChange(event.target.value) : undefined}
      tabIndex={-1}
      autoComplete="off"
    />
  </label>
)

export type DetailsStage = 'email' | 'identity'

const IDENTITY_FIELDS = [
  { name: 'firstName', label: 'Prénom', autoComplete: 'given-name' },
  { name: 'lastName', label: 'Nom', autoComplete: 'family-name' },
  { name: 'phone', label: 'Téléphone', autoComplete: 'tel' },
] as const

/**
 * « Vous », en deux temps : l'adresse seule, puis le nom et le numéro pour qui
 * n'est jamais venu. L'adresse suffit à reconnaître tout le monde ensuite.
 */
export const CustomerDetailsStep = ({
  headingRef,
  customer,
  onCustomerChange,
  stage,
  onStageChange,
  website,
  onWebsiteChange,
  onBack,
  onDone,
  children,
}: Readonly<{
  headingRef?: Ref<HTMLHeadingElement>
  customer: CustomerFormValues
  onCustomerChange: (customer: CustomerFormValues) => void
  stage: DetailsStage
  onStageChange: (stage: DetailsStage) => void
  website: string
  onWebsiteChange: (value: string) => void
  onBack: () => void
  onDone: () => void
  children?: ReactNode
}>) => {
  const [errors, setErrors] = useState<CustomerFormErrors>({})
  const [checking, startChecking] = useTransition()
  const formRef = useRef<HTMLFormElement>(null)

  const update = (field: CustomerFormField, value: string) => {
    const next = { ...customer, [field]: value }
    onCustomerChange(next)
    if (errors[field])
      setErrors(current => ({
        ...current,
        [field]: validateCustomerField(field, next) ?? undefined,
      }))
  }

  const validateOnBlur = (field: CustomerFormField) => {
    // Un champ encore vide n'est pas une faute : on le dira au moment
    // d'avancer, pas en passant dessus.
    if (!customer[field]) return
    setErrors(current => ({
      ...current,
      [field]: validateCustomerField(field, customer) ?? undefined,
    }))
  }

  const isInvalid = (fields: CustomerFormField[]): boolean => {
    const found = validateCustomerFields(customer, fields)
    setErrors(found)
    const first = customerFieldOrder.find(field => found[field])
    if (!first) return false
    requestAnimationFrame(() => {
      const element = formRef.current?.elements.namedItem(first)
      if (element instanceof HTMLElement) element.focus()
    })
    return true
  }

  const submit = (event: FormEvent) => {
    event.preventDefault()
    if (stage === 'identity') {
      if (isInvalid(['firstName', 'lastName', 'phone'])) return
      onCustomerChange(normalizeCustomerFormDisplay(customer))
      onDone()
      return
    }
    if (isInvalid(['email'])) return
    // Une recherche qui échoue répond « inconnue » : le second écran s'affiche
    // et la réservation aboutit quand même.
    startChecking(async () => {
      const { known } = await lookupCustomerByEmail(customer.email)
      if (!known) {
        onStageChange('identity')
        return
      }
      onCustomerChange({ ...customer, firstName: '', lastName: '', phone: '' })
      onDone()
    })
  }

  return (
    <form ref={formRef} noValidate method="post" onSubmit={submit}>
      <BackButton
        onClick={() => (stage === 'email' ? onBack() : onStageChange('email'))}
      />
      {stage === 'email' ? (
        <>
          <StepHeading
            ref={headingRef}
            help="Si vous avez déjà réservé, elle suffit."
          >
            À quelle adresse vous écrire ?
          </StepHeading>
          <FormField
            controlId="email"
            label="Adresse e-mail"
            className="max-w-md text-base"
            error={errors.email}
            errorId="email-error"
          >
            <input
              id="email"
              name="email"
              type="email"
              inputMode="email"
              value={customer.email}
              onChange={event => update('email', event.target.value)}
              onBlur={() => validateOnBlur('email')}
              autoComplete="email"
              spellCheck={false}
              aria-invalid={Boolean(errors.email)}
              aria-describedby={errors.email ? 'email-error' : undefined}
              className={publicFieldClass}
            />
          </FormField>
          <Honeypot value={website} onChange={onWebsiteChange} />
        </>
      ) : (
        <>
          <StepHeading
            ref={headingRef}
            help="C’est votre première réservation avec cette adresse. Nous ne vous le redemanderons plus."
          >
            Comment vous appelez-vous ?
          </StepHeading>
          <div className="grid max-w-md gap-5">
            {IDENTITY_FIELDS.map(field => (
              <FormField
                key={field.name}
                controlId={field.name}
                label={field.label}
                className="text-base"
                error={errors[field.name]}
                errorId={`${field.name}-error`}
              >
                <input
                  id={field.name}
                  name={field.name}
                  type={field.name === 'phone' ? 'tel' : 'text'}
                  value={customer[field.name]}
                  onChange={event => update(field.name, event.target.value)}
                  onBlur={() => {
                    // Le numéro se met au format international en quittant le
                    // champ : personne n'a à connaître la règle.
                    if (field.name === 'phone' && customer.phone)
                      update('phone', formatPhoneForDisplay(customer.phone))
                    validateOnBlur(field.name)
                  }}
                  maxLength={100}
                  autoComplete={field.autoComplete}
                  aria-invalid={Boolean(errors[field.name])}
                  aria-describedby={
                    errors[field.name] ? `${field.name}-error` : undefined
                  }
                  className={publicFieldClass}
                />
              </FormField>
            ))}
          </div>
        </>
      )}
      {children}
      <Button
        type="submit"
        size="lg"
        disabled={checking}
        className="mt-7 w-full sm:w-auto"
      >
        {checking ? 'Un instant…' : 'Continuer'}
      </Button>
    </form>
  )
}

/** Le mot pour Arzu et l'accord : la fin de chaque relecture. */
export const ReviewFields = ({
  customer,
  onCustomerChange,
  consentError,
  children,
}: Readonly<{
  customer: CustomerFormValues
  onCustomerChange: (customer: CustomerFormValues) => void
  consentError: string | null
  children?: ReactNode
}>) => (
  <div className="mt-6 space-y-6">
    <FormField
      controlId="comment"
      label="Un mot pour Arzu"
      optional
      className="text-base"
    >
      <textarea
        id="comment"
        name="comment"
        value={customer.comment}
        onChange={event =>
          onCustomerChange({ ...customer, comment: event.target.value })
        }
        rows={2}
        maxLength={1000}
        className={cn(publicFieldClass, 'py-3')}
      />
    </FormField>
    {children}
    <div>
      <label className="flex min-h-11 cursor-pointer items-start gap-3 leading-relaxed">
        <input
          name="consent"
          type="checkbox"
          checked={customer.consent}
          onChange={event =>
            onCustomerChange({ ...customer, consent: event.target.checked })
          }
          aria-invalid={Boolean(consentError)}
          aria-describedby={consentError ? 'consent-error' : undefined}
          className="mt-0.5 size-6 shrink-0 accent-primary"
        />
        <span>
          J’accepte les{' '}
          <a
            href="/conditions-generales"
            target="_blank"
            rel="noopener"
            className="underline underline-offset-4"
          >
            conditions générales
          </a>{' '}
          et l’utilisation de mes données pour gérer mon rendez-vous (
          <a
            href="/politique-de-confidentialite"
            target="_blank"
            rel="noopener"
            className="underline underline-offset-4"
          >
            confidentialité
          </a>
          ).
        </span>
      </label>
      {consentError ? (
        <p id="consent-error" role="alert" className="mt-2 text-destructive">
          {consentError}
        </p>
      ) : null}
    </div>
  </div>
)
