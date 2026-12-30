import { Star } from 'lucide-react'
import { contact } from '@/lib/constants/contact'
import { googleReviews } from '@/lib/constants/reviews'

export const GoogleReviews = () => (
  <section
    aria-labelledby="reviews-title"
    className="bg-brand-subtle px-5 py-14 sm:px-8 md:py-20 lg:px-6"
  >
    <div className="mx-auto max-w-6xl">
      <h2
        id="reviews-title"
        className="flex flex-wrap items-center gap-x-4 gap-y-1 font-heading text-title"
      >
        <Star className="size-8 fill-primary text-primary" aria-hidden="true" />
        {googleReviews.rating} sur 5 sur Google
      </h2>
      {googleReviews.quotes.length ? (
        <ul className="mt-8 grid gap-8 md:grid-cols-3">
          {googleReviews.quotes.map(quote => (
            <li key={quote.author}>
              <figure>
                <blockquote className="text-lg leading-relaxed">
                  « {quote.text} »
                </blockquote>
                <figcaption className="mt-3 text-muted-foreground">
                  {quote.author}, sur Google
                </figcaption>
              </figure>
            </li>
          ))}
        </ul>
      ) : null}
      <a
        href={contact.mapsUrl}
        data-attr="avis-google"
        target="_blank"
        rel="noopener noreferrer"
        className="mt-4 inline-flex min-h-11 items-center font-medium underline decoration-foreground/30 underline-offset-6 hover:decoration-foreground"
      >
        Lire {googleReviews.countLabel}
      </a>
    </div>
  </section>
)
