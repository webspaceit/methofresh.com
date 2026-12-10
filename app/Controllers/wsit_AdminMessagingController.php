<?php

namespace App\Controllers;

use App\Core\wsit_Controller;
use App\Core\wsit_Request;
use App\Models\wsit_Conversation;
use App\Models\wsit_MessageLog;
use App\Models\wsit_Setting;
use App\Services\Messaging\MessagingConfig;
use App\Services\Messaging\MessengerService;
use App\Services\Messaging\WhatsAppService;

/**
 * Dashboard pages for the WhatsApp + Messenger automation system:
 * credentials, webhook URLs, test send, message log and conversations.
 */
class wsit_AdminMessagingController extends wsit_Controller
{
    private wsit_Setting $settingModel;
    private wsit_MessageLog $logModel;
    private wsit_Conversation $conversationModel;

    public function __construct()
    {
        parent::__construct();
        $this->settingModel      = new wsit_Setting();
        $this->logModel          = new wsit_MessageLog();
        $this->conversationModel = new wsit_Conversation();
    }

    protected function before(): void
    {
        $this->requireAdmin();
    }

    public function index(): string
    {
        $config = new MessagingConfig();
        $base   = rtrim((string)config('app.base_url', ''), '/');

        return $this->view('admin/wsit_messaging', [
            'pageTitle'      => trans('admin_messaging') . ' | ' . trans('admin'),
            'values'         => $config->all(),
            'stats'          => $this->logModel->stats(),
            'conversationStats' => $this->conversationModel->countByStatus(),
            'waWebhookUrl'   => $base . '/api/whatsapp/webhook',
            'fbWebhookUrl'   => $base . '/api/messenger/webhook',
            'msgDefaults'    => MessagingConfig::chatbotDefaults(),
            'waReady'        => $config->whatsAppReady(),
            'fbReady'        => $config->messengerReady(),
        ], 'wsit_admin_material');
    }

    public function save(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/messaging');
        }

        $defaults = (new MessagingConfig())->all();
        $keys = array_keys($defaults);

        foreach ($keys as $key) {
            if ($key === 'enabled') {
                $value = $request->input('enabled') === '1' ? '1' : '0';
            } elseif ($key === 'api_version') {
                $value = trim((string)$request->input($key, 'v21.0'));
                if (!preg_match('/^v\d+\.\d+$/', $value)) {
                    $value = 'v21.0';
                }
            } elseif ($key === 'wa_template_lang') {
                $value = (string)$request->input($key, 'bn');
                if (!in_array($value, ['bn', 'en', 'en_US'], true)) {
                    $value = 'bn';
                }
            } elseif ($key === 'admin_alert_phone') {
                $value = WhatsAppService::normalizePhone((string)$request->input($key, ''));
            } else {
                $value = trim((string)$request->input($key, ''));
            }

            $this->settingModel->set('messaging_' . $key, $value);
        }

