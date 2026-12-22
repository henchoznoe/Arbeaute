import type { ReactNode } from 'react'
import { MAIN_CONTENT_ID } from '@/components/ui/skip-link'
import { contact } from '@/lib/constants/contact'

/**
 * Page introuvable, panne, hors ligne : ce qui s'est passé, quoi faire, et le
 * téléphone. Le dessin est écrit ici, une image manquerait sans réseau.
 */
export const PublicMessage = ({
  title,
  description,
  actions,
}: Readonly<{ title: string; description: string; actions: ReactNode }>) => (
  <main
    id={MAIN_CONTENT_ID}
    className="flex min-h-screen items-center px-5 py-16 sm:px-8"
  >
    <section className="mx-auto w-full max-w-lg">
      <svg
        aria-hidden="true"
        viewBox="0 0 320 90"
        fill="none"
        className="w-64 text-primary"
      >
        <path
          d="M2 62C50 62 74 60 98 44C122 28 112 6 94 14C74 24 108 72 142 66C178 60 168 18 144 26C124 34 156 84 190 70"
          stroke="currentColor"
          strokeWidth={2.5}
          strokeLinecap="round"
        />
      </svg>
      <h1 className="mt-6 font-heading text-display text-balance">{title}</h1>
      <p className="mt-4 text-lg leading-relaxed text-muted-foreground">
        {description}
      </p>
      <div className="mt-7 flex flex-wrap items-center gap-3">{actions}</div>
      <p className="mt-8">
        Ou appelez le{' '}
        <a
          href={`tel:${contact.phoneRaw}`}
          className="font-medium whitespace-nowrap underline underline-offset-4"
        >
          {contact.phone}
        </a>
      </p>
    </section>
  </main>
)
