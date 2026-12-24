-- Les temps autour des soins, les conseils et les questions fréquentes ne sont
-- plus lus depuis la 1.8.0.
ALTER TABLE service
  DROP COLUMN preparationMinutes, DROP COLUMN cleanupMinutes,
  DROP COLUMN preparationAdvice, DROP COLUMN contraindications, DROP COLUMN expectedResults, DROP COLUMN aftercareAdvice,
  DROP COLUMN faqQuestion1, DROP COLUMN faqAnswer1, DROP COLUMN faqQuestion2, DROP COLUMN faqAnswer2, DROP COLUMN faqQuestion3, DROP COLUMN faqAnswer3;

ALTER TABLE appointment_request DROP COLUMN preparationMinutes, DROP COLUMN cleanupMinutes;

DELIMITER $$

-- Le contrôle anti-chevauchement porte désormais sur les heures du soin.
-- `CREATE OR REPLACE` : à aucun moment la table n'est sans garde-fou.
CREATE OR REPLACE TRIGGER appointment_no_confirmed_overlap_insert
BEFORE INSERT ON appointment
FOR EACH ROW
BEGIN
  DECLARE overlapping INT DEFAULT 0;
  IF NEW.status = 'CONFIRMED' AND NOT NEW.allowsOverlap THEN
    SELECT 1 INTO overlapping FROM booking_settings WHERE id = 'default' FOR UPDATE;
    SELECT COUNT(*) INTO overlapping
    FROM appointment
    WHERE status = 'CONFIRMED'
      AND NOT allowsOverlap
      AND id <> NEW.id
      AND startsAt < NEW.endsAt
      AND endsAt > NEW.startsAt
    LOCK IN SHARE MODE;
    IF overlapping > 0 THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'appointment_overlap';
    END IF;
  END IF;
END$$

CREATE OR REPLACE TRIGGER appointment_no_confirmed_overlap_update
BEFORE UPDATE ON appointment
FOR EACH ROW
BEGIN
  DECLARE overlapping INT DEFAULT 0;
  -- Une modification qui ne touche ni l'horaire, ni le statut, ni la dérogation
  -- (une note, des coordonnées effacées) ne doit pas buter sur l'historique.
  IF NEW.status = 'CONFIRMED' AND NOT NEW.allowsOverlap
     AND (OLD.status <> NEW.status
          OR OLD.allowsOverlap <> NEW.allowsOverlap
          OR OLD.startsAt <> NEW.startsAt
          OR OLD.endsAt <> NEW.endsAt) THEN
    SELECT 1 INTO overlapping FROM booking_settings WHERE id = 'default' FOR UPDATE;
    SELECT COUNT(*) INTO overlapping
    FROM appointment
    WHERE status = 'CONFIRMED'
      AND NOT allowsOverlap
      AND id <> NEW.id
      AND startsAt < NEW.endsAt
      AND endsAt > NEW.startsAt
    LOCK IN SHARE MODE;
    IF overlapping > 0 THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'appointment_overlap';
    END IF;
  END IF;
END$$

DELIMITER ;

-- La version en ligne écrit encore `occupiedStartsAt` et `occupiedEndsAt`
-- pendant la mise en ligne : elles deviennent facultatives ici, et partiront à
-- la version suivante.
ALTER TABLE appointment
  DROP CONSTRAINT appointment_occupied_range_check,
  DROP KEY appointment_occupiedStartsAt_occupiedEndsAt_status_idx,
  DROP COLUMN preparationMinutes, DROP COLUMN cleanupMinutes,
  MODIFY occupiedStartsAt DATETIME(3) NULL,
  MODIFY occupiedEndsAt DATETIME(3) NULL,
  ADD CONSTRAINT appointment_range_check CHECK (startsAt < endsAt);

-- « Mes coordonnées » : ne plus recevoir de rappels, et changer d'adresse avec
-- un code envoyé à la nouvelle (`newEmail`, vide pour un code de connexion).
ALTER TABLE customer ADD COLUMN remindersEnabled TINYINT(1) NOT NULL DEFAULT 1 AFTER allergies;
ALTER TABLE login_code ADD COLUMN newEmail VARCHAR(254) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL;

ALTER TABLE email_delivery
  MODIFY kind ENUM('BOOKING_CONFIRMATION', 'BOOKING_RESCHEDULED', 'BOOKING_CANCELLED', 'APPOINTMENT_REMINDER', 'DAILY_DIGEST', 'WEEKLY_DIGEST', 'LATE_REQUEST_SUBMITTED', 'LATE_REQUEST_RECEIVED', 'LATE_REQUEST_DECLINED', 'LOGIN_CODE', 'EVE_REMINDER', 'EMAIL_CHANGED') NOT NULL;
