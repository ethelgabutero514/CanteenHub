<?php
declare(strict_types=1);

// Mock GCash-style payment gateway. A SEPARATE system from the Hub.
// Run from the project folder:  php -S 127.0.0.1:9000 mock-gateway/index.php
// For learning only. It does not talk to the real GCash.

const DATA_FILE = __DIR__ . '/data/payments.json';

function hub_env(string $key): ?string
{
    static $vars = null;

    if ($vars === null) {
        $vars = [];
        $file = __DIR__ . '/../.env';

        if (is_file($file)) {
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || ! str_contains($line, '=')) {
                    continue;
                }
                [$k, $v] = explode('=', $line, 2);
                $vars[trim($k)] = trim(trim($v), "\"'");
            }
        }
    }

    return ($vars[$key] ?? '') !== '' ? $vars[$key] : null;
}

function json_out(int $code, array $data): never
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function html_out(int $code, string $title, string $body): never
{
    http_response_code($code);
    header('Content-Type: text/html; charset=utf-8');
    $t = htmlspecialchars($title, ENT_QUOTES);
    echo '<!doctype html><html><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width,initial-scale=1">'
       . "<title>{$t}</title>"
       . '<style>body{font-family:system-ui,sans-serif;max-width:420px;margin:40px auto;padding:0 16px}'
       . '.card{border:1px solid #ccc;border-radius:12px;padding:20px}'
       . 'button{width:100%;padding:12px;margin-top:10px;font-size:16px;border-radius:8px;border:0;cursor:pointer}'
       . '.ok{background:#0a7d3b;color:#fff}.no{background:#b3261e;color:#fff}</style></head>'
       . "<body><div class=\"card\">{$body}</div></body></html>";
    exit;
}

/** Read and update the payments file safely (locked, so two requests cannot clash). */
function store(callable $fn): mixed
{
    if (! is_dir(dirname(DATA_FILE))) {
        mkdir(dirname(DATA_FILE), 0777, true);
    }

    $fh = fopen(DATA_FILE, 'c+');
    flock($fh, LOCK_EX);

    $raw  = stream_get_contents($fh);
    $data = $raw ? json_decode($raw, true) : [];
    if (! is_array($data)) {
        $data = [];
    }

    $result = $fn($data);

    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, json_encode($data));
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);

    return $result;
}

function require_api_key(): void
{
    $expected = hub_env('MOCK_GCASH_API_KEY');
    $given    = $_SERVER['HTTP_X_API_KEY'] ?? '';

    if (! $expected || ! hash_equals($expected, $given)) {
        json_out(401, ['message' => 'Invalid API key.']);
    }
}

/** Sends the signed webhook to the Hub. Tries 3 times. */
function send_webhook(array $p): bool
{
    $secret = hub_env('MOCK_GCASH_WEBHOOK_SECRET');
    $url    = hub_env('MOCK_GCASH_WEBHOOK_URL') ?: 'http://127.0.0.1:8000/api/webhooks/mock-gcash';

    if (! $secret) {
        return false;
    }

    $body = json_encode([
        'reference' => $p['reference'],
        'status'    => $p['status'],
        'amount'    => $p['amount'],
        'paid_at'   => $p['paid_at'],
    ]);

    for ($try = 1; $try <= 3; $try++) {
        $ts  = (string) time();
        $sig = hash_hmac('sha256', $ts . '.' . $body, $secret);

        $ctx = stream_context_create(['http' => [
            'method'        => 'POST',
            'header'        => "Content-Type: application/json\r\nAccept: application/json\r\n"
                             . "X-Gateway-Timestamp: {$ts}\r\nX-Gateway-Signature: {$sig}\r\n",
            'content'       => $body,
            'timeout'       => 5,
            'ignore_errors' => true,
        ]]);

        @file_get_contents($url, false, $ctx);

        $code = 0;
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $code = (int) $m[1];
        }

        if ($code >= 200 && $code < 300) {
            return true;
        }

        usleep(500000);
    }

    return false;
}

