-- ---------------------------------------------------------------------------
-- Migration: "show in bottom bar" flag for pages
-- Date: 2026-12-04
--
-- The bottom (copyright) bar links are pages from Dashboard → Pages. Every
-- active page used to be listed there, so a page could not be published
-- without also appearing in that bar. show_in_footer_bar lets the admin choose
-- the pages that show beside About Us / Contact Us.
--
-- Existing pages get 1, so the bar keeps exactly the links it has today.
--
-- Idempotent — safe to run more than once.
-- ---------------------------------------------------------------------------

SET @col := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'wsit_pages'
      AND COLUMN_NAME  = 'show_in_footer_bar'
);

SET @sql := IF(@col = 0,
    'ALTER TABLE wsit_pages
        ADD COLUMN show_in_footer_bar TINYINT(1) NOT NULL DEFAULT 1 AFTER active',
    'DO 0');

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

UPDATE wsit_pages SET show_in_footer_bar = 1 WHERE show_in_footer_bar IS NULL;
