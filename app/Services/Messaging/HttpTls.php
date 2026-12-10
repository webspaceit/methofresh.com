<?php

namespace App\Services\Messaging;

/**
 * Shared cURL options for every outbound Meta Graph API call.
 *
 * PHP's curl extension only trusts a CA store when openssl.cafile/curl.cainfo
 * point at one. On many shared hosts (and a default WAMP install) they are
 * empty, so every HTTPS request fails with "unable to get local issuer
 * certificate" before it ever reaches Meta — which is what made the bot look
 * "not working" while the webhook itself was fine.
 *
 * Resolution order for the CA bundle:
 *   1. MF_CA_BUNDLE / CURL_CA_BUNDLE env vars
 *   2. openssl.cafile / curl.cainfo php.ini settings
 *   3. <project>/storage/certs/cacert.pem (shipped with the app)
 *
 * TLS verification is never disabled: a missing bundle surfaces as a clear
 * error so the deploy can be fixed instead of silently trusting everything.
 */
final class HttpTls
{
    public static function caBundle(): ?string
    {
        foreach (['MF_CA_BUNDLE', 'CURL_CA_BUNDLE'] as $env) {
            $path = getenv($env);
            if (is_string($path) && $path !== '' && is_file($path)) {
                return $path;
            }
        }

        foreach (['openssl.cafile', 'curl.cainfo'] as $ini) {
            $path = (string)ini_get($ini);
            if ($path !== '' && is_file($path)) {
                return $path;
            }
        }

        $bundled = rtrim(base_path(), '/\\') . DIRECTORY_SEPARATOR . 'storage'
            . DIRECTORY_SEPARATOR . 'certs' . DIRECTORY_SEPARATOR . 'cacert.pem';

        return is_file($bundled) ? $bundled : null;
    }

    /**
     * @param array<int,mixed> $options Existing curl_setopt_array() options.
     * @return array<int,mixed>
     */
    public static function apply(array $options): array
    {
        $options[CURLOPT_SSL_VERIFYPEER] = true;
        $options[CURLOPT_SSL_VERIFYHOST] = 2;

        $bundle = self::caBundle();
        if ($bundle !== null) {
            $options[CURLOPT_CAINFO] = $bundle;
        }

        return $options;
    }

    /**
     * Human-readable reason for a transport failure, used in the message log.
     */
    public static function describeFailure(string $curlError): string
    {
        if ($curlError === '') {
            return 'network error';
        }

        if (stripos($curlError, 'local issuer certificate') !== false || stripos($curlError, 'CA certificate') !== false) {
            return 'TLS trust store missing (' . $curlError . ') — add storage/certs/cacert.pem or set MF_CA_BUNDLE';
        }

        return $curlError;
    }
}
