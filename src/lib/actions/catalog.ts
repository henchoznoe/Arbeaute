import { apiSend } from '@/lib/api/client'

/**
 * Port de `lib/actions/catalog.ts` et de la partie catalogue de
 * `lib/actions/packages.ts`. Chaque action renvoie `{ ok, message }` : le
 * message de l'API s'affiche tel quel, une panne réseau a le sien.
 */
const NETWORK_ERROR =
  'La connexion a été interrompue. Vérifiez le réseau, puis réessayez.'

export interface CatalogActionResult {
  ok: boolean
  message?: string
  id?: string
  url?: string
}

const send = async (
  path: string,
  body?: unknown,
  method: 'POST' | 'DELETE' = 'POST',
): Promise<CatalogActionResult> =>
  (await apiSend<CatalogActionResult>(path, body, method)) ?? {
    ok: false,
    message: NETWORK_ERROR,
  }

const text = (formData: FormData, name: string): string => {
  const value = formData.get(name)
  return typeof value === 'string' ? value : ''
}

/** « 125.50 » → 12550 : l'API compte en centimes. */
const cents = (value: string): number => Math.round(Number(value) * 100)

export const saveCategory = (formData: FormData) => {
  const id = text(formData, 'id')
  return send(`/api/admin/service-categories${id ? `/${id}` : ''}`, {
    name: text(formData, 'name'),
    description: text(formData, 'description'),
    color: text(formData, 'color'),
  })
}

export const toggleCategory = (id: string) =>
  send(`/api/admin/service-categories/${id}/toggle`)

export const moveCategory = (id: string, direction: 'up' | 'down') =>
  send(`/api/admin/service-categories/${id}/move`, { direction })

/** Une case décochée ne poste rien : l'absence vaut « non ». */
export const saveService = (formData: FormData) => {
  const id = text(formData, 'id')
  const body: Record<string, string | number | boolean> = {
    categoryId: text(formData, 'categoryId'),
    name: text(formData, 'name'),
    durationMinutes: Number(text(formData, 'durationMinutes')),
    preparationMinutes: Number(text(formData, 'preparationMinutes')),
    cleanupMinutes: Number(text(formData, 'cleanupMinutes')),
    priceCents: cents(text(formData, 'priceChf')),
    color: text(formData, 'color'),
    isBookable: formData.get('isBookable') === 'on',
    isVisible: formData.get('isVisible') === 'on',
    showFullImage: formData.get('showFullImage') === 'on',
  }
  for (const field of [
    'description',
    'preparationAdvice',
    'contraindications',
    'expectedResults',
    'aftercareAdvice',
    'faqQuestion1',
    'faqAnswer1',
    'faqQuestion2',
    'faqAnswer2',
    'faqQuestion3',
    'faqAnswer3',
    'priceNote',
    'realdealsValidUntil',
  ])
    body[field] = text(formData, field)
  return send(`/api/admin/services${id ? `/${id}` : ''}`, body)
}

export const duplicateService = (id: string) =>
  send(`/api/admin/services/${id}/duplicate`)

export const toggleServiceArchive = (id: string) =>
  send(`/api/admin/services/${id}/archive`)

export const moveService = (id: string, direction: 'up' | 'down') =>
  send(`/api/admin/services/${id}/move`, { direction })

export const deleteService = (id: string) =>
  send(`/api/admin/services/${id}`, undefined, 'DELETE')

export const savePackage = (formData: FormData) => {
  const id = text(formData, 'id')
  return send(`/api/admin/packages${id ? `/${id}` : ''}`, {
    name: text(formData, 'name'),
    description: text(formData, 'description'),
    priceCents: cents(text(formData, 'priceChf')),
    sessionCount: Number(text(formData, 'sessionCount')),
    validityMonths: Number(text(formData, 'validityMonths')),
    isVisible: formData.get('isVisible') === 'on',
    serviceIds: formData
      .getAll('serviceIds')
      .filter(value => typeof value === 'string'),
  })
}

export const setPackageArchived = (id: string, archived: boolean) =>
  send(`/api/admin/packages/${id}/archive`, { archived })

export const movePackage = (id: string, direction: 'up' | 'down') =>
  send(`/api/admin/packages/${id}/move`, { direction })

/**
 * Envoi multipart vers PHP, qui prépare les variantes WebP. Le navigateur
 * joint l'en-tête `Origin` exigé par l'API ; pas de `Content-Type` à poser,
 * le séparateur multipart est choisi par `fetch`.
 */
export const uploadFile = async (
  path: string,
  file: File,
): Promise<CatalogActionResult> => {
  const body = new FormData()
  body.set('file', file)
  try {
    const response = await fetch(path, {
      method: 'POST',
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
      body,
    })
    return (await response.json()) as CatalogActionResult
  } catch {
    return { ok: false, message: NETWORK_ERROR }
  }
}

export const removeFile = (path: string) => send(path, undefined, 'DELETE')
