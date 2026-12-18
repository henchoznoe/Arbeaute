import type { Config } from '@react-router/dev/config'

/**
 * Aucun rendu serveur : Hostinger ne fait tourner que PHP. Les pages
 * publiques sont prérendues au build pour le référencement ; la liste
 * s'allongera des pages soins une fois le catalogue servi par l'API.
 */
export default {
  appDirectory: 'src',
  ssr: false,
  prerender: ['/', '/404'],
} satisfies Config
