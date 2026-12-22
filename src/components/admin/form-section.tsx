import type { ReactNode } from 'react'

/** Une partie d'un long formulaire : un titre et ses champs. */
export const FormSection = ({
  title,
  description,
  children,
}: Readonly<{ title: string; description?: string; children: ReactNode }>) => (
  <fieldset className="mt-12 min-w-0">
    <legend className="sr-only">{title}</legend>
    <p aria-hidden="true" className="font-heading text-2xl">
      {title}
    </p>
    {description ? (
      <p className="mt-1.5 leading-relaxed text-muted-foreground">
        {description}
      </p>
    ) : null}
    <div className="mt-5 space-y-5">{children}</div>
  </fieldset>
)

/** L'enregistrement reste sous le pouce, quelle que soit la longueur du formulaire. */
export const SaveBar = ({ children }: Readonly<{ children: ReactNode }>) => (
  <div className="sticky bottom-[var(--admin-nav-height,0px)] z-30 -mx-4 mt-9 border-t bg-background px-4 py-3 sm:-mx-8 sm:px-8 md:bottom-0">
    {children}
  </div>
)
