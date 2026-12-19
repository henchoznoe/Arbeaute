/**
 * Formes renvoyées par `GET /api/public/catalog` (api/src/Catalog/PublicCatalog.php).
 * Ce sont aussi celles de `getPublicCatalog()` dans la version Next.js : les
 * composants repris les lisent sans changement.
 */
interface CatalogService {
  id: string
  slug: string
  name: string
  description: string | null
  preparationAdvice: string | null
  contraindications: string | null
  expectedResults: string | null
  aftercareAdvice: string | null
  faqQuestion1: string | null
  faqAnswer1: string | null
  faqQuestion2: string | null
  faqAnswer2: string | null
  faqQuestion3: string | null
  faqAnswer3: string | null
  durationMinutes: number
  priceCents: number
  priceNote: string | null
  imageUrl: string | null
  imageDisplayMode: 'COVER' | 'CONTAIN'
  consentFormUrl: string | null
  isBookable: boolean
}

export interface CatalogCategory {
  id: string
  name: string
  description: string | null
  color: string
  services: CatalogService[]
}

interface BookableService extends CatalogService {
  realdealsValidUntil: string | null
  realdealsOnly: boolean
  categoryName: string
}

export interface PublicPackage {
  id: string
  slug: string
  name: string
  description: string | null
  priceCents: number
  sessionCount: number
  validityMonths: number
  imageUrl: string | null
  services: {
    id: string
    slug: string
    name: string
    durationMinutes: number
    priceCents: number
    categoryName: string
  }[]
}

export interface OpeningDay {
  day: string
  ranges: { start: string; end: string }[]
}

export interface PublicCatalog {
  categories: CatalogCategory[]
  bookableServices: BookableService[]
  packages: PublicPackage[]
  openingHours: OpeningDay[]
  sitemap: { slug: string; lastModified: string }[]
  booking: {
    min: string
    max: string
    minBookingNoticeLabel: string
    bookingHorizonLabel: string
    customerChangeCutoffLabel: string
    lateRequestsEnabled: boolean
    /** Les confirmations partent-elles par e-mail ? (configuration SMTP) */
    emailsEnabled: boolean
  }
}
