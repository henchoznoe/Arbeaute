import type { CSSProperties } from 'react'
import { cn } from '@/lib/utils/cn'

/** Largeurs préparées à l'envoi par `MediaStore::IMAGE_WIDTHS` côté PHP. */
const IMAGE_WIDTHS = [384, 828, 1080]
const UPLOADED_IMAGE = /^\/media\/uploads\/[a-z]+\/[a-z0-9-]+\.webp$/

/** `soin-ab12.webp` → ses variantes `-384`, `-828`, `-1080`, puis l'originale. */
const uploadedSrcSet = (src: string): string | undefined => {
  if (!UPLOADED_IMAGE.test(src)) return undefined
  const base = src.slice(0, -'.webp'.length)
  return [
    ...IMAGE_WIDTHS.map(width => `${base}-${width}.webp ${width}w`),
    `${src} 1600w`,
  ].join(', ')
}

/**
 * Remplace `next/image`. Pas de transformation à la volée : Hostinger sert les
 * fichiers tels quels, et les variantes sont préparées à l'envoi (photos de
 * l'administration) ou au build (images du site).
 */
interface ImageProps {
  src: string
  alt: string
  width?: number
  height?: number
  fill?: boolean
  sizes?: string
  priority?: boolean
  loading?: 'eager' | 'lazy'
  fetchPriority?: 'high' | 'low' | 'auto'
  unoptimized?: boolean
  className?: string
  style?: CSSProperties
}

export const Image = ({
  src,
  alt,
  width,
  height,
  fill,
  sizes,
  priority,
  loading,
  fetchPriority,
  className,
  style,
}: ImageProps) => (
  <img
    src={src}
    srcSet={sizes ? uploadedSrcSet(src) : undefined}
    alt={alt}
    width={fill ? undefined : width}
    height={fill ? undefined : height}
    sizes={sizes}
    loading={loading ?? (priority ? 'eager' : 'lazy')}
    fetchPriority={fetchPriority ?? (priority ? 'high' : undefined)}
    decoding="async"
    className={cn(fill && 'absolute inset-0 size-full', className)}
    style={style}
  />
)
