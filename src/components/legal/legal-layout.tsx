import type { ReactNode } from 'react'
import { SiteHeader } from '@/components/layout/site-header'
import { MAIN_CONTENT_ID } from '@/components/ui/skip-link'

interface LegalLayoutProps {
  title: string
  lastUpdated: string
  children: ReactNode
}

export const LegalLayout = ({
  title,
  lastUpdated,
  children,
}: Readonly<LegalLayoutProps>) => (
  <>
    <SiteHeader />
    <main
      id={MAIN_CONTENT_ID}
      className="min-h-screen px-5 pt-26 pb-16 sm:px-8 md:pt-36 md:pb-24"
    >
      <div className="mx-auto max-w-2xl">
        <h1 className="font-heading text-display text-balance">{title}</h1>
        <p className="mt-3 text-muted-foreground">
          Dernière mise à jour : {lastUpdated}
        </p>
        <div className="mt-10 space-y-10 text-lg leading-relaxed text-muted-foreground [&_a]:text-foreground [&_a]:underline [&_a]:underline-offset-4 [&_h2]:font-heading [&_h2]:text-2xl [&_section>*+*]:mt-3 [&_h2]:text-foreground [&_strong]:font-medium [&_strong]:text-foreground">
          {children}
        </div>
      </div>
    </main>
  </>
)
