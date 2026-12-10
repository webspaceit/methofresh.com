CREATE TABLE IF NOT EXISTS wsit_product_images (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id  INT UNSIGNED NOT NULL,
    image       VARCHAR(255) NOT NULL,
    sort_order  INT NOT NULL DEFAULT 0,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_product_images_product
      FOREIGN KEY (product_id) REFERENCES wsit_products(id) ON DELETE CASCADE,
    INDEX idx_product_images_product_order (product_id, sort_order, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE wsit_products
    ADD COLUMN IF NOT EXISTS gallery_interval INT UNSIGNED NOT NULL DEFAULT 5 AFTER image,
    ADD COLUMN IF NOT EXISTS gallery_effect ENUM('slide', 'fade') NOT NULL DEFAULT 'slide' AFTER gallery_interval;
