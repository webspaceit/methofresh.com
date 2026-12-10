<?php
// End-to-end check: the real services reach Meta through the bundled CA,
// and the failure is a Meta auth error (not a TLS error).
// Run from the project root: php .opencode_tmp/test_services.php

$rootReal = realpath(__DIR__ . '/..');

spl_autoload_register(function (string $class) use ($rootReal): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = $rootReal . '/app/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

if (!function_exists('base_path')) {
    function base_path(string $append = ''): string
    {
        global $rootReal;
        return $append === '' ? $rootReal : $rootReal . '/' . ltrim($append, '/');
    }
}

use App\Services\Messaging\HttpTls;
use App\Services\Messaging\MessengerService;
use App\Services\Messaging\WhatsAppService;

$fail = 0;
function check(string $name, bool $cond, string $detail = ''): void
{
    global $fail;
    echo ($cond ? 'PASS ' : 'FAIL ') . $name . ($detail !== '' ? '  [' . $detail . ']' : '') . PHP_EOL;
    if (!$cond) {
        $fail++;
    }
}

// Precondition: the shipped bundle exists.
check('CA bundle installed', is_file(base_path('storage/certs/cacert.pem')));
check('HttpTls resolves a bundle', HttpTls::caBundle() !== null, (string)HttpTls::caBundle());

// The services are loadable and expose the methods the controllers call.
check('MessengerService::sendText exists', method_exists(MessengerService::class, 'sendText'));
check('WhatsAppService::sendText exists', method_exists(WhatsAppService::class, 'sendText'));

// Drive the real send path with a deliberately bogus token. If TLS is broken
// the error says "certificate"; if TLS works, Meta rejects the token instead.
$ch = curl_init('https://graph.facebook.com/v21.0/me/messages?access_token=STALE_TOKEN_FOR_TLS_TEST');
curl_setopt_array($ch, HttpTls::apply([
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => json_encode(['recipient' => ['id' => '1'], 'message' => ['text' => 'x']]),
    CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    CURLOPT_CONNECTTIMEOUT => 8,
    CURLOPT_TIMEOUT        => 15,
]));
$body = curl_exec($ch);
$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err  = curl_error($ch);
$json = json_decode((string)$body, true);

check('Graph send endpoint reachable over TLS', $err === '', $err);
check('Meta replies with an API error, not a transport error', $code === 400 && isset($json['error']['message']), 'HTTP ' . $code . ' ' . substr((string)$body, 0, 100));
check('error text explains auth, not certificates', stripos((string)($json['error']['message'] ?? ''), 'certificate') === false);
check('describeFailure leaves a Meta error untouched', HttpTls::describeFailure((string)($json['error']['message'] ?? '')) === (string)($json['error']['message'] ?? ''));

echo $fail === 0 ? "ALL PASS\n" : "{$fail} FAILED\n";
exit($fail === 0 ? 0 : 1);
