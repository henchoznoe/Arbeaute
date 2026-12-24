-- Chaque e-mail connaît la personne à qui il a été envoyé, et un renvoi
-- l'échec qu'il remplace. SKIPPED : un rappel devenu faux avant son départ.
ALTER TABLE email_delivery
  MODIFY status ENUM('PENDING', 'SENT', 'FAILED', 'SKIPPED') NOT NULL,
  ADD COLUMN customerId VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER appointmentStartsAt,
  ADD COLUMN resendOfId VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER customerId,
  ADD KEY email_delivery_customerId_createdAt_idx (customerId, createdAt),
  ADD KEY email_delivery_resendOfId_idx (resendOfId),
  ADD CONSTRAINT email_delivery_customerId_fkey FOREIGN KEY (customerId) REFERENCES customer (id) ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE audit_event
  MODIFY entityType ENUM('APPOINTMENT', 'CUSTOMER', 'SERVICE', 'SERVICE_CATEGORY', 'WEEKLY_AVAILABILITY', 'AVAILABILITY_EXCEPTION', 'BOOKING_SETTINGS', 'AGENDA_SETTINGS', 'APPOINTMENT_REQUEST', 'PACKAGE', 'CUSTOMER_PACKAGE', 'EXPORT') NOT NULL,
  MODIFY action ENUM('CREATED', 'UPDATED', 'DELETED', 'CANCELLED', 'RESCHEDULED', 'REORDERED', 'ARCHIVED', 'RESTORED', 'FILE_ASSIGNED', 'FILE_REMOVED', 'ANONYMIZED', 'MERGED', 'ACCEPTED', 'DECLINED', 'DOWNLOADED', 'EMAIL_RESENT') NOT NULL;

-- Les anciens e-mails ne sont reliés que si l'adresse le prouve : un
-- rendez-vous a pu passer à quelqu'un d'autre depuis. `updatedAt` règle les
-- nouvelles tentatives d'envoi : il ne doit pas bouger.
UPDATE email_delivery d JOIN appointment a ON a.id = d.appointmentId AND a.customerEmail = d.recipient
   SET d.customerId = a.customerId, d.updatedAt = d.updatedAt
 WHERE d.kind NOT IN ('LATE_REQUEST_SUBMITTED', 'DAILY_DIGEST', 'WEEKLY_DIGEST');

UPDATE email_delivery d JOIN customer c ON c.emailNormalized = d.recipient
   SET d.customerId = c.id, d.updatedAt = d.updatedAt
 WHERE d.customerId IS NULL AND d.kind NOT IN ('LATE_REQUEST_SUBMITTED', 'DAILY_DIGEST', 'WEEKLY_DIGEST');
