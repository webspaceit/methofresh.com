<?php

namespace App\Controllers;

use App\Core\wsit_Controller;
use App\Core\wsit_Request;
use App\Models\wsit_WhatsAppCampaign;
use App\Models\wsit_MessageLog;
use App\Services\Messaging\MessagingConfig;
use App\Services\Messaging\WhatsAppService;

class wsit_AdminWhatsAppCampaignController extends wsit_Controller
{
    private wsit_WhatsAppCampaign $model;

    public function __construct()
    {
        parent::__construct();
        $this->model = new wsit_WhatsAppCampaign();
    }

    protected function before(): void
    {
        $this->requireAdmin();
    }

    public function index(): string
    {
        return $this->view('admin/wsit_wa_campaigns', [
            'pageTitle' => 'WhatsApp Campaigns | ' . trans('admin'),
            'contacts' => $this->model->contacts(),
            'contactCount' => $this->model->contactCount(),
            'optedInCount' => $this->model->optedInCount(),
            'campaigns' => $this->model->campaigns(),
            'waReady' => (new MessagingConfig())->whatsAppReady(),
        ], 'wsit_admin_material');
    }

    public function addContact(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/whatsapp-campaigns');
        }
        $name = trim((string)$request->input('name', ''));
        $phone = WhatsAppService::normalizePhone((string)$request->input('phone', ''));
        $source = trim((string)$request->input('consent_source', ''));
        if ($name === '' || $phone === '' || $request->input('opted_in') !== '1' || $source === '') {
            $this->flash('error', 'Add a name, valid phone, opt-in confirmation, and consent source.');
            $this->redirect('/mf-dashboard/whatsapp-campaigns');
        }
        $this->model->saveContact($name, $phone, true, $source);
        $this->flash('success', 'Opted-in contact saved.');
        $this->redirect('/mf-dashboard/whatsapp-campaigns');
    }

    public function import(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/whatsapp-campaigns');
        }
        $file = $request->file('csv');
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || (int)($file['size'] ?? 0) > 5 * 1024 * 1024) {
            $this->flash('error', 'Choose a CSV file smaller than 5 MB.');
            $this->redirect('/mf-dashboard/whatsapp-campaigns');
        }
        $handle = fopen((string)$file['tmp_name'], 'rb');
        if (!$handle) {
            $this->flash('error', 'The CSV file could not be read.');
            $this->redirect('/mf-dashboard/whatsapp-campaigns');
        }
        $header = fgetcsv($handle);
        $header = is_array($header) ? array_map(static fn($v) => strtolower(trim((string)$v)), $header) : [];
        $nameCol = array_search('name', $header, true);
        $phoneCol = array_search('phone', $header, true);
        $consentCol = array_search('opt_in', $header, true);
        $sourceCol = array_search('consent_source', $header, true);
        $dateCol = array_search('consented_at', $header, true);
        if ($nameCol === false || $phoneCol === false || $consentCol === false || $sourceCol === false || $dateCol === false) {
            fclose($handle);
            $this->flash('error', 'CSV needs name, phone, opt_in, consent_source, and consented_at columns.');
            $this->redirect('/mf-dashboard/whatsapp-campaigns');
        }
        $saved = 0;
        $optedOut = 0;
        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) !== count($header)) continue;
            $optIn = in_array(strtolower(trim((string)$row[$consentCol])), ['1', 'yes', 'true', 'opted_in'], true);
            $optOut = in_array(strtolower(trim((string)$row[$consentCol])), ['0', 'no', 'false', 'opted_out'], true);
            if (!$optIn && !$optOut) continue;
            $name = trim((string)$row[$nameCol]);
            $phone = WhatsAppService::normalizePhone((string)$row[$phoneCol]);
            $source = trim((string)$row[$sourceCol]);
            $consentDate = trim((string)$row[$dateCol]);
            $validDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $consentDate) === 1
                && checkdate((int)substr($consentDate, 5, 2), (int)substr($consentDate, 8, 2), (int)substr($consentDate, 0, 4));
            if ($phone === '' || ($optIn && ($name === '' || $source === '' || !$validDate))) continue;
            $this->model->saveContact($name, $phone, $optIn, $source, $validDate ? $consentDate . ' 00:00:00' : null);
            $optIn ? $saved++ : $optedOut++;
        }
        fclose($handle);
        $this->flash('success', $saved . ' opted-in contact(s) imported; ' . $optedOut . ' opt-out(s) applied.');
        $this->redirect('/mf-dashboard/whatsapp-campaigns');
    }

    public function create(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/whatsapp-campaigns');
        }
        $name = trim((string)$request->input('name', ''));
        $template = trim((string)$request->input('template_name', ''));
        $language = (string)$request->input('language', 'bn');
        if ($name === '' || !preg_match('/^[a-zA-Z0-9_]{1,60}$/', $template) || !in_array($language, ['bn', 'en', 'en_US'], true)) {
            $this->flash('error', 'Enter a campaign name, a valid approved Meta template name, and language.');
            $this->redirect('/mf-dashboard/whatsapp-campaigns');
        }
        $id = $this->model->createCampaign($name, $template, $language,
            trim((string)$request->input('param_1', '')), trim((string)$request->input('param_2', '')));
        $this->flash('success', 'Campaign draft created.');
        $this->redirect('/mf-dashboard/whatsapp-campaigns');
    }

    public function sendBatch(wsit_Request $request, int $id): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/whatsapp-campaigns');
        }
        $config = new MessagingConfig();
        $campaign = $this->model->findCampaign($id);
        if (!$config->whatsAppReady() || !$campaign || !in_array($campaign['status'], ['draft', 'sending'], true)) {
            $this->flash('error', 'WhatsApp is not configured or this campaign cannot be sent.');
            $this->redirect('/mf-dashboard/whatsapp-campaigns');
        }
        if ($campaign['status'] === 'draft') $this->model->startCampaign($id);
        $pending = $this->model->pendingRecipients($id, 25);
        if (!$pending) {
            $this->model->updateCampaignStatus($id, 'completed');
            $this->flash('success', 'Campaign has no remaining opted-in recipients.');
            $this->redirect('/mf-dashboard/whatsapp-campaigns');
        }

        $components = [];
        $parameters = [];
        $param1 = (string)($campaign['param_1'] ?? '');
        $param2 = (string)($campaign['param_2'] ?? '');
        $parameterCount = $param2 !== '' ? 2 : ($param1 !== '' ? 1 : 0);
        if ($parameterCount > 0) {
            $parameters[] = ['type' => 'text', 'text' => mb_substr($param1, 0, 1024)];
        }
        if ($parameterCount > 1) {
            $parameters[] = ['type' => 'text', 'text' => mb_substr($param2, 0, 1024)];
        }
        if ($parameters) $components[] = ['type' => 'body', 'parameters' => $parameters];
        $service = new WhatsAppService($config);
        $log = new wsit_MessageLog();
        $sent = 0;
        $failed = 0;
        foreach ($pending as $recipient) {
            $result = $service->sendTemplate((string)$recipient['phone'], (string)$campaign['template_name'], (string)$campaign['language'], $components);
            $this->model->updateRecipient((int)$recipient['recipient_id'], $result['ok'], $result['message_id'], $result['error']);
            $log->logOutbound('whatsapp', (string)$recipient['phone'], $result['message_id'],
                ['campaign_id' => $id, 'template' => $campaign['template_name'], 'response' => $result['response']],
                $result['ok'], $result['error'], null, (string)$campaign['template_name']);
            $result['ok'] ? $sent++ : $failed++;
        }
        $remaining = $this->model->pendingRecipients($id, 1) !== [];
        if (!$remaining) $this->model->updateCampaignStatus($id, $failed > 0 ? 'finished_with_errors' : 'completed');
        $this->flash($remaining ? 'success' : ($failed ? 'error' : 'success'),
            $sent . ' sent, ' . $failed . ' failed in this batch.' . ($remaining ? ' Run the next batch to continue.' : ' Campaign finished.'));
        $this->redirect('/mf-dashboard/whatsapp-campaigns');
    }
}
