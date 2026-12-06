-- ---------------------------------------------------------------------------
-- Migration: Steadfast courier parcels booked from the dashboard
-- Date: 2026-12-06
--
-- One order can carry one Steadfast parcel. The ids and status are copied from
-- the merchant API response so the order page can show them without another
-- call; steadfast_status is refreshed on demand.
-- ---------------------------------------------------------------------------

ALTER TABLE wsit_orders
    ADD COLUMN steadfast_consignment_id BIGINT UNSIGNED DEFAULT NULL,
    ADD COLUMN steadfast_tracking_code VARCHAR(40) DEFAULT NULL,
    ADD COLUMN steadfast_status VARCHAR(50) DEFAULT NULL,
    ADD COLUMN steadfast_sent_at DATETIME DEFAULT NULL;
