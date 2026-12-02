-- tsaw.co.za — reader reviews.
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
