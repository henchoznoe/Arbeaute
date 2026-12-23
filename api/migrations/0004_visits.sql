-- `visitId` relie les soins d'une même venue ; `bookingId`, les dates
-- confirmées ensemble. NULL : rien à relier.
ALTER TABLE appointment
  ADD COLUMN visitId   VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NULL,
  ADD COLUMN bookingId VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NULL,
  ADD KEY appointment_visitId_idx (visitId),
  ADD KEY appointment_bookingId_idx (bookingId);
