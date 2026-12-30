-- Une demande restée sans réponse se clôt 30 minutes avant l'heure demandée, et
-- la personne en est prévenue.
ALTER TABLE appointment_request
  MODIFY status ENUM('PENDING', 'ACCEPTED', 'DECLINED', 'WITHDRAWN', 'EXPIRED') NOT NULL DEFAULT 'PENDING';

ALTER TABLE email_delivery
  MODIFY kind ENUM('BOOKING_CONFIRMATION', 'BOOKING_RESCHEDULED', 'BOOKING_CANCELLED', 'APPOINTMENT_REMINDER', 'DAILY_DIGEST', 'WEEKLY_DIGEST', 'LATE_REQUEST_SUBMITTED', 'LATE_REQUEST_RECEIVED', 'LATE_REQUEST_DECLINED', 'LOGIN_CODE', 'EVE_REMINDER', 'EMAIL_CHANGED', 'DAY_MESSAGE', 'REVIEW_REQUEST', 'LATE_REQUEST_EXPIRED') NOT NULL;

-- Celles d'avant : closes sans e-mail, il arriverait des jours trop tard.
UPDATE appointment_request SET status = 'EXPIRED', updatedAt = updatedAt
 WHERE status = 'PENDING' AND requestedStartsAt <= UTC_TIMESTAMP(3);
