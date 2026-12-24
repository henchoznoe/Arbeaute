-- « Prévenir les clients d'une journée » : le mot d'Arzu, sans rien annuler.
ALTER TABLE email_delivery
  MODIFY kind ENUM('BOOKING_CONFIRMATION', 'BOOKING_RESCHEDULED', 'BOOKING_CANCELLED', 'APPOINTMENT_REMINDER', 'DAILY_DIGEST', 'WEEKLY_DIGEST', 'LATE_REQUEST_SUBMITTED', 'LATE_REQUEST_RECEIVED', 'LATE_REQUEST_DECLINED', 'LOGIN_CODE', 'EVE_REMINDER', 'EMAIL_CHANGED', 'DAY_MESSAGE') NOT NULL;

-- « Clients à recontacter » : la dernière fois qu'Arzu a noté l'avoir fait.
ALTER TABLE customer ADD COLUMN recontactedAt DATETIME(3) NULL AFTER remindersEnabled;
