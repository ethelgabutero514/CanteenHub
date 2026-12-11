<?php
declare(strict_types=1);

// Mock QR payment gateway. A SEPARATE system from the Hub.
// Run from the project folder:  php -S 127.0.0.1:9000 mock-gateway/index.php
// For learning only. It does not talk to a real payment provider.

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

/** Shared look for every page the gateway shows (matches the CanteenHub student app). */
const PAGE_CSS = <<<'CSS'
:root{--g:#0f9d3a;--gd:#0b7a2d;--gl:#e3f3e7;--bg:#f4f5f7;--tx:#111827;--mu:#6b7280;--ln:#e5e7eb;--rd:#b3261e}
*{box-sizing:border-box}
body{margin:0;min-height:100vh;display:grid;place-items:center;padding:14px;background:var(--bg);color:var(--tx);
  font-family:'Nunito',system-ui,-apple-system,'Segoe UI',sans-serif}
.card{width:100%;max-width:400px;background:#fff;border:1px solid var(--ln);border-radius:20px;padding:20px 22px;
  text-align:center;box-shadow:0 8px 24px rgba(17,24,39,.06);animation:in .35s cubic-bezier(.2,.8,.2,1) backwards}
@keyframes in{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:none}}
.eyebrow{font-size:.72rem;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:var(--gd)}
h1{margin:4px 0 0;font-size:1.25rem}
.qr{width:112px;height:112px;margin:14px auto 10px;padding:8px;background:#fff;border:1px solid var(--ln);border-radius:14px;
  box-shadow:0 4px 12px rgba(15,157,58,.12)}