        MessagingConfig::flush();
        $this->flash('success', trans('admin_settings_saved'));
        $this->redirect('/mf-dashboard/messaging');
    }

    public function test(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/messaging');
        }

        $channel   = $request->input('channel') === 'messenger' ? 'messenger' : 'whatsapp';
        $recipient = trim((string)$request->input('recipient', ''));
        $config    = new MessagingConfig();

        if ($channel === 'whatsapp') {
            if (!$config->whatsAppReady()) {
                $this->flash('error', trans('admin_messaging_not_configured'));
                $this->redirect('/mf-dashboard/messaging');
            }
            $result = (new WhatsAppService($config))->sendText(
                $recipient,
                '✅ ' . app_name() . ' — এটি একটি টেস্ট মেসেজ। আপনার WhatsApp ইন্টিগ্রেশন কাজ করছে।'
            );
            $this->logModel->logOutbound(
                'whatsapp',
                WhatsAppService::normalizePhone($recipient) ?: $recipient,
                $result['message_id'],
                ['text' => 'test message', 'response' => $result['response']],
                $result['ok'],
                $result['error'],
                null,
                'test'
            );
        } else {
            if (!$config->messengerReady()) {
                $this->flash('error', trans('admin_messaging_not_configured'));
                $this->redirect('/mf-dashboard/messaging');
            }
            $result = (new MessengerService($config))->sendText(
                $recipient,
                '✅ ' . app_name() . ' — Messenger integration test message.'
            );
            $this->logModel->logOutbound(
                'messenger',
                $recipient,
                $result['message_id'],
                ['text' => 'test message', 'response' => $result['response']],
                $result['ok'],
                $result['error'],
                null,
                'test'
            );
        }

        if ($result['ok']) {
            $this->flash('success', trans('admin_messaging_test_ok'));
        } else {
            $this->flash('error', trans('admin_messaging_test_failed') . ' ' . (string)$result['error']);
        }

        $this->redirect('/mf-dashboard/messaging');
    }

    public function logs(wsit_Request $request): string
    {
        $filters = [
            'channel'   => (string)$request->query('channel', ''),
            'direction' => (string)$request->query('direction', ''),
            'status'    => (string)$request->query('status', ''),
            'q'         => trim((string)$request->query('q', '')),
        ];

        $perPage = 30;
        $page    = max(1, (int)$request->query('page', 1));
        $total   = $this->logModel->countAll($filters);

        return $this->view('admin/wsit_message_logs', [
            'pageTitle' => trans('admin_message_logs') . ' | ' . trans('admin'),
            'logs'      => $this->logModel->all($filters, $perPage, ($page - 1) * $perPage),
            'total'     => $total,
            'filters'   => $filters,
            'page'      => $page,
            'perPage'   => $perPage,
            'stats'     => $this->logModel->stats(),
        ], 'wsit_admin_material');
    }

    public function clearLogs(wsit_Request $request): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/message-logs');
        }

        if ($request->input('mode') === 'all') {
            $deleted = $this->logModel->clearAll();
        } else {
            $deleted = $this->logModel->deleteOlderThan(30);
        }

        $this->flash('success', trans('admin_messaging_logs_cleared') . ' (' . $deleted . ')');
        $this->redirect('/mf-dashboard/message-logs');
    }

    public function conversations(wsit_Request $request): string
    {
        $status  = (string)$request->query('status', '');
        $perPage = 30;
        $page    = max(1, (int)$request->query('page', 1));
        $total   = $this->conversationModel->countAll($status);

        return $this->view('admin/wsit_conversations', [
            'pageTitle'    => trans('admin_conversations') . ' | ' . trans('admin'),
            'conversations' => $this->conversationModel->all($status, $perPage, ($page - 1) * $perPage),
            'total'        => $total,
            'statusFilter' => $status,
            'page'         => $page,
            'perPage'      => $perPage,
            'counts'       => $this->conversationModel->countByStatus(),
        ], 'wsit_admin_material');
    }

    public function updateConversationStatus(wsit_Request $request, int $id): void
    {
        if (!verify_csrf($request->input('_token'))) {
            $this->flash('error', trans('validate_token'));
            $this->redirect('/mf-dashboard/conversations');
        }

        $status = (string)$request->input('status', '');
        if (in_array($status, ['open', 'human', 'closed'], true)) {
            $this->conversationModel->setStatus($id, $status);
            $this->flash('success', trans('admin_updated'));
        }

        $this->redirect('/mf-dashboard/conversations');
    }

    /**
     * Read-only health check for the live host: is the code current, can PHP
     * reach Meta over TLS, and are the Facebook credentials present?
     * Served as JSON at /mf-dashboard/messaging/diagnostics.
     */
    public function diagnostics(): void
    {
        $config = new MessagingConfig();

        $bundlePath = \App\Services\Messaging\HttpTls::caBundle();
        $report = [
            'code' => [
                'HttpTls_loaded'   => class_exists(\App\Services\Messaging\HttpTls::class),
                'MessengerService' => class_exists(MessengerService::class),
            ],
            'tls' => [
                'openssl.cafile' => (string)ini_get('openssl.cafile'),
                'curl.cainfo'    => (string)ini_get('curl.cainfo'),
                'bundle_path'    => $bundlePath,
                'bundle_exists'  => $bundlePath !== null && is_readable($bundlePath),
                'curl_version'   => (string)curl_version()['version'],
                'openssl'        => (string)curl_version()['ssl_version'],
            ],
            'meta_reachability' => null,
            'messenger' => [
                'ready'           => $config->messengerReady(),
                'webhook_ready'   => $config->messengerWebhookReady(),
                'has_page_token'  => $config->get('fb_page_access_token') !== '',
                'has_app_secret'  => $config->get('fb_app_secret') !== '',
                'has_verify_token'=> $config->get('fb_verify_token') !== '',
                'enabled'         => $config->get('enabled'),
                'api_version'     => $config->apiVersion(),
            ],
            'whatsapp' => [
                'ready'  => $config->whatsAppReady(),
            ],
        ];

        // Call Meta with whatever token is configured. A TLS problem shows up
        // here as a curl error; a bad token shows up as a Meta auth message.
        $token = (string)$config->get('fb_page_access_token');
        $ch = curl_init('https://graph.facebook.com/' . $config->apiVersion() . '/me?access_token=' . rawurlencode($token));
        curl_setopt_array($ch, \App\Services\Messaging\HttpTls::apply([
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT        => 15,
        ]));
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        $json = json_decode((string)$body, true);

        $report['meta_reachability'] = [
            'http_status' => $code,
            'curl_error'  => $err,
            'verdict'     => $err !== ''
                ? \App\Services\Messaging\HttpTls::describeFailure($err)
                : (isset($json['error']['message'])
                    ? 'TLS OK - Meta said: ' . $json['error']['message']
                    : 'TLS OK - token valid, page: ' . (string)($json['name'] ?? 'unknown')),
        ];

        // Most recent failures, so the live log history is visible here too.
        $report['recent_failures'] = array_map(
            static fn (array $row): array => [
                'at'      => (string)($row['created_at'] ?? ''),
                'channel' => (string)($row['channel'] ?? ''),
                'error'   => (string)($row['error'] ?? ''),
            ],
            $this->logModel->all(['status' => 'failed'], 5, 0)
        );

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
}
