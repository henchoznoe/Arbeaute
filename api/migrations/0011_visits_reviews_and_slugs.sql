-- Plus rien ne lit ni n'écrit ces colonnes depuis la 1.9.0 : le contrôle des
-- chevauchements porte sur les heures du soin.
ALTER TABLE appointment DROP COLUMN occupiedStartsAt, DROP COLUMN occupiedEndsAt;

-- L'adresse d'une copie ne suivait pas son nouveau nom. `public/.htaccess`
-- redirige les anciennes dès que la nouvelle page existe.
UPDATE IGNORE service SET slug = 'endospheres-corps-visage' WHERE slug = 'corps-copie';
UPDATE IGNORE service SET slug = 'epilation-dielectrique-a-la-minute' WHERE slug = 'epilation-dielectrique-tarif';

-- « Votre avis », le lendemain de la première visite, une seule fois.
ALTER TABLE email_delivery
  MODIFY kind ENUM('BOOKING_CONFIRMATION', 'BOOKING_RESCHEDULED', 'BOOKING_CANCELLED', 'APPOINTMENT_REMINDER', 'DAILY_DIGEST', 'WEEKLY_DIGEST', 'LATE_REQUEST_SUBMITTED', 'LATE_REQUEST_RECEIVED', 'LATE_REQUEST_DECLINED', 'LOGIN_CODE', 'EVE_REMINDER', 'EMAIL_CHANGED', 'DAY_MESSAGE', 'REVIEW_REQUEST') NOT NULL;

-- La mesure des visites : des totaux par jour, rien sur les personnes.
CREATE TABLE site_visit (
  day   DATE NOT NULL,
  kind  ENUM('PAGE', 'ARRIVAL', 'BOOKING') NOT NULL,
  -- L'adresse de la page, ou d'où vient la visite.
  label VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  total INT NOT NULL DEFAULT 1,
  PRIMARY KEY (day, kind, label)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- Les pages sont prérendues : `cron.php publish` relance la mise en ligne.
INSERT INTO site_publication (id, requestedAt) VALUES ('default', UTC_TIMESTAMP(3)) ON DUPLICATE KEY UPDATE requestedAt = VALUES(requestedAt);
