import { Check, ChevronLeft } from 'lucide-react'
import type { ReactNode, Ref } from 'react'
import { cn } from '@/lib/utils/cn'

/**
 * Les étapes, enfilées comme des perles : ce qui est fait se touche pour y
 * revenir. Une coche, un point plein ou un anneau vide distinguent les trois
 * états sans compter sur la couleur.
 */
export const StepThread = ({
  labels,
  current,
  locked = false,
  onSelect,
}: Readonly<{
  labels: readonly string[]
  /** Rang de l'étape en cours, à partir de 1. */
  current: number
  /** Un envoi est en route : on ne revient pas en arrière. */
  locked?: boolean
  onSelect: (step: number) => void
}>) => (
  <>
    <p className="sr-only" role="status" aria-live="polite">
      Étape {current} sur {labels.length} : {labels[current - 1]}
    </p>
    <ol aria-label="Étapes" className="flex">
      {labels.map((label, index) => {
        const step = index + 1
        const done = step < current
        const active = step === current
        return (
          <li key={label} className="relative flex-1">
            {step < labels.length ? (
              <span
                aria-hidden="true"
                className={cn(
                  'absolute top-3 left-1/2 h-0.5 w-full',
                  done ? 'bg-primary' : 'bg-brand-line',
                )}
              />
            ) : null}
            <button
              type="button"
              disabled={!done || locked}
              onClick={() => onSelect(step)}
              aria-current={active ? 'step' : undefined}
              className="group relative flex min-h-14 w-full flex-col items-center gap-1.5 rounded-lg"
            >
              <span
                className={cn(
                  'grid size-7 place-items-center rounded-full border-2 border-primary bg-primary text-primary-foreground',
                  !done && !active && 'border-brand-line bg-background',
                )}
              >
                {done ? <Check className="size-4" strokeWidth={2.5} /> : null}
                {active ? (
                  <span className="size-2 rounded-full bg-primary-foreground" />
                ) : null}
              </span>
              <span
                className={cn(
                  'text-sm',
                  active ? 'font-medium' : 'text-muted-foreground',
                  done && 'underline-offset-4 group-hover:underline',
                )}
              >
                {label}
                <span className="sr-only">
                  {done ? ', terminé, revenir ici' : active ? ', en cours' : ''}
                </span>
              </span>
            </button>
          </li>
        )
      })}
    </ol>
  </>
)

/** Une question par écran. Le titre reçoit le focus quand l'étape change. */
export const StepHeading = ({
  ref,
  children,
  help,
}: Readonly<{
  ref?: Ref<HTMLHeadingElement>
  children: ReactNode
  help?: ReactNode
}>) => (
  <div className="mb-6">
    <h2
      ref={ref}
      tabIndex={-1}
      className="font-heading text-title text-balance focus:outline-none"
    >
      {children}
    </h2>
    {help ? (
      <p className="mt-2 text-lg leading-relaxed text-muted-foreground">
        {help}
      </p>
    ) : null}
  </div>
)

export const BackButton = ({
  onClick,
  children = 'Retour',
}: Readonly<{ onClick: () => void; children?: ReactNode }>) => (
  <button
    type="button"
    onClick={onClick}
    className="mb-2 -ml-1 inline-flex min-h-11 items-center gap-1 text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
  >
    <ChevronLeft className="size-4" aria-hidden="true" />
    {children}
  </button>
)

/** Collée en bas de l'écran : le choix en cours et le bouton pour avancer. */
export const ContinueBar = ({
  choice,
  secondary,
  children,
}: Readonly<{
  choice: ReactNode
  /** Sous le reste sur un téléphone, pour ne pas serrer le bouton. */
  secondary?: ReactNode
  children: ReactNode
}>) => (
  <div className="sticky bottom-[var(--bandeau,0px)] z-20 -mx-5 mt-8 flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-t bg-background px-5 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] sm:-mx-8 sm:px-8 md:mx-0 md:px-0">
    <p className="min-w-32 flex-1 leading-snug" aria-live="polite">
      {choice}
    </p>
    {secondary ? (
      <div className="order-last basis-full sm:order-none sm:basis-auto">
        {secondary}
      </div>
    ) : null}
    <div className="shrink-0">{children}</div>
  </div>
)

export const ReviewList = ({ children }: Readonly<{ children: ReactNode }>) => (
  <dl className="divide-y border-y">{children}</dl>
)

export const ReviewRow = ({
  label,
  onEdit,
  privateValue = false,
  children,
}: Readonly<{
  label: string
  onEdit?: () => void
  /** Une donnée personnelle : absente des clics et des enregistrements. */
  privateValue?: boolean
  children: ReactNode
}>) => (
  <div className="flex items-start justify-between gap-4 py-4">
    <div className="min-w-0">
      <dt className="text-sm text-muted-foreground">{label}</dt>
      <dd
        className={cn(
          'mt-0.5 text-lg leading-snug wrap-anywhere',
          privateValue && 'ph-no-capture',
        )}
      >
        {children}
      </dd>
    </div>
    {onEdit ? (
      <button
        type="button"
        onClick={onEdit}
        aria-label={`Modifier : ${label}`}
        className="-my-1 inline-flex min-h-11 shrink-0 items-center font-medium text-primary underline decoration-primary/35 underline-offset-5 hover:decoration-primary"
      >
        Modifier
      </button>
    ) : null}
  </div>
)

export const ErrorNote = ({
  ref,
  children,
}: Readonly<{
  /** Donné quand le message doit pouvoir recevoir le focus. */
  ref?: Ref<HTMLParagraphElement>
  children: ReactNode
}>) => (
  <p
    ref={ref}
    tabIndex={ref ? -1 : undefined}
    role="alert"
    className="my-5 rounded-lg bg-destructive/10 p-4 text-destructive focus:outline-none"
  >
    {children}
  </p>
)

/** Une ligne à toucher en entier, pour choisir un soin ou un forfait. */
export const ChoiceRow = ({
  title,
  detail,
  aside,
  onClick,
}: Readonly<{
  title: ReactNode
  detail?: ReactNode
  aside?: ReactNode
  onClick: () => void
}>) => (
  <li>
    <button
      type="button"
      onClick={onClick}
      className="group flex min-h-16 w-full items-center justify-between gap-4 py-4 text-left"
    >
      <span className="min-w-0">
        <span className="block text-lg leading-snug font-medium decoration-primary/50 underline-offset-4 group-hover:underline">
          {title}
        </span>
        {detail ? (
          <span className="mt-1 line-clamp-2 leading-relaxed text-muted-foreground">
            {detail}
          </span>
        ) : null}
      </span>
      {aside ? (
        <span className="shrink-0 text-right tabular-nums">{aside}</span>
      ) : null}
    </button>
  </li>
)
