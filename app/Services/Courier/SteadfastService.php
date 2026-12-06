<?php

namespace App\Services\Courier;

/**
 * Steadfast Courier merchant API client.
 *
 * Plain HTTPS JSON calls — no SDK — against the merchant API documented at
 * https://documenter.getpostman.com/view/26211192/2sAYJ1mhpk
 * Credentials come from the dashboard settings (Settings → Steadfast Courier).
 */
class SteadfastService
{
    private array $config;

    public function __construct(?array $config = null)
    {
        $this->config = $config ?? steadfast_settings();
    }

    public function isConfigured(): bool
    {
        return !empty($this->config['enabled'])
            && (string)($this->config['api_key'] ?? '') !== ''
            && (string)($this->config['secret_key'] ?? '') !== '';
    }

    /**
     * Book one parcel.
     *
     * @param array<string,mixed> $payload invoice, recipient_name, recipient_phone,
     *        recipient_address and cod_amount are required by the API.
     * @return array{ok: bool, data: array, error: string, http: int}
     */
    public function createOrder(array $payload): array
    {
        return $this->request('POST', '/create_order', $payload);
    }

    /** @return array{ok: bool, data: array, error: string, http: int} */
    public function statusByConsignment(string|int $consignmentId): array
    {
        return $this->request('GET', '/status_by_cid/' . rawurlencode((string)$consignmentId));
    }

    /** @return array{ok: bool, data: array, error: string, http: int} */
    public function statusByInvoice(string $invoice): array
    {
        return $this->request('GET', '/status_by_invoice/' . rawurlencode($invoice));
    }

    /** @return array{ok: bool, data: array, error: string, http: int} */
    public function balance(): array
    {
        return $this->request('GET', '/get_balance');
    }

    /**
     * @return array{ok: bool, data: array, error: string, http: int}
     */
    private function request(string $method, string $path, ?array $body = null): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'data' => [], 'error' => 'not_configured', 'http' => 0];
        }
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'data' => [], 'error' => 'curl_missing', 'http' => 0];
        }

        $base = rtrim((string)($this->config['base_url'] ?? 'https://portal.packzy.com/api/v1'), '/');
        $url = $base . '/' . ltrim($path, '/');

        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 25,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json',
                'Content-Type: application/json',
                'Api-Key: ' . (string)$this->config['api_key'],
                'Secret-Key: ' . (string)$this->config['secret_key'],
            ],
            CURLOPT_USERAGENT      => 'MethoFresh/1.0 steadfast',
        ];

        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        // Some hosts ship no CA bundle, which makes every HTTPS call fail with
        // "unable to get local issuer certificate".
        $ca = checkout_city_ca_bundle();
        if ($ca !== '') {
            $opts[CURLOPT_CAINFO] = $ca;
        }

        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = (string)curl_error($ch);
        // No curl_close(): deprecated in PHP 8.5 and a no-op since 8.0.

        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            $data = [];
        }

        if (!is_string($raw) || $curlError !== '') {
            return [
                'ok'    => false,
                'data'  => $data,
                'error' => $curlError !== '' ? $curlError : 'network_error',
                'http'  => $http,
            ];
        }

        $apiStatus = isset($data['status']) && is_numeric($data['status']) ? (int)$data['status'] : 0;
        $ok = $http >= 200 && $http < 300
            && ($apiStatus === 0 || $apiStatus < 400)
            && empty($data['errors']);

        return [
            'ok'    => $ok,
            'data'  => $data,
            'error' => $ok ? '' : $this->errorMessage($data, $http),
            'http'  => $http,
        ];
    }

    private function errorMessage(array $data, int $http): string
    {
        foreach (['message', 'error'] as $key) {
            if (!empty($data[$key]) && is_string($data[$key])) {
                return trim($data[$key]);
            }
        }

        if (!empty($data['errors']) && is_array($data['errors'])) {
            $parts = [];
            foreach ($data['errors'] as $messages) {
                $parts[] = is_array($messages)
                    ? implode(' ', array_map('strval', $messages))
                    : (string)$messages;
            }
            $parts = array_filter(array_map('trim', $parts));
            if ($parts !== []) {
                return implode(' ', $parts);
            }
        }

        return 'HTTP ' . $http;
    }
}
