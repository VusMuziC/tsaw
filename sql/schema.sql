-- tsaw.co.za — reader reviews, orders and dashboard sign-ins.
-- Run once in phpMyAdmin on the site's database (SQL tab). Safe to re-run.
-- This folder is blocked from the web by .htaccess.

CREATE TABLE IF NOT EXISTS reviews (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(80)  NOT NULL,            -- shown on the site
  email         VARCHAR(190) NOT NULL,            -- private: only the author sees it (to reply)
  location      VARCHAR(80)  DEFAULT NULL,        -- optional town or city, shown
  rating        TINYINT UNSIGNED NOT NULL,        -- 1 to 5
  title         VARCHAR(120) DEFAULT NULL,        -- optional headline, shown
  body          TEXT         NOT NULL,            -- the review, shown
  status        ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  ip_hash       CHAR(64)     NOT NULL,            -- salted hash of the IP, only for the daily limit
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  moderated_at  DATETIME     DEFAULT NULL,
  INDEX idx_reviews_status (status, moderated_at),
  INDEX idx_reviews_ip (ip_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Orders placed on the site (the author is emailed each one; the dashboard lists them).
CREATE TABLE IF NOT EXISTS orders (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(100) NOT NULL,
  phone       VARCHAR(30)  NOT NULL,
  email       VARCHAR(190) DEFAULT NULL,
  copies      VARCHAR(10)  NOT NULL,                -- '1', '2', 'more' or 'ebook'
  price       INT          DEFAULT NULL,            -- rand, as shown when ordered; NULL = to confirm
  area        VARCHAR(120) NOT NULL,
  address     VARCHAR(500) DEFAULT NULL,
  notes       VARCHAR(1000) DEFAULT NULL,
  status      ENUM('new','contacted','paid','sent','cancelled') NOT NULL DEFAULT 'new',
  admin_note  VARCHAR(1000) DEFAULT NULL,           -- only seen in the dashboard
  ip_hash     CHAR(64)     NOT NULL,                -- salted hash of the IP, only for the daily limit
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME     DEFAULT NULL,
  INDEX idx_orders_status (status, id),
  INDEX idx_orders_ip (ip_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Dashboard sign-in attempts, to slow down password guessing.
CREATE TABLE IF NOT EXISTS admin_attempts (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  ip_hash     CHAR(64)  NOT NULL,
  ok          TINYINT(1) NOT NULL DEFAULT 0,
  created_at  DATETIME  NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_attempts_ip (ip_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- E-book download links (added later; safe to run again on an existing database).
ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS download_hash    CHAR(64) DEFAULT NULL,   -- sha256 of the emailed link's token
  ADD COLUMN IF NOT EXISTS download_expires DATETIME DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS downloads        INT NOT NULL DEFAULT 0;

-- PayFast online payments (added later; safe to run again on an existing database).
ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS paid_via      VARCHAR(20) DEFAULT NULL,   -- 'payfast' when PayFast confirmed it
  ADD COLUMN IF NOT EXISTS pf_payment_id VARCHAR(64) DEFAULT NULL,   -- PayFast's reference for the payment
  ADD COLUMN IF NOT EXISTS paid_at       DATETIME    DEFAULT NULL;

-- Every PayFast payment notice and what was done with it (shown in the dashboard).
CREATE TABLE IF NOT EXISTS payfast_notices (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  order_id        INT          DEFAULT NULL,
  pf_payment_id   VARCHAR(64)  DEFAULT NULL,
  payment_status  VARCHAR(20)  DEFAULT NULL,
  amount          VARCHAR(20)  DEFAULT NULL,
  result          VARCHAR(255) NOT NULL,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_pfn_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
