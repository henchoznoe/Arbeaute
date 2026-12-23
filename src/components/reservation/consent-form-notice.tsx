import { Button } from '@/components/ui/button'
import type { ConsentForm } from '@/lib/reservation/visits'

export const ConsentFormNotice = ({ url, title }: Readonly<ConsentForm>) => (
  <div className="rounded-xl bg-brand-subtle p-5 text-left sm:flex sm:items-center sm:justify-between sm:gap-8">
    <div>
      <h3 className="text-lg font-medium">{title}</h3>
      <p className="mt-1 leading-relaxed text-muted-foreground">
        Imprimez-le, remplissez-le et prenez-le avec vous. Sans lui, le soin ne
        peut pas commencer.
      </p>
    </div>
    <Button asChild variant="outline" className="mt-4 shrink-0 sm:mt-0">
      <a href={url} target="_blank" rel="noopener noreferrer">
        Télécharger (PDF)
      </a>
    </Button>
  </div>
)
