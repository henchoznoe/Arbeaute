-- File d'envoi : le message est préparé au moment de l'action, puis remis au
-- SMTP après la réponse HTTP ou par `cron.php outbox`, à un débit que le
-- serveur de Hostinger accepte. Le corps n'est gardé que le temps de l'envoi :
-- une fois parti ou abandonné, seuls l'objet et le destinataire restent,
-- comme avec Resend.
ALTER TABLE email_delivery
  ADD COLUMN payload LONGTEXT NULL CHECK (payload IS NULL OR JSON_VALID(payload)) AFTER error;
