-- « Mes rendez-vous » s'ouvre avec un code reçu par e-mail. Un seul code par
-- personne, gardé sous forme d'empreinte ; le suivant le remplace.
CREATE TABLE login_code (
  customerId VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  codeHash   CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  attempts   INT         NOT NULL DEFAULT 0,
  expiresAt  DATETIME(3) NOT NULL,
  PRIMARY KEY (customerId),
  CONSTRAINT login_code_customerId_fkey FOREIGN KEY (customerId) REFERENCES customer (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

ALTER TABLE email_delivery
  MODIFY kind ENUM('BOOKING_CONFIRMATION', 'BOOKING_RESCHEDULED', 'BOOKING_CANCELLED', 'APPOINTMENT_REMINDER', 'DAILY_DIGEST', 'WEEKLY_DIGEST', 'LATE_REQUEST_SUBMITTED', 'LATE_REQUEST_RECEIVED', 'LATE_REQUEST_DECLINED', 'LOGIN_CODE') NOT NULL;
