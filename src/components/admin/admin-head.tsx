import { useEffect } from 'react'
import { installTargets } from '@/lib/config/pwa'

const admin = installTargets.admin

/** Ce que la console remplace dans le `<head>` commun, et par quoi. */
const replacements = [
  ['link[rel="manifest"]', 'href', admin.manifestPath],
  ['meta[name="theme-color"]', 'content', admin.manifest.theme_color],
  ['meta[name="application-name"]', 'content', admin.appleTitle],
  ['meta[name="apple-mobile-web-app-title"]', 'content', admin.appleTitle],
  [
    'link[rel="icon"][sizes="32x32"]',
    'href',
    '/favicon/admin/favicon-32x32.png',
  ],
  [
    'link[rel="apple-touch-icon"]',
    'href',
    '/favicon/admin/apple-touch-icon.png',
  ],
] as const

/**
 * Sous `/admin`, « Ajouter à l'écran d'accueil » doit installer l'agenda
 * d'Arzu, et non la vitrine : le manifeste, les icônes et la couleur de la
 * barre deviennent ceux de la console, comme avec le layout admin de la
 * version Next.js.
 *
 * Les écrans admin sont servis par la coquille prérendue sur `/`, et React ne
 * corrige pas les attributs du `<head>` à l'hydratation : un rendu
 * conditionnel dans `root.tsx` laissait le manifeste public. L'échange se fait
 * donc ici, après le montage, et tout est rétabli en quittant l'admin.
 */
export const AdminHead = () => {
  useEffect(() => {
    const previous = replacements.map(([selector, attribute, value]) => {
      const element = document.head.querySelector(selector)
      const before = element?.getAttribute(attribute) ?? null
      element?.setAttribute(attribute, value)
      return [element, attribute, before] as const
    })
    return () => {
      for (const [element, attribute, before] of previous)
        if (element && before !== null) element.setAttribute(attribute, before)
    }
  }, [])
  return null
}
