export type BookingPath = 'soin' | 'forfait' | 'mon-forfait'
export type BookingStage =
  'soin' | 'date' | 'email' | 'identite' | 'confirmation'

/**
 * Tout ce que le site raconte de lui-même à PostHog. Jamais de nom, d'adresse,
 * de numéro, de texte saisi ni d'identifiant de rendez-vous.
 */
export interface AnalyticsEvents {
  reservation_etape: {
    parcours: BookingPath
    etape: BookingStage
    soin?: string
  }
  calendrier_semaine: { sens: 'avant' | 'apres' }
  aucune_heure_libre: { soin?: string }
  recherche_sans_resultat: { page: 'prestations' | 'reservation' }
  formulaire_erreur: { champ: string }
  reservation_refusee: { parcours: BookingPath; raison: string }
  reservation_reussie: { parcours: BookingPath; soins: number; dates: number }
  demande_envoyee: undefined
  connexion_code_demande: undefined
  connexion_reussie: undefined
  rendez_vous_deplace: undefined
  rendez_vous_annule: undefined
}
