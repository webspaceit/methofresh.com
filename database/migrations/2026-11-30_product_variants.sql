-- ---------------------------------------------------------------------------
-- Migration: multiple sizes (weights) and prices per product
-- Date: 2026-11-30
--
-- Each row is one size of a product, with its own weight and price, e.g.
--   250 g  ৳120
--   500 g  ৳220
--   1 kg   ৳400
-- A product with no rows keeps selling at wsit_products.price / weight.
--
-- Idempotent — safe to run more than once.
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS wsit_product_variants (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id  INT UNSIGNED NOT NULL,
    -- Optional human labels. When empty the size is shown from its weight
    -- ("500 g" / "৫০০ গ্রাম").
    label_en    VARCHAR(60)  DEFAULT NULL,
    label_bn    VARCHAR(80)  DEFAULT NULL,
    weight      DECIMAL(8,3) NOT NULL DEFAULT 0.000,
    price       DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    sale_price  DECIMAL(10,2) DEFAULT NULL,
    sort_order  INT NOT NULL DEFAULT 0,
    active      TINYINT(1) NOT NULL DEFAULT 1,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_variants_product
      FOREIGN KEY (product_id) REFERENCES wsit_products(id) ON DELETE CASCADE,
    INDEX idx_variants_product (product_id, active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
