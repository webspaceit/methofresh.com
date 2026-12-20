<?php

namespace App\Core;

use PDOException;

class wsit_App
{
    private static array $services = [];
    private static array $flashes = [];
    private static string $locale = 'en';

    public wsit_Router $router;
    public wsit_Request $request;

    public function __construct()
    {
        $this->request = new wsit_Request();
        $this->router = new wsit_Router(base_url_path());
        self::$locale = requested_locale();
    }

    public static function set(string $key, mixed $value): void
    {
        self::$services[$key] = $value;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::$services[$key] ?? $default;
    }

    public static function locale(): string
    {
        return self::$locale;
    }

    public static function setLocale(string $locale): void
    {
        self::$locale = $locale;
    }

    public static function setFlash(string $key, string $message): void
    {
        self::$flashes[$key] = $message;
    }

    public static function getFlash(string $key): ?string
    {
        return self::$flashes[$key] ?? null;
    }

    public static function clearFlash(): void
    {
        self::$flashes = [];
    }

    public function run(): void
    {
        try {
            $db = wsit_Database::connect(db_config());
            self::set('db', $db);

            // ------------------------------------------------------------------
            // Locale resolution — single source of truth is the DB setting.
            //
            // Frontend: the admin default applies, and an explicit /en/ or /bn/
            // URL prefix (the storefront language switcher) wins over it.
            //
            // Dashboard: ALWAYS the dashboard default from Settings → Language.
            // Its URLs carry a prefix too, so a stale /bn/ (e.g. followed from
            // the Bangla storefront) must not force the dashboard into Bengali
            // after the admin chose English, and vice versa.
            // ------------------------------------------------------------------

            // Determine which area of the site this request targets, with any
            // locale prefix removed.
            $urlPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
            $base    = base_url_path();
            if ($base !== '' && str_starts_with($urlPath, $base . '/')) {
                $urlPath = substr($urlPath, strlen($base));
            }

            $segments  = explode('/', trim($urlPath, '/'));
            $urlLocale = in_array($segments[0] ?? '', locales(), true) ? $segments[0] : '';
            $routed    = $urlLocale !== '' ? array_slice($segments, 1) : $segments;

            // A second locale prefix (/bn/en/products, /bn/bn/categories) is not
            // a route of its own, but it matches one after the first prefix is
            // removed, so it served a whole duplicate page. Keep one locale and
            // send the visitor to the real URL with a permanent redirect.
            if ($urlLocale !== '' && in_array($routed[0] ?? '', locales(), true)) {
                $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
                if (in_array($method, ['GET', 'HEAD'], true)) {
                    $clean = $routed;
                    while (in_array($clean[0] ?? '', locales(), true)) {
                        array_shift($clean);
                    }
                    $target = public_url($urlLocale . '/' . implode('/', $clean));
                    $query  = (string)($_SERVER['QUERY_STRING'] ?? '');
                    header('Location: ' . ($query !== '' ? $target . '?' . $query : $target), true, 301);
                    exit;
                }
            }

            $scope  = (($routed[0] ?? '') === 'mf-dashboard') ? 'dashboard' : 'frontend';
            $locale = default_locale($scope);
            if (is_locale($locale)) {
                self::setLocale($locale);
            }

            if ($scope === 'dashboard') {
                // Keep the address bar on the dashboard's own locale prefix.
                // POSTs are not redirected (that would drop the form body);
                // they still render in the dashboard locale.
                $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
                if ($urlLocale !== '' && $urlLocale !== $locale && in_array($method, ['GET', 'HEAD'], true)) {
                    $query  = (string)($_SERVER['QUERY_STRING'] ?? '');
                    $target = public_url($locale . '/' . implode('/', $routed));
                    header('Location: ' . ($query !== '' ? $target . '?' . $query : $target), true, 302);
                    exit;
                }
            } elseif ($urlLocale !== '') {
                // Storefront: the visitor's explicit language choice wins.
                self::setLocale($urlLocale);
            }

            $this->router->dispatch($this->request);
        } catch (PDOException $e) {
            // The visitor only gets a generic message when debug mode is off,
            // so the real driver message must always reach the server log.
            error_log('[methofresh] Database error: ' . $e->getMessage());

            if (app_debug()) {
                echo '<pre>' . htmlspecialchars($e->getMessage()) . '</pre>';
            } else {
                http_response_code(500);
                echo self::isConnectionError($e)
                    ? 'Database error. Could not establish connection.'
                    : 'Database error. The request could not be completed.'
                        . ' (Reference: ' . (int) ($e->errorInfo[1] ?? 0) . ')';
            }
        } catch (\Throwable $e) {
            error_log('[methofresh] ' . $e->getFile() . ':' . $e->getLine() . ' ' . $e->getMessage());

            if (app_debug()) {
                echo '<pre style="background:#1f2937;color:#f87171;padding:1rem;border-radius:8px;">'
                    . 'Error: ' . htmlspecialchars($e->getMessage())
                    . "\n" . htmlspecialchars($e->getFile() . ':' . $e->getLine())
                    . "\n\n" . htmlspecialchars($e->getTraceAsString())
                    . '</pre>';
            } else {
                http_response_code(500);
                echo '<h1>500 - Internal Server Error</h1>';
            }
        }
    }

    /**
     * Whether a PDO failure happened while connecting / authenticating, as
     * opposed to a query run against an already established connection.
     *
     * Lets the visitor see the accurate message instead of blaming the
     * connection for e.g. a missing table.
     */
    private static function isConnectionError(PDOException $e): bool
    {
        // The PDO constructor leaves errorInfo empty when it cannot connect.
        if (empty($e->errorInfo)) {
            return true;
        }

        return in_array(
            (int) ($e->errorInfo[1] ?? 0),
            [1044, 1045, 1049, 2002, 2003, 2005, 2006, 2013],
            true
        );
    }
}