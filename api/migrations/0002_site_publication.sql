-- Publication automatique : les pages publiques sont prérendues depuis le
-- catalogue, il faut donc reconstruire le site quand Arzu change un soin, un
-- forfait ou ses horaires habituels. Une seule ligne :
-- - `requestedAt` : dernière modification qui touche une page publique ;
-- - `dispatchedAt` : dernier lancement du workflow GitHub par `cron.php publish` ;
-- - `publishedAt` : instant où le catalogue du dernier site mis en ligne a été
--   lu — le site est à jour quand il n'est pas antérieur à `requestedAt`.
CREATE TABLE site_publication (
  id           VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'default',
  requestedAt  DATETIME(3)  NULL,
  dispatchedAt DATETIME(3)  NULL,
  publishedAt  DATETIME(3)  NULL,
  lastError    VARCHAR(500) NULL,
  updatedAt    DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

INSERT INTO site_publication (id) VALUES ('default');
