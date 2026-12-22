import type { ComponentProps, ReactNode } from 'react'
import { cn } from '@/lib/utils/cn'

/** 16 px partout : en dessous, iOS agrandit la page à la saisie. */
export const formControlClass =
  'min-h-12 min-w-0 w-full rounded-lg border border-input bg-card px-4 text-base outline-none transition-colors focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/40 aria-invalid:border-destructive aria-invalid:ring-3 aria-invalid:ring-destructive/20 disabled:cursor-not-allowed disabled:opacity-50'

interface FormFieldProps extends ComponentProps<'label'> {
  controlId: string
  label: ReactNode
  optional?: boolean
  help?: ReactNode
  error?: ReactNode
  helpId?: string
  errorId?: string
}

export const FormField = ({
  controlId,
  label,
  optional = false,
  help,
  error,
  helpId,
  errorId,
  className,
  children,
  ...props
}: Readonly<FormFieldProps>) => (
  <label
    htmlFor={controlId}
    className={cn('flex flex-col gap-2 font-medium', className)}
    {...props}
  >
    <span>
      {label}{' '}
      {optional ? (
        <span className="font-normal text-muted-foreground">(facultatif)</span>
      ) : null}
    </span>
    {children}
    {help ? (
      <span
        id={helpId}
        className="text-sm leading-relaxed font-normal text-muted-foreground"
      >
        {help}
      </span>
    ) : null}
    {error ? (
      <span
        id={errorId}
        role="alert"
        className="text-sm font-medium text-destructive"
      >
        {error}
      </span>
    ) : null}
  </label>
)
