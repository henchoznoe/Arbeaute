import { Link } from '@/components/ui/link'
import { familyHref } from '@/lib/catalog/family'
import { getCategoryIllustration } from '@/lib/catalog/illustration'
import type { CatalogCategory } from '@/lib/catalog/types'

export const CategoryIndex = ({
  categories,
}: Readonly<{ categories: CatalogCategory[] }>) => (
  <section className="px-5 py-16 sm:px-8 md:py-24 lg:px-6">
    <div className="mx-auto max-w-6xl">
      <h2 className="font-heading text-title">Que souhaitez-vous faire ?</h2>
      <ul className="mt-8 grid grid-cols-3 gap-x-3 gap-y-8 md:mt-12 md:gap-x-8 md:gap-y-14">
        {categories.map(category => (
          <li key={category.id}>
            <Link
              href={familyHref(category)}
              className="group flex h-full flex-col items-center gap-3 rounded-xl text-center md:flex-row md:gap-6 md:text-left"
            >
              <img
                src={getCategoryIllustration(category.id)}
                alt=""
                width={160}
                height={160}
                loading="lazy"
                className="size-20 shrink-0 sm:size-24 md:size-28"
              />
              <span className="min-w-0">
                <span className="block font-medium text-balance decoration-primary/50 underline-offset-4 group-hover:underline md:font-heading md:text-xl">
                  {category.name}
                </span>
                {category.description ? (
                  <span className="mt-1 hidden text-sm leading-relaxed text-muted-foreground md:block">
                    {category.description}
                  </span>
                ) : null}
              </span>
            </Link>
          </li>
        ))}
      </ul>
    </div>
  </section>
)
