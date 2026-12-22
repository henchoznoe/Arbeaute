import { ChevronDown } from 'lucide-react'
import type { ReactNode } from 'react'
import { actionRowClass } from '@/components/admin/admin-page'

/** Une ligne qui se déplie sur place, pour ce qu'on ne lit pas à chaque visite. */
export const DisclosureRow = ({
  icon,
  label,
  children,
}: Readonly<{ icon?: ReactNode; label: ReactNode; children: ReactNode }>) => (
  <details className="group/row">
    <summary
      className={`${actionRowClass} cursor-pointer list-none [&::-webkit-details-marker]:hidden`}
    >
      {icon}
      <span className="flex-1 group-hover:underline">{label}</span>
      <ChevronDown
        className="text-muted-foreground! transition-transform group-open/row:rotate-180"
        aria-hidden="true"
      />
    </summary>
    {children}
  </details>
)
