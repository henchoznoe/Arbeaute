import { contact } from '../constants/contact.ts'

/**
 * www.arbeaute-bulle.ch est la version canonique depuis toujours : le
 * domaine nu y redirige (`public/.htaccess`). Toutes les URLs
 * publiques (métadonnées, sitemap, JSON-LD) doivent utiliser ce domaine
 * pour éviter tout contenu dupliqué aux yeux de Google.
 */
export const siteConfig = {
  name: contact.name,
  shortName: 'Arbeauté',
  description:
    'À Bulle, Arbeauté vous propose un large éventail de soins esthétiques : épilation laser, soins du visage, onglerie, microblading, endosphère therapy et bien plus encore.',
  url: 'https://www.arbeaute-bulle.ch',
  locale: 'fr_CH',
  language: 'fr-CH',
  ogImage: '/og.jpg',
  themeColor: '#7a2444',
  backgroundColor: '#fefbfb',
  /**
   * Le bâtiment lui-même, tel que le lien Maps le situe. Les paramètres
   * !2d / !3d de `mapsEmbed` donnent le centre de la carte, 200 m plus loin.
   */
  geo: {
    latitude: 46.6194939,
    longitude: 7.0585277,
  },
} as const
