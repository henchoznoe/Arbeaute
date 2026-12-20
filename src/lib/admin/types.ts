/**
 * Les valeurs des colonnes `ENUM` de MariaDB, telles que l'API les renvoie.
 * Elles remplacent les types générés par Prisma dans la version Next.js.
 */
export type AppointmentStatus =
  'CONFIRMED' | 'CANCELLED' | 'COMPLETED' | 'NO_SHOW'

export type AvailabilityExceptionType = 'AVAILABLE' | 'UNAVAILABLE'
