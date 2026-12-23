import { CheckRow } from '@/components/admin/admin-page'
import type { VisitScope } from '@/lib/admin/types'

/** Toute la visite, ou ce soin seulement : le même choix partout. */
export const VisitScopeChoice = ({
  legend,
  name,
  scope,
  onChange,
  help,
  disabled,
}: Readonly<{
  legend: string
  /** Unique dans la page : il relie les deux choix entre eux. */
  name: string
  scope: VisitScope
  onChange: (scope: VisitScope) => void
  help?: Record<VisitScope, string>
  disabled?: boolean
}>) => (
  <fieldset disabled={disabled}>
    <legend className="sr-only">{legend}</legend>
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
