CREATE TABLE IF NOT EXISTS wsit_wa_contacts (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name           VARCHAR(160) NOT NULL DEFAULT '',
    phone          VARCHAR(30) NOT NULL,
    opted_in       TINYINT(1) NOT NULL DEFAULT 0,
    consent_source VARCHAR(190) DEFAULT NULL,
    consented_at   DATETIME DEFAULT NULL,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_wa_contacts_phone (phone),
    INDEX idx_wa_contacts_opted_in (opted_in, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wsit_wa_campaigns (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(120) NOT NULL,
    template_name VARCHAR(60) NOT NULL,
    language      VARCHAR(10) NOT NULL DEFAULT 'bn',
    param_1       VARCHAR(1024) DEFAULT NULL,
    param_2       VARCHAR(1024) DEFAULT NULL,
    status        VARCHAR(30) NOT NULL DEFAULT 'draft',
    started_at    DATETIME DEFAULT NULL,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_wa_campaigns_status_created (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wsit_wa_campaign_recipients (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    campaign_id INT UNSIGNED NOT NULL,
    contact_id  INT UNSIGNED NOT NULL,
    status      VARCHAR(20) NOT NULL DEFAULT 'pending',
    message_id  VARCHAR(120) DEFAULT NULL,
    error       TEXT DEFAULT NULL,
    sent_at     DATETIME DEFAULT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_wa_campaign_recipients_campaign FOREIGN KEY (campaign_id) REFERENCES wsit_wa_campaigns(id) ON DELETE CASCADE,
    CONSTRAINT fk_wa_campaign_recipients_contact FOREIGN KEY (contact_id) REFERENCES wsit_wa_contacts(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_wa_campaign_contact (campaign_id, contact_id),
    INDEX idx_wa_campaign_recipients_pending (campaign_id, status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