.qr svg{display:block;width:100%;height:100%}
.lbl{font-size:.72rem;color:var(--mu);text-transform:uppercase;letter-spacing:.08em}
.amt{font-size:2.1rem;font-weight:800;color:var(--gd);line-height:1.15;margin:2px 0 8px}
.amt small{font-size:1rem;font-weight:700;margin-right:4px}
.chip{display:inline-block;background:var(--bg);border:1px solid var(--ln);border-radius:999px;padding:.25rem .8rem;
  font-size:.78rem;font-weight:700;color:#374151;letter-spacing:.03em}
.acts{display:grid;gap:8px;margin-top:16px}
button{font:inherit;font-weight:800;font-size:.98rem;padding:.8rem;border-radius:12px;cursor:pointer;
  transition:transform .12s,background-color .15s,box-shadow .15s}
button:active{transform:scale(.97)}
.ok{border:0;background:var(--g);color:#fff;box-shadow:0 6px 14px rgba(15,157,58,.28)}
.ok:hover{background:var(--gd)}
.no{background:#fff;color:var(--rd);border:1px solid #fca5a5}
.no:hover{background:#fee2e2}
.safe{margin:14px 0 0;font-size:.74rem;color:var(--mu)}
.ico{width:64px;height:64px;border-radius:50%;margin:6px auto 12px;display:grid;place-items:center;animation:pop .5s cubic-bezier(.2,.8,.2,1) backwards}
.ico svg{width:34px;height:34px;fill:none;stroke:#fff;stroke-width:3;stroke-linecap:round;stroke-linejoin:round}
.ico.good{background:var(--g);box-shadow:0 0 0 8px rgba(15,157,58,.14)}
.ico.bad{background:var(--rd);box-shadow:0 0 0 8px rgba(179,38,30,.12)}
.ico.neutral{background:#9ca3af;box-shadow:0 0 0 8px rgba(156,163,175,.18)}
@keyframes pop{from{transform:scale(.4);opacity:0}to{transform:none;opacity:1}}
.res p{margin:8px 0 0;font-size:.88rem;color:var(--mu)}
.res .chip{margin-top:10px}
.warn{margin-top:14px;background:#fef3c7;color:#92400e;border-radius:10px;padding:.6rem .75rem;font-size:.82rem}
@media (prefers-reduced-motion:reduce){.card,.ico{animation:none}button{transition:none}}
CSS;

function html_out(int $code, string $title, string $body): never
{
    http_response_code($code);
    header('Content-Type: text/html; charset=utf-8');
    $t = htmlspecialchars($title, ENT_QUOTES);
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width,initial-scale=1">'
       . "<title>{$t}</title>"
       . '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Nunito:wght@600;700;800&display=swap">'
       . '<style>' . PAGE_CSS . '</style></head>'
       . "<body><div class=\"card\">{$body}</div></body></html>";
    exit;
}

/** A decorative QR-style graphic. Always the same for the same reference. Not scannable. */
function qr_svg(string $seed): string
{
    $n = 21;
    $s = crc32($seed);
    $out = '<svg viewBox="0 0 21 21" shape-rendering="crispEdges" aria-hidden="true"><rect width="21" height="21" fill="#fff"/>';
    $inFinder = fn(int $x, int $y): bool => ($x < 8 && $y < 8) || ($x > 12 && $y < 8) || ($x < 8 && $y > 12);

    for ($y = 0; $y < $n; $y++) {
        for ($x = 0; $x < $n; $x++) {
            if ($inFinder($x, $y)) {
                continue;
            }
            $s = ($s * 1103515245 + 12345) & 0x7fffffff;
            if ((($s >> 16) & 1) === 1) {
                $out .= "<rect x=\"{$x}\" y=\"{$y}\" width=\"1\" height=\"1\" fill=\"#0b7a2d\"/>";
            }
        }
    }

    foreach ([[0, 0], [14, 0], [0, 14]] as [$fx, $fy]) {
        $out .= "<rect x=\"{$fx}\" y=\"{$fy}\" width=\"7\" height=\"7\" fill=\"#0b7a2d\"/>"
              . '<rect x="' . ($fx + 1) . '" y="' . ($fy + 1) . '" width="5" height="5" fill="#fff"/>'
              . '<rect x="' . ($fx + 2) . '" y="' . ($fy + 2) . '" width="3" height="3" fill="#0b7a2d"/>';
    }

    return $out . '</svg>';
}

/** Result page body: an icon, a heading, the reference, and an optional note. */
function result_view(string $kind, string $heading, string $ref, string $note = '', string $warn = ''): string
{
    $icons = [
        'good'    => '<path d="m5 12 5 5 9-10"/>',
        'bad'     => '<path d="M6 6l12 12M18 6L6 18"/>',
        'neutral' => '<path d="M12 7v6M12 17v.01"/>',
    ];
    $h = htmlspecialchars($heading);

    return '<div class="res"><div class="ico ' . $kind . '"><svg viewBox="0 0 24 24" aria-hidden="true">' . $icons[$kind] . '</svg></div>'
         . "<h1>{$h}</h1>"
         . ($note !== '' ? '<p>' . htmlspecialchars($note) . '</p>' : '')
         . '<span class="chip">' . htmlspecialchars($ref) . '</span>'
         . ($warn !== '' ? '<div class="warn">' . htmlspecialchars($warn) . '</div>' : '')
         . '</div>';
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
            html_out(404, 'Not found', result_view('neutral', 'Payment not found', $ref, 'This payment link is not valid.'));
        }

        if ($p['status'] !== 'created') {
            $paid = $p['status'] === 'paid';
            html_out(200, 'Already processed', result_view(
                $paid ? 'good' : 'bad',
                'Already ' . $p['status'],
                $ref,
                'This payment was already handled.'
            ));
        }

        $amt = htmlspecialchars($p['amount']);
        html_out(200, 'Scan & Pay',
            '<div class="eyebrow">Pay with QR</div><h1>Scan &amp; Pay</h1>'
          . '<div class="qr">' . qr_svg($ref) . '</div>'
          . '<div class="lbl">Amount to pay</div>'
          . "<div class=\"amt\"><small>PHP</small>{$amt}</div>"
          . "<span class=\"chip\">Ref · {$ref}</span>"
          . '<form method="post" class="acts">'
          . '<button class="ok" name="action" value="approve">Approve payment</button>'
          . '<button class="no" name="action" value="decline">Decline</button></form>');
    }

    if ($method === 'POST') {
        $action = $_POST['action'] ?? '';

        if (! in_array($action, ['approve', 'decline'], true)) {
            html_out(400, 'Bad request', result_view('bad', 'Invalid action', $ref));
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
            html_out(404, 'Not found', result_view('neutral', 'Payment not found', $ref, 'This payment link is not valid.'));
        }

        [$state, $p] = $outcome;

        if ($state === 'already') {
            html_out(200, 'Already processed', result_view(
                $p['status'] === 'paid' ? 'good' : 'bad',
                'Already ' . $p['status'],
                $ref,
                'This payment was already handled.'
            ));
        }

        $sent = send_webhook($p);
        $paid = $p['status'] === 'paid';

        html_out(200, $paid ? 'Payment approved' : 'Payment declined', result_view(
            $paid ? 'good' : 'bad',
            $paid ? 'Payment approved' : 'Payment declined',
            $ref,
            $paid ? 'Your order is being confirmed.' : 'No charge was made. Your order will be cancelled.',
            $sent ? '' : 'The canteen system could not be notified. Please press Refresh on My orders.'
        ));
    }
}

json_out(404, ['message' => 'Not found.']);