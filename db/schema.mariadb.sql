-- ============================================================
-- Salud & Vida · Esquema MariaDB 10.3 (ETECSA)
--
-- Equivalente al esquema de Supabase (Postgres) adaptado al
-- stack propio: Apache + PHP 7.3 + MariaDB 10.3.
--
-- Cómo importarlo:
--   mysql -u deshidratados -p deshidratados < db/schema.mariadb.sql
-- o pegando el archivo completo en phpMyAdmin → Importar.
--
-- Es idempotente: puede ejecutarse más de una vez sin duplicar
-- filas ni romper nada. No borra datos existentes.
--
-- Diferencias respecto a Postgres:
--   · uuid          → CHAR(36) DEFAULT (UUID())
--   · text[]        → JSON (array de strings)
--   · jsonb         → JSON
--   · timestamptz   → DATETIME en UTC (defaults con UTC_TIMESTAMP)
--   · RLS/auth      → se sustituye por sesiones PHP (tabla admin_users)
-- ============================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- ------------------------------------------------------------
-- TABLAS DE CATÁLOGO
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS categories (
  id         CHAR(36)     NOT NULL DEFAULT (UUID()) PRIMARY KEY,
  slug       VARCHAR(120) NOT NULL,
  label      VARCHAR(160) NOT NULL,
  sort_order INT          NOT NULL DEFAULT 0,
  created_at DATETIME     NOT NULL DEFAULT (UTC_TIMESTAMP()),
  UNIQUE KEY uq_categories_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS presentations (
  id         CHAR(36)     NOT NULL DEFAULT (UUID()) PRIMARY KEY,
  slug       VARCHAR(120) NOT NULL,
  name       VARCHAR(160) NOT NULL,
  sort_order INT          NOT NULL DEFAULT 0,
  created_at DATETIME     NOT NULL DEFAULT (UTC_TIMESTAMP()),
  UNIQUE KEY uq_presentations_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS products (
  id          CHAR(36)      NOT NULL DEFAULT (UUID()) PRIMARY KEY,
  slug        VARCHAR(120)  NOT NULL,
  name        VARCHAR(160)  NOT NULL,
  category_id CHAR(36)      NULL,
  description TEXT          NOT NULL,
  origin      VARCHAR(160)  NOT NULL DEFAULT '',
  rating      DECIMAL(2,1)  NOT NULL DEFAULT 0,
  reviews     INT           NOT NULL DEFAULT 0,
  badge       VARCHAR(80)   NULL,
  image       VARCHAR(1024) NULL,
  images      JSON          NOT NULL DEFAULT (JSON_ARRAY()),
  active      TINYINT(1)    NOT NULL DEFAULT 1,
  sort_order  INT           NOT NULL DEFAULT 0,
  created_at  DATETIME      NOT NULL DEFAULT (UTC_TIMESTAMP()),
  UNIQUE KEY uq_products_slug (slug),
  KEY idx_products_category (category_id),
  KEY idx_products_active (active, sort_order),
  CONSTRAINT fk_products_category
    FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- La tienda usa `image` como foto principal y `images` como galería.
-- En bases creadas antes de existir la columna, se añade sin perder datos.
ALTER TABLE products ADD COLUMN IF NOT EXISTS image VARCHAR(1024) NULL AFTER badge;

CREATE TABLE IF NOT EXISTS variants (
  id              CHAR(36)     NOT NULL DEFAULT (UUID()) PRIMARY KEY,
  product_id      CHAR(36)     NOT NULL,
  weight          VARCHAR(20)  NOT NULL DEFAULT '100',
  label           VARCHAR(160) NOT NULL,
  price           DECIMAL(10,2) NOT NULL DEFAULT 0,
  presentation_id CHAR(36)     NULL,
  images          JSON         NOT NULL DEFAULT (JSON_ARRAY()),
  KEY idx_variants_product (product_id),
  KEY idx_variants_presentation (presentation_id),
  CONSTRAINT fk_variants_product
    FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
  CONSTRAINT fk_variants_presentation
    FOREIGN KEY (presentation_id) REFERENCES presentations (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reviews (
  id         CHAR(36)     NOT NULL DEFAULT (UUID()) PRIMARY KEY,
  product_id CHAR(36)     NULL,
  author     VARCHAR(160) NOT NULL,
  rating     TINYINT      NOT NULL,
  comment    TEXT         NOT NULL,
  status     VARCHAR(20)  NOT NULL DEFAULT 'approved',
  created_at DATETIME     NOT NULL DEFAULT (UTC_TIMESTAMP()),
  KEY idx_reviews_product (product_id),
  KEY idx_reviews_status (status),
  KEY idx_reviews_created (created_at),
  CONSTRAINT fk_reviews_product
    FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
  CONSTRAINT chk_reviews_rating CHECK (rating BETWEEN 1 AND 5),
  CONSTRAINT chk_reviews_status CHECK (status IN ('pending', 'approved', 'rejected'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- BOLETÍN
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS subscribers (
  id         CHAR(36)     NOT NULL DEFAULT (UUID()) PRIMARY KEY,
  email      VARCHAR(320) NOT NULL,
  email_norm VARCHAR(320) AS (LOWER(TRIM(email))) PERSISTENT,
  source     VARCHAR(40)  NOT NULL DEFAULT 'footer',
  created_at DATETIME     NOT NULL DEFAULT (UTC_TIMESTAMP()),
  UNIQUE KEY uq_subscribers_email (email_norm),
  KEY idx_subscribers_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS newsletter_history (
  id               CHAR(36)     NOT NULL DEFAULT (UUID()) PRIMARY KEY,
  subject          VARCHAR(255) NOT NULL,
  html             MEDIUMTEXT   NOT NULL,
  sent_at          DATETIME     NOT NULL DEFAULT (UTC_TIMESTAMP()),
  recipients_count INT          NOT NULL DEFAULT 0,
  sent_by          VARCHAR(120) NOT NULL DEFAULT 'admin',
  KEY idx_newsletter_sent (sent_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- PEDIDOS
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS orders (
  id                CHAR(36)      NOT NULL DEFAULT (UUID()) PRIMARY KEY,
  customer_name     VARCHAR(160)  NOT NULL,
  phone             VARCHAR(40)   NOT NULL DEFAULT '',
  items             JSON          NOT NULL DEFAULT (JSON_ARRAY()),
  total             DECIMAL(10,2) NOT NULL DEFAULT 0,
  status            VARCHAR(20)   NOT NULL DEFAULT 'Nuevo',
  status_updated_at DATETIME      NULL,
  created_at        DATETIME      NOT NULL DEFAULT (UTC_TIMESTAMP()),
  -- Pago
  payment_method    VARCHAR(30)   NOT NULL DEFAULT 'whatsapp',
  payment_status    VARCHAR(20)   NOT NULL DEFAULT 'pendiente',
  payment_ref       VARCHAR(255)  NULL,
  payment_url       VARCHAR(1024) NULL,
  payment_detail    JSON          NULL,
  paid_at           DATETIME      NULL,
  KEY idx_orders_created (created_at),
  KEY idx_orders_status (status),
  KEY idx_orders_payment_status (payment_status),
  KEY idx_orders_payment_method (payment_method),
  KEY idx_orders_payment_ref (payment_ref)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- CONFIGURACIÓN Y ADMINISTRACIÓN
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS settings (
  `key`   VARCHAR(64) NOT NULL PRIMARY KEY,
  `value` TEXT        NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cuentas del panel. Sustituye a Supabase Auth.
-- La contraseña se guarda con password_hash() de PHP (bcrypt).
CREATE TABLE IF NOT EXISTS admin_users (
  id            CHAR(36)     NOT NULL DEFAULT (UUID()) PRIMARY KEY,
  email         VARCHAR(320) NOT NULL,
  email_norm    VARCHAR(320) AS (LOWER(TRIM(email))) PERSISTENT,
  password_hash VARCHAR(255) NOT NULL,
  name          VARCHAR(120) NOT NULL DEFAULT '',
  active        TINYINT(1)   NOT NULL DEFAULT 1,
  created_at    DATETIME     NOT NULL DEFAULT (UTC_TIMESTAMP()),
  last_login_at DATETIME     NULL,
  UNIQUE KEY uq_admin_email (email_norm)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- SEMILLA · mismos datos que trae la tienda por código
-- ============================================================

INSERT IGNORE INTO categories (slug, label, sort_order) VALUES
  ('frutas',   'Frutas',   1),
  ('verduras', 'Verduras', 2),
  ('mixes',    'Mixes',    3);

INSERT IGNORE INTO presentations (slug, name, sort_order) VALUES
  ('rodaja',     'Rodaja',     1),
  ('media-lida', 'Media lida', 2),
  ('polvo',      'Polvo',      3);

INSERT IGNORE INTO settings (`key`, `value`) VALUES
  ('shopName',        'Salud & Vida'),
  ('whatsapp',        '5354410057'),
  ('freeShip',        '100'),
  ('email',           'hola@solaria.cu'),
  ('instagram',       '@solaria.seca'),
  ('hours',           'Lun – Vie · 9:00 – 18:00\nSábado · 9:00 – 14:00\nDomingo · el sol descansa'),
  ('heroPromo',       ''),
  ('currencyBase',    'CUP'),
  ('rateCUP',         '250'),
  ('rateEUR',         '0.92'),
  ('newsletter_from', 'solaria024@gmail.com');

-- Productos (las imágenes son el placeholder local; se cambian desde /admin)
INSERT IGNORE INTO products
  (slug, name, category_id, description, origin, rating, reviews, badge, image, images, active, sort_order)
SELECT v.slug, v.name, c.id, v.description, v.origin, v.rating, v.reviews, v.badge,
       'img-placeholder.svg', JSON_ARRAY('img-placeholder.svg'), 1, v.sort_order
FROM (
  SELECT 'mango'   AS slug, 'Mango Ataulfo'   AS name, 'frutas'   AS cat, 'Láminas dulces y chiclosas, sin azúcar añadida. El favorito de la casa.' AS description, 'Nayarit'      AS origin, 4.9 AS rating, 312 AS reviews, 'Más vendido' AS badge, 1 AS sort_order
  UNION ALL
  SELECT 'pina',    'Piña Golden',    'frutas',   'Trozos con acidez brillante, perfectos para snack y repostería.', 'Veracruz',  4.7, 198, NULL, 2
  UNION ALL
  SELECT 'manzana', 'Manzana y Canela','frutas',  'Láminas crujientes espolvoreadas con canela de verdad.',          'Chihuahua', 4.8, 251, NULL, 3
  UNION ALL
  SELECT 'tomate',  'Tomate Seco',    'verduras', 'Mitades intensas para pastas, antipasti y aceites aromatizados.',  'Sinaloa',   4.9, 289, 'Favorito', 4
  UNION ALL
  SELECT 'chile',   'Chile Ancho',    'verduras', 'Secado tradicional para guisos, moles y salsas con cuerpo.',       'Zacatecas', 4.7, 122, NULL, 5
  UNION ALL
  SELECT 'mix',     'Mix Senderista', 'mixes',    'Mango, arándano, almendra y pepita. Energía de montaña.',          'Casa Solaria', 4.9, 341, 'Nuevo', 6
) v
JOIN categories c ON c.slug = v.cat;

-- Backfill: si una base antigua tiene galería pero no foto principal,
-- se toma la primera imagen de la galería.
UPDATE products
   SET image = JSON_UNQUOTE(JSON_EXTRACT(images, '$[0]'))
 WHERE image IS NULL AND JSON_LENGTH(images) > 0;

-- Variantes: solo si la tabla está vacía (para no duplicar al reimportar).
SET @seed_variants = (SELECT COUNT(*) FROM variants);

INSERT INTO variants (product_id, weight, label, price)
SELECT p.id, v.weight, v.label, v.price
FROM (
  SELECT 'mango'   AS product_slug, '50'  AS weight, '50 g'  AS label, 27  AS price
  UNION ALL SELECT 'mango',   '100', '100 g', 45
  UNION ALL SELECT 'mango',   '250', '250 g', 99
  UNION ALL SELECT 'pina',    '50',  '50 g',  25
  UNION ALL SELECT 'pina',    '100', '100 g', 42
  UNION ALL SELECT 'pina',    '250', '250 g', 92
  UNION ALL SELECT 'manzana', '50',  '50 g',  23
  UNION ALL SELECT 'manzana', '100', '100 g', 38
  UNION ALL SELECT 'manzana', '250', '250 g', 84
  UNION ALL SELECT 'tomate',  '50',  '50 g',  33
  UNION ALL SELECT 'tomate',  '100', '100 g', 55
  UNION ALL SELECT 'tomate',  '250', '250 g', 121
  UNION ALL SELECT 'chile',   '50',  '50 g',  24
  UNION ALL SELECT 'chile',   '100', '100 g', 40
  UNION ALL SELECT 'chile',   '250', '250 g', 88
  UNION ALL SELECT 'mix',     '50',  '50 g',  37
  UNION ALL SELECT 'mix',     '100', '100 g', 62
  UNION ALL SELECT 'mix',     '250', '250 g', 136
) v
JOIN products p ON p.slug = v.product_slug
WHERE @seed_variants = 0;
