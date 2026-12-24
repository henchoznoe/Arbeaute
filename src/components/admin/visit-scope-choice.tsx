import { CheckRow } from '@/components/admin/admin-page'
import type { VisitScope } from '@/lib/admin/types'

/** Toute la visite, ou ce soin seulement : le même choix partout. */
export const VisitScopeChoice = ({
  legend,
  asHeading = false,
  name,
  scope,
  onChange,
  help,
  disabled,
}: Readonly<{
  legend: string
  /** La question fait aussi titre dans la page, au lieu d'être répétée. */
  asHeading?: boolean
  /** Unique dans la page : il relie les deux choix entre eux. */
  name: string
  scope: VisitScope
  onChange: (scope: VisitScope) => void
  help?: Record<VisitScope, string>
  disabled?: boolean
}>) => (
  <fieldset disabled={disabled}>
    {asHeading ? (
      <legend className="mb-2">
        <h2 className="font-heading text-2xl">{legend}</h2>
      </legend>
    ) : (
      <legend className="sr-only">{legend}</legend>
    )}
    {(
      [
        ['visit', 'Toute la visite'],
        ['service', 'Ce soin seulement'],
      ] as const
    ).map(([value, label]) => (
      <CheckRow
        key={value}
        type="radio"
        name={name}
        label={label}
        help={help?.[value]}
        helpId={help && `${name}-${value}`}
        checked={scope === value}
        onChange={() => onChange(value)}
      />
    ))}
  </fieldset>
)
