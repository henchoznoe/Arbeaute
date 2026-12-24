-- Arzu compte la préparation et le rangement dans la durée du soin. Le code ne
-- lit plus ces minutes : rien ne doit rester bloqué autour d'un rendez-vous.
-- Les colonnes, comme les conseils et questions des prestations, partent dans
-- une release suivante : la version en ligne les lit pendant cette migration.
UPDATE service SET preparationMinutes = 0, cleanupMinutes = 0, updatedAt = updatedAt
 WHERE preparationMinutes <> 0 OR cleanupMinutes <> 0;

UPDATE appointment
   SET preparationMinutes = 0, cleanupMinutes = 0, occupiedStartsAt = startsAt, occupiedEndsAt = endsAt, updatedAt = updatedAt
 WHERE preparationMinutes <> 0 OR cleanupMinutes <> 0 OR occupiedStartsAt <> startsAt OR occupiedEndsAt <> endsAt;

UPDATE appointment_request SET preparationMinutes = 0, cleanupMinutes = 0, updatedAt = updatedAt
 WHERE preparationMinutes <> 0 OR cleanupMinutes <> 0;

-- À part des préférences : l'agenda doit pouvoir la signaler sans ambiguïté.
ALTER TABLE customer ADD COLUMN allergies TEXT NULL AFTER preferences;
