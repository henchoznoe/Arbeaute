import { ChevronLeft } from 'lucide-react'
import { PublicShell } from '@/components/layout/public-shell'
import { JsonLd } from '@/components/seo/json-ld'
import { Button } from '@/components/ui/button'
import { Link } from '@/components/ui/link'
import { getCategoryIllustration } from '@/lib/catalog/illustration'
import {
  createFamilyJsonLd,
  type FamilyPageData,
} from '@/lib/catalog/service-page'
import { contact } from '@/lib/constants/contact'
import { describeService } from '@/lib/reservation/service-label'

/** Une page par famille de soins : ce que c'est, les prix, les questions qu'on pose. */
export const FamilyPage = ({ family, content }: Readonly<FamilyPageData>) => (
  <PublicShell>
    <JsonLd data={createFamilyJsonLd(family)} />
    <article>
      <section className="px-5 pt-22 pb-14 sm:px-8 md:pt-28 md:pb-20 lg:px-6">
        <div className="mx-auto max-w-6xl">
          <Link
            href="/prestations"
            viewTransition
            className="-ml-1 inline-flex min-h-11 items-center gap-1 text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
          >
            <ChevronLeft className="size-4" aria-hidden="true" />
            Toutes les prestations
          </Link>
          <div className="mt-4 md:mt-8 lg:grid lg:grid-cols-[1fr_20rem] lg:items-center lg:gap-16">
            <div>
              <h1 className="font-heading text-display text-balance">
                {family.name} à Bulle
              </h1>
              <div className="mt-6 max-w-2xl space-y-4 text-lg leading-relaxed">
                {(content?.intro ?? [family.description])
                  .filter(Boolean)
                  .map(paragraph => (
                    <p key={paragraph}>{paragraph}</p>
                  ))}
              </div>
              <div
                data-primary-booking-cta
                className="mt-8 flex flex-wrap items-center gap-x-6 gap-y-2"
              >
                <Button asChild size="lg">
                  <Link href={contact.bookingUrl} data-attr="reserver-famille">
                    Réserver en ligne
                  </Link>
                </Button>
                <a
                  href={`tel:${contact.phoneRaw}`}
                  data-attr="appeler-famille"
                  className="inline-flex min-h-11 items-center font-medium underline decoration-foreground/30 underline-offset-6 hover:decoration-foreground"
                >
                  {contact.phone}
                </a>
              </div>
            </div>
            <div className="hidden justify-center rounded-xl bg-brand-subtle lg:flex">
              <img
                src={getCategoryIllustration(family.id)}
                alt=""
                width={320}
                height={320}
                className="my-14 size-52"
              />
            </div>
          </div>
        </div>
      </section>

      <section className="bg-brand-subtle px-5 py-14 sm:px-8 md:py-20 lg:px-6">
        <div className="mx-auto max-w-6xl lg:grid lg:grid-cols-[20rem_1fr] lg:gap-16">
          <h2 className="font-heading text-title">Les soins et leurs prix</h2>
          <ul className="mt-6 divide-y border-y lg:mt-0">
            {family.services.map(service => {
              const label = describeService(service, family.name)
              return (
                <li key={service.id}>
                  <Link
                    href={`/prestations/${service.slug}`}
                    viewTransition
                    className="group flex min-h-16 items-center justify-between gap-4 py-3"
                  >
                    <span className="text-lg font-medium decoration-primary/50 underline-offset-4 group-hover:underline">
                      {label.name}
                    </span>
                    <span className="shrink-0 tabular-nums">
                      {label.price}
                      <span className="ml-3 inline-block min-w-16 text-right text-muted-foreground">
                        {label.duration}
                      </span>
                    </span>
                  </Link>
                </li>
              )
            })}
          </ul>
        </div>
      </section>

      {content ? (
        <section className="px-5 py-14 sm:px-8 md:py-20 lg:px-6">
          <div className="mx-auto max-w-6xl lg:grid lg:grid-cols-[20rem_1fr] lg:gap-16">
            <h2 className="font-heading text-title">Vos questions</h2>
            <dl className="mt-6 space-y-8 lg:mt-0">
              {content.questions.map(({ question, answer }) => (
                <div key={question}>
                  <dt className="text-xl font-medium">{question}</dt>
                  <dd className="mt-2 max-w-2xl text-lg leading-relaxed text-muted-foreground">
                    {answer}
                  </dd>
                </div>
              ))}
            </dl>
          </div>
        </section>
      ) : null}
    </article>
  </PublicShell>
)