$method = $_SERVER['REQUEST_METHOD'];
$path   = rtrim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/', '/') ?: '/';

// ---- API: create a payment (called by the Hub) ----
if ($method === 'POST' && $path === '/payments') {
    require_api_key();

    $in        = json_decode(file_get_contents('php://input') ?: '', true);
    $reference = is_array($in) ? ($in['reference'] ?? null) : null;
    $amount    = is_array($in) ? ($in['amount'] ?? null) : null;

    if (! is_string($reference) || ! preg_match('/^ORDER-\d{1,12}$/', $reference)
        || ! is_string($amount) || ! preg_match('/^\d{1,6}\.\d{2}$/', $amount) || (float) $amount <= 0) {
        json_out(422, ['message' => 'Invalid request.']);
    }

    [$status, $p] = store(function (array &$data) use ($reference, $amount) {
        foreach ($data as $existing) {
            if ($existing['order_ref'] === $reference) {
                return [200, $existing]; // same reference = same payment
            }
        }

        $ref = 'MOCKGC-' . strtoupper(bin2hex(random_bytes(4)));
        $p   = [
            'reference'  => $ref,
            'order_ref'  => $reference,
            'amount'     => $amount,
            'status'     => 'created',
            'created_at' => date('c'),
            'paid_at'    => null,
        ];
        $data[$ref] = $p;

        return [201, $p];
    });

    json_out($status, [
        'reference'    => $p['reference'],
        'status'       => $p['status'],
        'amount'       => $p['amount'],
        'checkout_url' => 'http://' . $_SERVER['HTTP_HOST'] . '/pay/' . $p['reference'],
    ]);
}

// ---- Checkout page (the "customer" side) ----
if (preg_match('#^/pay/(MOCKGC-[A-F0-9]{8})$#', $path, $m)) {
    $ref = $m[1];

    if ($method === 'GET') {
        $p = store(function (array &$d) use ($ref) {
            return $d[$ref] ?? null;
        });

        if (! $p) {
            html_out(404, 'Not found', '<h2>Payment not found</h2>');
        }

        if ($p['status'] !== 'created') {
            html_out(200, 'Already processed', '<h2>Already ' . htmlspecialchars($p['status']) . '</h2>');
        }

        $amt = htmlspecialchars($p['amount']);
        html_out(200, 'Mock GCash checkout',
            "<h2>Mock GCash</h2><p>Reference: {$ref}</p><p>Amount: PHP {$amt}</p>"
          . '<form method="post"><button class="ok" name="action" value="approve">Approve payment</button>'
          . '<button class="no" name="action" value="decline">Decline payment</button></form>'
          . '<p><small>Simulation only. No real money.</small></p>');
    }

    if ($method === 'POST') {
        $action = $_POST['action'] ?? '';

        if (! in_array($action, ['approve', 'decline'], true)) {
            html_out(400, 'Bad request', '<h2>Invalid action</h2>');
        }

        $outcome = store(function (array &$d) use ($ref, $action) {
            if (! isset($d[$ref])) {
                return null;
            }
            if ($d[$ref]['status'] !== 'created') {
                return ['already', $d[$ref]];
            }

            $d[$ref]['status']  = $action === 'approve' ? 'paid' : 'declined';
            $d[$ref]['paid_at'] = $action === 'approve' ? date('c') : null;

            return ['done', $d[$ref]];
        });

        if ($outcome === null) {
            html_out(404, 'Not found', '<h2>Payment not found</h2>');
        }

        [$state, $p] = $outcome;

        if ($state === 'already') {
            html_out(200, 'Already processed', '<h2>Already ' . htmlspecialchars($p['status']) . '</h2>');
        }

        $sent  = send_webhook($p);
        $label = $p['status'] === 'paid' ? 'Payment approved' : 'Payment declined';

        html_out(200, $label,
            "<h2>{$label}</h2><p>Reference: {$ref}</p>"
          . '<p>Hub notified: ' . ($sent ? 'yes' : 'NO (check the Hub log)') . '</p>');
    }
}

json_out(404, ['message' => 'Not found.']);