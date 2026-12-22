import { cn } from '@/lib/utils/cn'

/** Une perle par séance, enfilées sur le fil ; vide, la séance est utilisée. */
export const SessionBeads = ({
  count,
  used = 0,
}: Readonly<{ count: number; used?: number }>) => (
  <div aria-hidden="true" className="relative flex h-6 items-center">
    <span className="absolute inset-x-0 h-0.5 bg-brand-line" />
    <span className="relative flex w-full justify-around">
      {Array.from({ length: count }, (_, index) => index + 1).map(bead => (
        <span
          key={bead}
          className={cn(
            'size-3.5 rounded-full border-2 border-primary bg-primary',
            bead <= used && 'border-brand-line bg-background',
          )}
        />
      ))}
    </span>
  </div>
)
