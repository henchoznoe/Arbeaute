import { AlertDialog } from 'radix-ui'
import type { ReactNode } from 'react'
import { Button } from '@/components/ui/button'

export const ConfirmDialog = ({
  trigger,
  title,
  description,
  confirmLabel,
  cancelLabel = 'Annuler',
  onConfirm,
  pending = false,
  confirmVariant = 'destructive',
  children,
}: Readonly<{
  trigger: ReactNode
  title: string
  description: string
  confirmLabel: string
  cancelLabel?: string
  onConfirm: () => void
  pending?: boolean
  confirmVariant?: 'default' | 'destructive'
  /** Un champ à remplir avant de confirmer. */
  children?: ReactNode
}>) => (
  <AlertDialog.Root>
    <AlertDialog.Trigger asChild>{trigger}</AlertDialog.Trigger>
    <AlertDialog.Portal>
      {/* Un dialogue peut être ouvert depuis un SidePanel. Il doit alors passer
          devant le panneau et son voile, qui occupent les niveaux 70 et 80. */}
      <AlertDialog.Overlay className="fixed inset-0 z-[90] bg-foreground/40 data-[state=closed]:animate-out data-[state=open]:animate-in data-[state=closed]:fade-out data-[state=open]:fade-in motion-reduce:animate-none" />
      <AlertDialog.Content className="fixed left-1/2 top-1/2 z-[100] w-[calc(100%-2rem)] max-w-md -translate-x-1/2 -translate-y-1/2 rounded-xl bg-background p-6 shadow-2xl outline-none data-[state=closed]:animate-out data-[state=open]:animate-in data-[state=closed]:fade-out data-[state=open]:fade-in data-[state=closed]:zoom-out-95 data-[state=open]:zoom-in-95 motion-reduce:animate-none sm:p-7">
        <AlertDialog.Title className="font-heading text-2xl text-balance">
          {title}
        </AlertDialog.Title>
        <AlertDialog.Description className="mt-3 leading-relaxed text-muted-foreground">
          {description}
        </AlertDialog.Description>
        {children}
        <div className="mt-7 flex flex-col-reverse gap-3 sm:flex-row sm:flex-wrap sm:justify-end">
          <AlertDialog.Cancel asChild>
            <Button variant="outline" disabled={pending}>
              {cancelLabel}
            </Button>
          </AlertDialog.Cancel>
          <Button
            variant={confirmVariant}
            disabled={pending}
            onClick={onConfirm}
          >
            {pending ? 'Traitement…' : confirmLabel}
          </Button>
        </div>
      </AlertDialog.Content>
    </AlertDialog.Portal>
  </AlertDialog.Root>
)
