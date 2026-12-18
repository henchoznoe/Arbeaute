import type { CSSProperties } from 'react'
import { cn } from '@/lib/utils/cn'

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
