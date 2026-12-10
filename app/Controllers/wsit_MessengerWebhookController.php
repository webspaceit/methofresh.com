<?php

namespace App\Controllers;

use App\Core\wsit_Controller;
use App\Core\wsit_Request;
use App\Models\wsit_Conversation;
use App\Models\wsit_MessageLog;
use App\Services\Messaging\IncomingMessageHandler;
use App\Services\Messaging\MessagingConfig;

/**
 * Facebook Messenger Platform webhook.
 *
 * GET  /api/messenger/webhook — challenge verification
 * POST /api/messenger/webhook — messaging + delivery events (HMAC verified)
 */
class wsit_MessengerWebhookController extends wsit_Controller
{
    public function verify(wsit_Request $request): void
    {
        $config = new MessagingConfig();
        $mode   = (string)$request->query('hub_mode', '');
        $token  = (string)$request->query('hub_verify_token', '');
        $challenge = (string)$request->query('hub_challenge', '');

        $expected = $config->get('fb_verify_token');

        if ($mode === 'subscribe' && $expected !== '' && hash_equals($expected, $token)) {
            http_response_code(200);
            header('Content-Type: text/plain; charset=utf-8');
            echo $challenge;
            exit;
        }

        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'verification failed';
        exit;
    }

    public function handle(wsit_Request $request): void
    {
        $config = new MessagingConfig();
        $secret = $config->get('fb_app_secret');

        if ($secret === '') {
            $this->json(['status' => 'error', 'message' => 'webhook not configured'], 503);
        }

        $raw = (string)file_get_contents('php://input');
        $signature = (string)($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '');

        if (!$this->validSignature($raw, $signature, $secret)) {
            $this->json(['status' => 'error', 'message' => 'invalid signature'], 403);
        }

        $payload = json_decode($raw, true);
        if (!is_array($payload)) {
            $this->json(['status' => 'error', 'message' => 'invalid payload'], 400);
        }

        try {
            (new IncomingMessageHandler($config))->handleMessenger($payload);
        } catch (\Throwable $e) {
            error_log('Messenger webhook error: ' . $e->getMessage());
            $this->json(['status' => 'error', 'message' => 'processing failed'], 500);
        }

        $this->json(['status' => 'ok']);
    }

    /**
     * POST /api/messenger/data-deletion — Meta data-deletion callback.
     * Deletes the Messenger thread and message records for the PSID inside the
     * signed request, then answers with a status URL and confirmation code.
     */
    public function dataDeletion(wsit_Request $request): void
    {
        $config = new MessagingConfig();
        $secret = $config->get('fb_app_secret');

        if ($secret === '') {
            $this->json(['status' => 'error', 'message' => 'webhook not configured'], 503);
        }

        $payload = $this->parseSignedRequest((string)$request->input('signed_request', ''), $secret);
        if ($payload === null) {
            $this->json(['status' => 'error', 'message' => 'invalid signature'], 403);
        }

        $psid = (string)($payload['user_id'] ?? '');
        if ($psid !== '') {
            try {
                (new wsit_Conversation())->deleteByPsid($psid);
                (new wsit_MessageLog())->deleteByRecipient('messenger', $psid);
            } catch (\Throwable $e) {
                error_log('Messenger data deletion error: ' . $e->getMessage());
                $this->json(['status' => 'error', 'message' => 'processing failed'], 500);
            }
        }

        $code = 'MF-DEL-' . strtoupper(bin2hex(random_bytes(4)));
        $base = rtrim((string)config('app.base_url', ''), '/');

        $this->json([
            'url'               => $base . '/api/messenger/data-deletion?code=' . rawurlencode($code),
            'confirmation_code' => $code,
        ]);
    }

    /**
     * GET /api/messenger/data-deletion?code=... — public status page that the
     * callback URL above points to.
     */
    public function deletionStatus(wsit_Request $request): void
    {
        $code = strtoupper((string)$request->query('code', ''));
        $code = (string)preg_replace('/[^A-Z0-9-]/', '', $code);
        if ($code === '') {
            $code = 'UNKNOWN';
        }

        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>Data deletion | ' . e(app_name()) . '</title></head>'
            . '<body style="font-family:system-ui,sans-serif;max-width:640px;margin:64px auto;padding:0 20px;line-height:1.6;color:#1b2b22">'
            . '<h1>Data deletion request</h1>'
            . '<p>Request code: <strong>' . e($code) . '</strong></p>'
            . '<p>We deleted the Messenger conversation and message records for your account.</p>'
            . '<p>For other questions, contact ' . e(app_name()) . ' from the contact page.</p>'
            . '</body></html>';
        exit;
    }

    private function parseSignedRequest(string $signed, string $secret): ?array
    {
        $parts = explode('.', $signed, 2);
        if (count($parts) !== 2) {
            return null;
        }

        [$encodedSig, $encodedPayload] = $parts;
        $sig = $this->base64UrlDecode($encodedSig);
        $raw = $this->base64UrlDecode($encodedPayload);
        if ($sig === null || $raw === null) {
            return null;
        }

        $expected = hash_hmac('sha256', $encodedPayload, $secret, true);
        if (!hash_equals($expected, $sig)) {
            return null;
        }

        $data = json_decode($raw, true);
        return is_array($data) ? $data : null;
    }

    private function base64UrlDecode(string $value): ?string
    {
        $value = strtr($value, '-_', '+/');
        $pad = strlen($value) % 4;
        if ($pad > 0) {
            $value .= str_repeat('=', 4 - $pad);
        }
        $decoded = base64_decode($value, true);
        return $decoded === false ? null : $decoded;
    }

    private function validSignature(string $raw, string $header, string $secret): bool
    {
        if ($raw === '' || $header === '' || !str_starts_with($header, 'sha256=')) {
            return false;
        }

        $provided = substr($header, 7);
        $expected = hash_hmac('sha256', $raw, $secret);

        return hash_equals($expected, $provided);
    }
}
