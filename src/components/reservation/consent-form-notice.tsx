import { Button } from '@/components/ui/button'

export const ConsentFormNotice = ({ url }: Readonly<{ url: string }>) => (
  <div className="rounded-xl bg-brand-subtle p-5 text-left sm:flex sm:items-center sm:justify-between sm:gap-8">
    <div>
      <h3 className="text-lg font-medium">Un formulaire à apporter</h3>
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
