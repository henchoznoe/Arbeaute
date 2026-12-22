import { ExternalLink } from 'lucide-react'
import { Image } from '@/components/ui/image'

const SKIN_ANALYSIS_URL = 'https://nskn.co/Xg1Fdf'

export const VeraRecommendation = () => (
  <section
    aria-labelledby="skin-analysis-title"
    className="px-5 py-16 sm:px-8 md:py-20 lg:px-6"
  >
    <div className="mx-auto flex max-w-6xl items-center gap-5 sm:gap-10">
      <Image
        src="/images/analyse-peau.webp"
        alt=""
        width={412}
        height={560}
        className="aspect-3/4 w-28 shrink-0 rounded-xl object-cover sm:w-44"
      />
      <div>
        <h2 id="skin-analysis-title" className="font-heading text-2xl">
          De quoi votre peau a-t-elle besoin ?
        </h2>
        <p className="mt-2 max-w-lg leading-relaxed text-muted-foreground">
          Arzu recommande cette analyse de peau en ligne. Elle propose ensuite
          des produits adaptés.
        </p>
        <a
          href={SKIN_ANALYSIS_URL}
          target="_blank"
          rel="sponsored noopener noreferrer"
          className="mt-2 inline-flex min-h-11 items-center gap-2 font-medium underline decoration-foreground/30 underline-offset-6 hover:decoration-foreground"
        >
          Faire l’analyse sur Vera
          <ExternalLink
            className="size-4 text-muted-foreground"
            aria-hidden="true"
          />
        </a>
      </div>
    </div>
  </section>
)
