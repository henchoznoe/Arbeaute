/** Construit l'unique URL partageable utilisée par la vitrine et le tunnel. */
export const buildServiceReservationPath = (slug: string): string =>
  `/reservation?service=${encodeURIComponent(slug)}`
