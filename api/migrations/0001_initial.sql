-- Schéma initial, traduit de prisma/schema.prisma (henchoznoe/Arbeaute) et des
-- SQL bruts de ses migrations. Les noms de tables et de colonnes sont repris à
-- l'identique pour que l'import des données de Neon reste une simple copie.
--
-- Conventions :
-- - identifiants en VARCHAR(191) : le seed historique de Prisma a écrit des
--   clés lisibles (`service-<slug>`), bien plus longues qu'un cuid ;
-- - instants en DATETIME(3), toujours en UTC (la connexion force +00:00) ;
-- - identifiants et clés techniques en ASCII binaire ; le texte en
--   utf8mb4_uca1400_ai_ci, insensible aux accents pour la recherche ;
-- - les garde-fous que PostgreSQL tenait par contrainte ou trigger sont tenus
--   ici par des triggers qui refusent l'écriture avec SIGNAL SQLSTATE '45000'.
--   Le message est un code stable que l'API traduit pour l'écran.

CREATE TABLE service_category (
  id          VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  slug        VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  name        VARCHAR(191) NOT NULL,
  description TEXT NULL,
  color       VARCHAR(16)  NOT NULL DEFAULT '#d99086',
  sortOrder   INT          NOT NULL DEFAULT 0,
  isActive    TINYINT(1)   NOT NULL DEFAULT 1,
  createdAt   DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updatedAt   DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY service_category_slug_key (slug),
  KEY service_category_isActive_sortOrder_idx (isActive, sortOrder)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

CREATE TABLE service (
  id                  VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  slug                VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  agendaSourceId      INT NULL,
  categoryId          VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NULL,
  name                VARCHAR(191) NOT NULL,
  description         TEXT NULL,
  preparationAdvice   TEXT NULL,
  contraindications   TEXT NULL,
  expectedResults     TEXT NULL,
  aftercareAdvice     TEXT NULL,
  faqQuestion1        TEXT NULL,
  faqAnswer1          TEXT NULL,
  faqQuestion2        TEXT NULL,
  faqAnswer2          TEXT NULL,
  faqQuestion3        TEXT NULL,
  faqAnswer3          TEXT NULL,
  priceNote           TEXT NULL,
  realdealsValidUntil CHAR(10) CHARACTER SET ascii NULL,
  durationMinutes     INT          NOT NULL,
  preparationMinutes  INT          NOT NULL DEFAULT 0,
  cleanupMinutes      INT          NOT NULL DEFAULT 0,
  priceCents          INT          NOT NULL,
  color               VARCHAR(16)  NOT NULL DEFAULT '#d99086',
  imageUrl            VARCHAR(2048) NULL,
  imageDisplayMode    ENUM('COVER', 'CONTAIN') NOT NULL DEFAULT 'COVER',
  consentFormUrl      VARCHAR(2048) NULL,
  sortOrder           INT          NOT NULL DEFAULT 0,
  isBookable          TINYINT(1)   NOT NULL DEFAULT 1,
  isVisible           TINYINT(1)   NOT NULL DEFAULT 1,
  isArchived          TINYINT(1)   NOT NULL DEFAULT 0,
  createdAt           DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updatedAt           DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY service_slug_key (slug),
  UNIQUE KEY service_agendaSourceId_key (agendaSourceId),
  KEY service_categoryId_isArchived_sortOrder_idx (categoryId, isArchived, sortOrder),
  KEY service_isBookable_isVisible_isArchived_idx (isBookable, isVisible, isArchived),
  CONSTRAINT service_categoryId_fkey FOREIGN KEY (categoryId) REFERENCES service_category (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

CREATE TABLE package (
  id             VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  slug           VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  name           VARCHAR(191) NOT NULL,
  description    TEXT NULL,
  priceCents     INT          NOT NULL,
  sessionCount   INT          NOT NULL,
  validityMonths INT          NOT NULL DEFAULT 12,
  imageUrl       VARCHAR(2048) NULL,
  sortOrder      INT          NOT NULL DEFAULT 0,
  isVisible      TINYINT(1)   NOT NULL DEFAULT 1,
  isArchived     TINYINT(1)   NOT NULL DEFAULT 0,
  createdAt      DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updatedAt      DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY package_slug_key (slug),
  KEY package_isVisible_isArchived_sortOrder_idx (isVisible, isArchived, sortOrder)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

CREATE TABLE package_service (
  packageId VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  serviceId VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  sortOrder INT NOT NULL DEFAULT 0,
  PRIMARY KEY (packageId, serviceId),
  KEY package_service_serviceId_idx (serviceId),
  CONSTRAINT package_service_packageId_fkey FOREIGN KEY (packageId) REFERENCES package (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT package_service_serviceId_fkey FOREIGN KEY (serviceId) REFERENCES service (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

CREATE TABLE weekly_availability (
  id          VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  dayOfWeek   INT         NOT NULL,
  startMinute INT         NOT NULL,
  endMinute   INT         NOT NULL,
  createdAt   DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updatedAt   DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY weekly_availability_dayOfWeek_startMinute_endMinute_key (dayOfWeek, startMinute, endMinute),
  KEY weekly_availability_dayOfWeek_startMinute_idx (dayOfWeek, startMinute)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

CREATE TABLE availability_exception (
  id        VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  groupId   VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  type      ENUM('AVAILABLE', 'UNAVAILABLE') NOT NULL,
  startsAt  DATETIME(3)  NOT NULL,
  endsAt    DATETIME(3)  NOT NULL,
  label     VARCHAR(191) NULL,
  createdAt DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updatedAt DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY availability_exception_startsAt_endsAt_type_idx (startsAt, endsAt, type),
  KEY availability_exception_groupId_startsAt_idx (groupId, startsAt)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- `customerChangeCutoffHours` est repris tel quel : la version Next.js l'ignore
-- déjà, sa suppression était prévue en deuxième release.
CREATE TABLE booking_settings (
  id                        VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'default',
  minBookingNoticeHours     INT         NOT NULL DEFAULT 12,
  bookingHorizonMonths      INT         NOT NULL DEFAULT 3,
  customerChangeCutoffHours INT         NOT NULL DEFAULT 48,
  slotIntervalMinutes       INT         NOT NULL DEFAULT 15,
  lateRequestsEnabled       TINYINT(1)  NOT NULL DEFAULT 0,
  lateRequestFloorHours     INT         NOT NULL DEFAULT 2,
  createdAt                 DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updatedAt                 DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- `visibleDays` était un INT[] PostgreSQL : il devient un tableau JSON.
CREATE TABLE agenda_settings (
  id          VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'default',
  visibleDays LONGTEXT    NOT NULL DEFAULT '[1,2,3,4,5,6,0]' CHECK (JSON_VALID(visibleDays)),
  createdAt   DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updatedAt   DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

CREATE TABLE customer (
  id              VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  identityVersion INT          NOT NULL DEFAULT 1,
  firstName       VARCHAR(191) NULL,
  lastName        VARCHAR(191) NOT NULL,
  email           VARCHAR(254) NOT NULL,
  -- Clé d'identité : une adresse, une personne. Comparaison binaire, l'adresse
  -- étant déjà normalisée par l'application.
  emailNormalized VARCHAR(254) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  phone           VARCHAR(64)  NOT NULL,
  phoneNormalized VARCHAR(64)  CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  searchName      VARCHAR(255) NOT NULL,
  firstSeenAt     DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  lastSeenAt      DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  createdAt       DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updatedAt       DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  anonymizedAt    DATETIME(3)  NULL,
  internalNote    TEXT NULL,
  preferences     TEXT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY customer_emailNormalized_key (emailNormalized),
  KEY customer_phoneNormalized_idx (phoneNormalized),
  KEY customer_searchName_idx (searchName),
  KEY customer_anonymizedAt_idx (anonymizedAt)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

CREATE TABLE appointment (
  id                     VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  serviceId              VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  customerId             VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NULL,
  serviceNameSnapshot    VARCHAR(191) NOT NULL,
  servicePriceCents      INT          NOT NULL,
  serviceDurationMinutes INT          NOT NULL,
  preparationMinutes     INT          NOT NULL DEFAULT 0,
  cleanupMinutes         INT          NOT NULL DEFAULT 0,
  startsAt               DATETIME(3)  NOT NULL,
  endsAt                 DATETIME(3)  NOT NULL,
  occupiedStartsAt       DATETIME(3)  NOT NULL,
  occupiedEndsAt         DATETIME(3)  NOT NULL,
  customerFirstName      VARCHAR(191) NULL,
  customerLastName       VARCHAR(191) NOT NULL,
  customerSearchName     VARCHAR(255) NOT NULL,
  customerEmail          VARCHAR(254) NULL,
  customerPhone          VARCHAR(64)  NULL,
  comment                TEXT NULL,
  allowsOverlap          TINYINT(1)   NOT NULL DEFAULT 0,
  hasRealdeals           TINYINT(1)   NOT NULL DEFAULT 0,
  realdealsValidUntil    CHAR(10) CHARACTER SET ascii NULL,
  source                 ENUM('PUBLIC', 'ADMIN') NOT NULL,
  status                 ENUM('CONFIRMED', 'CANCELLED', 'COMPLETED', 'NO_SHOW') NOT NULL DEFAULT 'CONFIRMED',
  cancelledAt            DATETIME(3)  NULL,
  createdAt              DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updatedAt              DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY appointment_startsAt_endsAt_status_idx (startsAt, endsAt, status),
  KEY appointment_occupiedStartsAt_occupiedEndsAt_status_idx (occupiedStartsAt, occupiedEndsAt, status),
  KEY appointment_customerEmail_customerPhone_startsAt_idx (customerEmail, customerPhone, startsAt),
  KEY appointment_customerPhone_startsAt_idx (customerPhone, startsAt),
  KEY appointment_customerSearchName_startsAt_idx (customerSearchName, startsAt),
  KEY appointment_customerId_startsAt_status_idx (customerId, startsAt, status),
  KEY appointment_serviceId_startsAt_idx (serviceId, startsAt),
  KEY appointment_status_source_startsAt_idx (status, source, startsAt),
  CONSTRAINT appointment_occupied_range_check CHECK (occupiedStartsAt <= startsAt AND startsAt < endsAt AND endsAt <= occupiedEndsAt),
  CONSTRAINT appointment_serviceId_fkey FOREIGN KEY (serviceId) REFERENCES service (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT appointment_customerId_fkey FOREIGN KEY (customerId) REFERENCES customer (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

CREATE TABLE customer_package (
  id                     VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  packageId              VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NULL,
  customerId             VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  packageNameSnapshot    VARCHAR(191) NOT NULL,
  packagePriceCents      INT          NOT NULL,
  sessionCountSnapshot   INT          NOT NULL,
  validityMonthsSnapshot INT          NOT NULL,
  installmentCount       INT          NOT NULL,
  validityStartsAt       DATETIME(3)  NULL,
  expiresAtOverride      DATETIME(3)  NULL,
  status                 ENUM('ACTIVE', 'CANCELLED') NOT NULL DEFAULT 'ACTIVE',
  revenueAppointmentId   VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NULL,
  cancelledAt            DATETIME(3)  NULL,
  createdAt              DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updatedAt              DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY customer_package_revenueAppointmentId_key (revenueAppointmentId),
  KEY customer_package_customerId_status_createdAt_idx (customerId, status, createdAt),
  KEY customer_package_status_validityStartsAt_idx (status, validityStartsAt),
  CONSTRAINT customer_package_installments_check CHECK (installmentCount IN (1, 2, 3)),
  CONSTRAINT customer_package_sessions_check CHECK (sessionCountSnapshot > 0),
  CONSTRAINT customer_package_price_check CHECK (packagePriceCents >= 0),
  CONSTRAINT customer_package_packageId_fkey FOREIGN KEY (packageId) REFERENCES package (id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT customer_package_customerId_fkey FOREIGN KEY (customerId) REFERENCES customer (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT customer_package_revenueAppointmentId_fkey FOREIGN KEY (revenueAppointmentId) REFERENCES appointment (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

CREATE TABLE customer_package_service (
  customerPackageId VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  serviceId         VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  PRIMARY KEY (customerPackageId, serviceId),
  KEY customer_package_service_serviceId_idx (serviceId),
  CONSTRAINT customer_package_service_customerPackageId_fkey FOREIGN KEY (customerPackageId) REFERENCES customer_package (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT customer_package_service_serviceId_fkey FOREIGN KEY (serviceId) REFERENCES service (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

CREATE TABLE package_session (
  id                VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  customerPackageId VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  appointmentId     VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  creditState       ENUM('COUNTED', 'DECISION_REQUIRED', 'RETURNED') NOT NULL DEFAULT 'COUNTED',
  createdAt         DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updatedAt         DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY package_session_appointmentId_key (appointmentId),
  KEY package_session_customerPackageId_creditState_idx (customerPackageId, creditState),
  CONSTRAINT package_session_customerPackageId_fkey FOREIGN KEY (customerPackageId) REFERENCES customer_package (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT package_session_appointmentId_fkey FOREIGN KEY (appointmentId) REFERENCES appointment (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

CREATE TABLE appointment_request (
  id                     VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  serviceId              VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  customerId             VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  requestedStartsAt      DATETIME(3)  NOT NULL,
  serviceNameSnapshot    VARCHAR(191) NOT NULL,
  servicePriceCents      INT          NOT NULL,
  serviceDurationMinutes INT          NOT NULL,
  preparationMinutes     INT          NOT NULL DEFAULT 0,
  cleanupMinutes         INT          NOT NULL DEFAULT 0,
  comment                TEXT NULL,
  hasRealdeals           TINYINT(1)   NOT NULL DEFAULT 0,
  realdealsValidUntil    CHAR(10) CHARACTER SET ascii NULL,
  status                 ENUM('PENDING', 'ACCEPTED', 'DECLINED', 'WITHDRAWN') NOT NULL DEFAULT 'PENDING',
  decidedAt              DATETIME(3)  NULL,
  declineReason          TEXT NULL,
  appointmentId          VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NULL,
  createdAt              DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updatedAt              DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY appointment_request_appointmentId_key (appointmentId),
  KEY appointment_request_status_requestedStartsAt_idx (status, requestedStartsAt),
  KEY appointment_request_customerId_createdAt_idx (customerId, createdAt),
  CONSTRAINT appointment_request_serviceId_fkey FOREIGN KEY (serviceId) REFERENCES service (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT appointment_request_customerId_fkey FOREIGN KEY (customerId) REFERENCES customer (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT appointment_request_appointmentId_fkey FOREIGN KEY (appointmentId) REFERENCES appointment (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

CREATE TABLE appointment_activity (
  id                          VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  type                        ENUM('CREATED', 'RESCHEDULED', 'CANCELLED') NOT NULL,
  appointmentId               VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NULL,
  customerFirstNameSnapshot   VARCHAR(191) NULL,
  customerLastNameSnapshot    VARCHAR(191) NOT NULL,
  serviceNameSnapshot         VARCHAR(191) NOT NULL,
  appointmentStartsAt         DATETIME(3)  NOT NULL,
  previousAppointmentStartsAt DATETIME(3)  NULL,
  readAt                      DATETIME(3)  NULL,
  createdAt                   DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY appointment_activity_createdAt_idx (createdAt),
  KEY appointment_activity_readAt_createdAt_idx (readAt, createdAt),
  KEY appointment_activity_appointmentId_createdAt_idx (appointmentId, createdAt),
  CONSTRAINT appointment_activity_appointmentId_fkey FOREIGN KEY (appointmentId) REFERENCES appointment (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

CREATE TABLE audit_event (
  id          VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  actorType   ENUM('ADMIN', 'CUSTOMER') NOT NULL,
  actorId     VARCHAR(64)  NOT NULL,
  entityType  ENUM('APPOINTMENT', 'CUSTOMER', 'SERVICE', 'SERVICE_CATEGORY', 'WEEKLY_AVAILABILITY', 'AVAILABILITY_EXCEPTION', 'BOOKING_SETTINGS', 'AGENDA_SETTINGS', 'APPOINTMENT_REQUEST', 'PACKAGE', 'CUSTOMER_PACKAGE') NOT NULL,
  entityId    VARCHAR(64)  NOT NULL,
  entityLabel VARCHAR(255) NULL,
  -- MERGED ne s'écrit plus depuis l'identité par adresse seule, mais des
  -- événements passés le portent.
  action      ENUM('CREATED', 'UPDATED', 'DELETED', 'CANCELLED', 'RESCHEDULED', 'REORDERED', 'ARCHIVED', 'RESTORED', 'FILE_ASSIGNED', 'FILE_REMOVED', 'ANONYMIZED', 'MERGED', 'ACCEPTED', 'DECLINED') NOT NULL,
  changes     LONGTEXT NULL CHECK (changes IS NULL OR JSON_VALID(changes)),
  createdAt   DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY audit_event_createdAt_idx (createdAt),
  KEY audit_event_entityType_entityId_createdAt_idx (entityType, entityId, createdAt),
  KEY audit_event_action_createdAt_idx (action, createdAt),
  KEY audit_event_actorType_createdAt_idx (actorType, createdAt)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

CREATE TABLE email_delivery (
  id                  VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  -- DAILY_DIGEST ne s'écrit plus depuis la v3 ; des envois passés le portent.
  kind                ENUM('BOOKING_CONFIRMATION', 'BOOKING_RESCHEDULED', 'BOOKING_CANCELLED', 'APPOINTMENT_REMINDER', 'DAILY_DIGEST', 'WEEKLY_DIGEST', 'LATE_REQUEST_SUBMITTED', 'LATE_REQUEST_RECEIVED', 'LATE_REQUEST_DECLINED') NOT NULL,
  status              ENUM('PENDING', 'SENT', 'FAILED') NOT NULL,
  recipient           VARCHAR(254) NOT NULL,
  subject             VARCHAR(998) NOT NULL,
  appointmentId       VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NULL,
  appointmentStartsAt DATETIME(3)  NULL,
  deduplicationKey    VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NULL,
  providerId          VARCHAR(191) NULL,
  error               TEXT NULL,
  attempts            INT          NOT NULL DEFAULT 1,
  sentAt              DATETIME(3)  NULL,
  createdAt           DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updatedAt           DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY email_delivery_deduplicationKey_key (deduplicationKey),
  KEY email_delivery_status_createdAt_idx (status, createdAt),
  KEY email_delivery_createdAt_idx (createdAt),
  KEY email_delivery_appointmentId_createdAt_idx (appointmentId, createdAt),
  CONSTRAINT email_delivery_appointmentId_fkey FOREIGN KEY (appointmentId) REFERENCES appointment (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

CREATE TABLE rate_limit_bucket (
  id          VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  keyHash     VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  action      VARCHAR(64)  CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  windowStart DATETIME(3)  NOT NULL,
  count       INT          NOT NULL DEFAULT 1,
  expiresAt   DATETIME(3)  NOT NULL,
  createdAt   DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updatedAt   DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY rate_limit_bucket_keyHash_action_windowStart_key (keyHash, action, windowStart),
  KEY rate_limit_bucket_expiresAt_idx (expiresAt)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- La ligne de réglages sert aussi de verrou de réservation : elle doit exister
-- avant le premier rendez-vous. L'import des données la remplacera.
INSERT INTO booking_settings (id) VALUES ('default');
INSERT INTO agenda_settings (id) VALUES ('default');

DELIMITER $$

-- Toute modification de l'adresse ou du téléphone ferme les sessions ouvertes,
-- même pour une correction faite directement en SQL.
CREATE TRIGGER customer_identity_version_trigger
BEFORE UPDATE ON customer
FOR EACH ROW
BEGIN
  IF NOT (OLD.emailNormalized <=> NEW.emailNormalized)
     OR NOT (OLD.phoneNormalized <=> NEW.phoneNormalized) THEN
    SET NEW.identityVersion = OLD.identityVersion + 1;
  END IF;
END$$

CREATE TRIGGER audit_event_prevent_update
BEFORE UPDATE ON audit_event
FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_event_append_only';
END$$

CREATE TRIGGER audit_event_prevent_delete
BEFORE DELETE ON audit_event
FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_event_append_only';
END$$

-- Remplace la contrainte d'exclusion GIST `appointment_no_confirmed_overlap`.
-- Le verrou sur la ligne de réglages sérialise toutes les écritures de
-- rendez-vous confirmés ; la relecture verrouillante voit alors les rendez-vous
-- validés entre-temps, ce qu'une lecture simple (instantané) ne garantirait pas.
-- Comme avant, une superposition assumée par Arzu (`allowsOverlap`) est exclue
-- du contrôle, dans les deux sens.
CREATE TRIGGER appointment_no_confirmed_overlap_insert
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
      AND occupiedStartsAt < NEW.occupiedEndsAt
      AND occupiedEndsAt > NEW.occupiedStartsAt
    LOCK IN SHARE MODE;
    IF overlapping > 0 THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'appointment_overlap';
    END IF;
  END IF;
END$$

CREATE TRIGGER appointment_no_confirmed_overlap_update
BEFORE UPDATE ON appointment
FOR EACH ROW
BEGIN
  DECLARE overlapping INT DEFAULT 0;
  -- Une modification qui ne touche ni l'horaire, ni le statut, ni la dérogation
  -- (une note, des coordonnées effacées) ne doit pas buter sur l'historique.
  IF NEW.status = 'CONFIRMED' AND NOT NEW.allowsOverlap
     AND (OLD.status <> NEW.status
          OR OLD.allowsOverlap <> NEW.allowsOverlap
          OR OLD.occupiedStartsAt <> NEW.occupiedStartsAt
          OR OLD.occupiedEndsAt <> NEW.occupiedEndsAt) THEN
    SELECT 1 INTO overlapping FROM booking_settings WHERE id = 'default' FOR UPDATE;
    SELECT COUNT(*) INTO overlapping
    FROM appointment
    WHERE status = 'CONFIRMED'
      AND NOT allowsOverlap
      AND id <> NEW.id
      AND occupiedStartsAt < NEW.occupiedEndsAt
      AND occupiedEndsAt > NEW.occupiedStartsAt
    LOCK IN SHARE MODE;
    IF overlapping > 0 THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'appointment_overlap';
    END IF;
  END IF;
END$$

-- Une séance ne se rattache qu'à un forfait actif, du même client, pour un
-- soin prévu par le contrat, tant qu'il reste un crédit et que le forfait
-- n'est pas échu. Le corps est répété pour INSERT et UPDATE : MariaDB n'admet
-- qu'un événement par trigger, et une procédure stockée exigerait des droits
-- que l'hébergement mutualisé n'accorde pas forcément.
CREATE TRIGGER package_session_validate_insert
BEFORE INSERT ON package_session
FOR EACH ROW
BEGIN
  DECLARE found_package INT DEFAULT 0;
  DECLARE found_appointment INT DEFAULT 0;
  DECLARE package_status VARCHAR(16);
  DECLARE package_customer VARCHAR(191);
  DECLARE package_sessions INT;
  DECLARE package_validity INT;
  DECLARE package_override DATETIME(3);
  DECLARE appointment_customer VARCHAR(191);
  DECLARE appointment_service VARCHAR(191);
  DECLARE appointment_start DATETIME(3);
  DECLARE used_credits INT DEFAULT 0;
  DECLARE first_start DATETIME(3);
  DECLARE last_start DATETIME(3);
  DECLARE CONTINUE HANDLER FOR NOT FOUND BEGIN END;

  SELECT 1, status, customerId, sessionCountSnapshot, validityMonthsSnapshot, expiresAtOverride
    INTO found_package, package_status, package_customer, package_sessions, package_validity, package_override
    FROM customer_package WHERE id = NEW.customerPackageId FOR UPDATE;
  IF found_package = 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'customer_package_missing';
  END IF;

  SELECT 1, customerId, serviceId, startsAt
    INTO found_appointment, appointment_customer, appointment_service, appointment_start
    FROM appointment WHERE id = NEW.appointmentId;
  IF found_appointment = 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'appointment_missing';
  END IF;

  IF package_status <> 'ACTIVE' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'customer_package_inactive';
  END IF;
  IF NOT (appointment_customer <=> package_customer) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'customer_package_other_customer';
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM customer_package_service
    WHERE customerPackageId = NEW.customerPackageId AND serviceId = appointment_service
  ) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'customer_package_service_not_allowed';
  END IF;

  IF NEW.creditState <> 'RETURNED' THEN
    SELECT COUNT(*), MIN(a.startsAt), MAX(a.startsAt)
      INTO used_credits, first_start, last_start
      FROM package_session ps
      JOIN appointment a ON a.id = ps.appointmentId
      WHERE ps.customerPackageId = NEW.customerPackageId
        AND ps.creditState <> 'RETURNED'
        AND ps.id <> NEW.id;
    IF used_credits >= package_sessions THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'customer_package_no_credit';
    END IF;
    SET first_start = LEAST(COALESCE(first_start, appointment_start), appointment_start);
    SET last_start = GREATEST(COALESCE(last_start, appointment_start), appointment_start);
    IF last_start > COALESCE(package_override, first_start + INTERVAL package_validity MONTH) THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'customer_package_expired';
    END IF;
  END IF;
END$$

CREATE TRIGGER package_session_validate_update
BEFORE UPDATE ON package_session
FOR EACH ROW
BEGIN
  DECLARE found_package INT DEFAULT 0;
  DECLARE found_appointment INT DEFAULT 0;
  DECLARE package_status VARCHAR(16);
  DECLARE package_customer VARCHAR(191);
  DECLARE package_sessions INT;
  DECLARE package_validity INT;
  DECLARE package_override DATETIME(3);
  DECLARE appointment_customer VARCHAR(191);
  DECLARE appointment_service VARCHAR(191);
  DECLARE appointment_start DATETIME(3);
  DECLARE used_credits INT DEFAULT 0;
  DECLARE first_start DATETIME(3);
  DECLARE last_start DATETIME(3);
  DECLARE CONTINUE HANDLER FOR NOT FOUND BEGIN END;

  IF OLD.customerPackageId <> NEW.customerPackageId
     OR OLD.appointmentId <> NEW.appointmentId
     OR OLD.creditState <> NEW.creditState THEN
    SELECT 1, status, customerId, sessionCountSnapshot, validityMonthsSnapshot, expiresAtOverride
      INTO found_package, package_status, package_customer, package_sessions, package_validity, package_override
      FROM customer_package WHERE id = NEW.customerPackageId FOR UPDATE;
    IF found_package = 0 THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'customer_package_missing';
    END IF;

    SELECT 1, customerId, serviceId, startsAt
      INTO found_appointment, appointment_customer, appointment_service, appointment_start
      FROM appointment WHERE id = NEW.appointmentId;
    IF found_appointment = 0 THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'appointment_missing';
    END IF;

    IF package_status <> 'ACTIVE' THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'customer_package_inactive';
    END IF;
    IF NOT (appointment_customer <=> package_customer) THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'customer_package_other_customer';
    END IF;
    IF NOT EXISTS (
      SELECT 1 FROM customer_package_service
      WHERE customerPackageId = NEW.customerPackageId AND serviceId = appointment_service
    ) THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'customer_package_service_not_allowed';
    END IF;

    IF NEW.creditState <> 'RETURNED' THEN
      SELECT COUNT(*), MIN(a.startsAt), MAX(a.startsAt)
        INTO used_credits, first_start, last_start
        FROM package_session ps
        JOIN appointment a ON a.id = ps.appointmentId
        WHERE ps.customerPackageId = NEW.customerPackageId
          AND ps.creditState <> 'RETURNED'
          AND ps.id <> NEW.id;
      IF used_credits >= package_sessions THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'customer_package_no_credit';
      END IF;
      SET first_start = LEAST(COALESCE(first_start, appointment_start), appointment_start);
      SET last_start = GREATEST(COALESCE(last_start, appointment_start), appointment_start);
      IF last_start > COALESCE(package_override, first_start + INTERVAL package_validity MONTH) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'customer_package_expired';
      END IF;
    END IF;
  END IF;
END$$

-- Une suppression libère un crédit : elle prend le même verrou que l'ajout,
-- pour ne pas croiser une réservation concurrente du dernier crédit.
CREATE TRIGGER package_session_delete_lock
BEFORE DELETE ON package_session
FOR EACH ROW
BEGIN
  DECLARE locked INT DEFAULT 0;
  DECLARE CONTINUE HANDLER FOR NOT FOUND BEGIN END;
  SELECT 1 INTO locked FROM customer_package WHERE id = OLD.customerPackageId FOR UPDATE;
END$$

-- Une séance déjà rattachée ne doit pas sortir silencieusement du contrat quand
-- le rendez-vous change ensuite de client, de soin ou d'horaire.
CREATE TRIGGER linked_package_appointment_validate
BEFORE UPDATE ON appointment
FOR EACH ROW
FOLLOWS appointment_no_confirmed_overlap_update
BEGIN
  DECLARE found_package INT DEFAULT 0;
  DECLARE package_id VARCHAR(191);
  DECLARE package_customer VARCHAR(191);
  DECLARE package_validity INT;
  DECLARE package_override DATETIME(3);
  DECLARE first_start DATETIME(3);
  DECLARE last_start DATETIME(3);
  DECLARE package_expiry DATETIME(3);
  DECLARE CONTINUE HANDLER FOR NOT FOUND BEGIN END;

  IF NOT (OLD.customerId <=> NEW.customerId)
     OR OLD.serviceId <> NEW.serviceId
     OR OLD.startsAt <> NEW.startsAt THEN
    SELECT 1, cp.id, cp.customerId, cp.validityMonthsSnapshot, cp.expiresAtOverride
      INTO found_package, package_id, package_customer, package_validity, package_override
      FROM package_session ps
      JOIN customer_package cp ON cp.id = ps.customerPackageId
      WHERE ps.appointmentId = NEW.id
      FOR UPDATE;

    IF found_package = 1 THEN
      IF NOT (NEW.customerId <=> package_customer) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'customer_package_other_customer';
      END IF;
      IF NOT EXISTS (
        SELECT 1 FROM customer_package_service
        WHERE customerPackageId = package_id AND serviceId = NEW.serviceId
      ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'customer_package_service_not_allowed';
      END IF;

      SELECT
        MIN(CASE WHEN ps.appointmentId = NEW.id THEN NEW.startsAt ELSE a.startsAt END),
        MAX(CASE WHEN ps.appointmentId = NEW.id THEN NEW.startsAt ELSE a.startsAt END)
        INTO first_start, last_start
        FROM package_session ps
        JOIN appointment a ON a.id = ps.appointmentId
        WHERE ps.customerPackageId = package_id
          AND ps.creditState <> 'RETURNED';

      SET package_expiry = COALESCE(package_override, first_start + INTERVAL package_validity MONTH);
      IF package_expiry IS NOT NULL AND last_start > package_expiry THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'customer_package_expired';
      END IF;
    END IF;
  END IF;
END$$

DELIMITER ;
