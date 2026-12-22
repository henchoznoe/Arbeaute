import type { AnchorHTMLAttributes, ReactNode, Ref } from 'react'
import { Link as RouterLink } from 'react-router'

/**
 * Remplace `next/link` avec la même signature (`href`), pour que les
 * composants repris de la version Next.js ne changent que leur import. Les
 * liens externes, `mailto:`, `tel:` et les ancres restent de vrais `<a>`.
 */
interface LinkProps extends AnchorHTMLAttributes<HTMLAnchorElement> {
  href: string
  children?: ReactNode
  prefetch?: boolean
  /** Fondu entre les deux pages, là où le navigateur le propose. */
  viewTransition?: boolean
  /** Garde la position dans la page : changer de mois ne remonte pas en haut. */
  preventScrollReset?: boolean
  ref?: Ref<HTMLAnchorElement>
}

const isExternal = (href: string): boolean =>
  /^(https?:|mailto:|tel:|#)/.test(href)

export const Link = ({
  href,
  prefetch,
  viewTransition,
  preventScrollReset,
  ...props
}: LinkProps) =>
  isExternal(href) ? (
    <a href={href} {...props} />
  ) : (
    <RouterLink
      to={href}
      prefetch={prefetch ? 'intent' : 'none'}
      viewTransition={viewTransition}
      preventScrollReset={preventScrollReset}
      {...props}
    />
  )
