-- Arzu et Noé ont chacun leur accès. `audit_event.actorId` porte maintenant
-- leur prénom ; `admin` y reste pour les lignes d'avant.
ALTER TABLE audit_event
  MODIFY action ENUM('CREATED', 'UPDATED', 'DELETED', 'CANCELLED', 'RESCHEDULED', 'REORDERED', 'ARCHIVED', 'RESTORED', 'FILE_ASSIGNED', 'FILE_REMOVED', 'ANONYMIZED', 'MERGED', 'ACCEPTED', 'DECLINED', 'DOWNLOADED', 'EMAIL_RESENT', 'MESSAGE_SENT') NOT NULL;

-- À part de `audit_event`, qui refuse tout effacement : ces lignes partent
-- après 90 jours. Ni adresse IP, ni signature complète du navigateur.
CREATE TABLE admin_sign_in (
  id        VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  account   VARCHAR(16) NOT NULL,
  outcome   ENUM('SIGNED_IN', 'SIGNED_OUT', 'FAILED') NOT NULL,
  device    VARCHAR(16) NULL,
  -- Les essais ratés d'un même quart d'heure tiennent sur une ligne.
  attempts  INT         NOT NULL DEFAULT 1,
  createdAt DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY admin_sign_in_createdAt_idx (createdAt)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
