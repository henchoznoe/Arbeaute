import type { ReactNode } from 'react'
import { cn } from '@/lib/utils/cn'

export const EmptyState = ({
  title,
  description,
  action,
  className,
}: Readonly<{
  title: string
  description?: string
  action?: ReactNode
  className?: string
}>) => (
  <div
    data-slot="empty-state"
    className={cn('rounded-xl bg-brand-subtle px-5 py-6 sm:px-6', className)}
  >
    <p className="text-lg font-medium">{title}</p>
    {description ? (
      <p className="mt-1 leading-relaxed text-muted-foreground">
        {description}
      </p>
    ) : null}
    {action ? <div className="mt-4">{action}</div> : null}
  </div>
)
