<?php

namespace App\Models;

use App\Core\wsit_Model;

class wsit_WhatsAppCampaign extends wsit_Model
{
    protected string $table = 'wa_campaigns';
    private string $contactsTable;
    private string $recipientsTable;

    public function __construct()
    {
        parent::__construct();
        $this->contactsTable = table('wa_contacts');
        $this->recipientsTable = table('wa_campaign_recipients');
    }

    public function contacts(int $limit = 100): array
    {
        return $this->fetchAll("SELECT * FROM {$this->contactsTable} ORDER BY id DESC LIMIT " . max(1, min(500, $limit)));
    }

    public function contactCount(): int
    {
        return (int)$this->fetchColumn("SELECT COUNT(*) FROM {$this->contactsTable}");
    }

    public function optedInCount(): int
    {
        return (int)$this->fetchColumn("SELECT COUNT(*) FROM {$this->contactsTable} WHERE opted_in = 1");
    }

    public function saveContact(string $name, string $phone, bool $optedIn, string $source, ?string $consentedAt = null): void
    {
        $this->query(
            "INSERT INTO {$this->contactsTable} (name, phone, opted_in, consent_source, consented_at)
             VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE name = IF(VALUES(name) = '', name, VALUES(name)),
             opted_in = VALUES(opted_in), consent_source = VALUES(consent_source), consented_at = VALUES(consented_at)",
            [$name, $phone, $optedIn ? 1 : 0, $optedIn ? $source : null, $optedIn ? ($consentedAt ?? date('Y-m-d H:i:s')) : null]
        );
        if (!$optedIn) {
            $this->query(
                "UPDATE {$this->recipientsTable} r INNER JOIN {$this->contactsTable} c ON c.id = r.contact_id
                 SET r.status = 'skipped', r.error = 'Contact opted out' WHERE c.phone = ? AND r.status = 'pending'",
                [$phone]
            );
        }
    }

    public function campaigns(int $limit = 30): array
    {
        return $this->fetchAll(
            "SELECT c.*, COUNT(r.id) AS recipient_count,
                    SUM(r.status = 'sent') AS sent_count, SUM(r.status = 'failed') AS failed_count,
                    SUM(r.status = 'pending') AS pending_count
             FROM {$this->table} c LEFT JOIN {$this->recipientsTable} r ON r.campaign_id = c.id
             GROUP BY c.id ORDER BY c.id DESC LIMIT " . max(1, min(100, $limit))
        );
    }

    public function createCampaign(string $name, string $template, string $language, string $param1, string $param2): int
    {
        return (int)$this->insertRecord($this->table, [
            'name' => $name,
            'template_name' => $template,
            'language' => $language,
            'param_1' => $param1 !== '' ? $param1 : null,
            'param_2' => $param2 !== '' ? $param2 : null,
            'status' => 'draft',
        ]);
    }

    public function findCampaign(int $id): ?array
    {
        return $this->fetch("SELECT * FROM {$this->table} WHERE id = ?", [$id]);
    }

    public function startCampaign(int $id): bool
    {
        $campaign = $this->findCampaign($id);
        if (!$campaign || $campaign['status'] !== 'draft') {
            return false;
        }
        $this->query(
            "INSERT IGNORE INTO {$this->recipientsTable} (campaign_id, contact_id, status)
             SELECT ?, id, 'pending' FROM {$this->contactsTable} WHERE opted_in = 1",
            [$id]
        );
        $this->query("UPDATE {$this->table} SET status = 'sending', started_at = NOW() WHERE id = ?", [$id]);
        return true;
    }

    public function pendingRecipients(int $campaignId, int $limit = 25): array
    {
        return $this->fetchAll(
            "SELECT r.id AS recipient_id, c.name, c.phone FROM {$this->recipientsTable} r
             INNER JOIN {$this->contactsTable} c ON c.id = r.contact_id
             WHERE r.campaign_id = ? AND r.status = 'pending' AND c.opted_in = 1 ORDER BY r.id LIMIT " . max(1, min(5, $limit)),
            [$campaignId]
        );
    }

    public function updateRecipient(int $id, bool $ok, ?string $messageId, ?string $error): void
    {
        $this->query(
            "UPDATE {$this->recipientsTable} SET status = ?, message_id = ?, error = ?, sent_at = ? WHERE id = ?",
            [$ok ? 'sent' : 'failed', $messageId, $error, $ok ? date('Y-m-d H:i:s') : null, $id]
        );
    }

    public function updateCampaignStatus(int $id, string $status): void
    {
        $this->query("UPDATE {$this->table} SET status = ? WHERE id = ?", [$status, $id]);
    }
}
