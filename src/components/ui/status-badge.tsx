import { cva, type VariantProps } from 'class-variance-authority'
import type { ComponentProps } from 'react'
import { cn } from '@/lib/utils/cn'

const statusBadgeVariants = cva(
  'inline-flex shrink-0 whitespace-nowrap min-h-6 items-center rounded-md px-2 py-1 text-sm leading-none font-medium',
  {
    variants: {
      variant: {
        neutral: 'bg-muted text-muted-foreground',
        info: 'bg-brand-soft text-primary',
        success: 'bg-success-soft text-success-strong',
        warning: 'bg-warning-soft text-warning-strong',
        danger: 'bg-destructive/10 text-destructive',
      },
    },
    defaultVariants: { variant: 'neutral' },
  },
)

export const StatusBadge = ({
  variant,
  className,
  ...props
}: ComponentProps<'span'> & VariantProps<typeof statusBadgeVariants>) => (
  <span
    data-slot="status-badge"
    className={cn(statusBadgeVariants({ variant }), className)}
    {...props}
  />
)
