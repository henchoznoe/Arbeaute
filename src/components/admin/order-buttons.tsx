import { ChevronDown, ChevronUp } from 'lucide-react'
import { SubmitButton } from '@/components/ui/submit-button'

/** Monter ou descendre une ligne d'un cran. */
export const OrderButtons = ({
  name,
  first,
  last,
  onMove,
}: Readonly<{
  name: string
  first: boolean
  last: boolean
  onMove: (direction: 'up' | 'down') => Promise<void>
}>) => (
  <div className="flex shrink-0 gap-1">
    <form action={() => onMove('up')}>
      <SubmitButton
        disabled={first}
        aria-label={`Monter ${name}`}
        variant="outline"
        size="icon"
      >
        <ChevronUp className="size-5" />
      </SubmitButton>
    </form>
    <form action={() => onMove('down')}>
      <SubmitButton
        disabled={last}
        aria-label={`Descendre ${name}`}
        variant="outline"
        size="icon"
      >
        <ChevronDown className="size-5" />
      </SubmitButton>
    </form>
  </div>
)
