<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';
if (is_file(dirname(__DIR__) . '/.env')) Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();

use GeoCaptcha\ChallengeService;
use GeoCaptcha\Database;
use GeoCaptcha\GeoIp;

$config = require dirname(__DIR__) . '/config/config.example.php';
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

$db = new Database($config['db_path']);
$service = new ChallengeService($db->pdo, $config['secret'], $config['challenge_ttl'], $config['clearance_ttl'], $config['pow_difficulty']);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
$host = preg_replace('/:\\d+$/', '', $host);
$cookieName = $config['cookie_name'];

function jsonResponse(int $status, array $data): never {
    http_response_code($status); header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES); exit;
}
function ipInCidr(string $ip, string $cidr): bool {
    [$network, $prefix] = array_pad(explode('/', $cidr, 2), 2, null);
    $ipBin = @inet_pton($ip);
    $netBin = @inet_pton($network);
    if ($ipBin === false || $netBin === false || strlen($ipBin) !== strlen($netBin)) return false;
    $maxBits = strlen($ipBin) * 8;
    $bits = $prefix === null ? $maxBits : filter_var($prefix, FILTER_VALIDATE_INT);
    if ($bits === false || $bits < 0 || $bits > $maxBits) return false;
    $bytes = intdiv($bits, 8); $remaining = $bits % 8;
    if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($netBin, 0, $bytes)) return false;
    if ($remaining === 0) return true;
    $mask = (0xff << (8 - $remaining)) & 0xff;
    return (ord($ipBin[$bytes]) & $mask) === (ord($netBin[$bytes]) & $mask);
}
function isTrustedProxy(string $ip, array $cfg): bool {
    foreach ($cfg['trusted_proxy_cidrs'] as $cidr) if (ipInCidr($ip, $cidr)) return true;
    return false;
}
function clientIp(array $cfg): string {
    $remote = $_SERVER['REMOTE_ADDR'] ?? '';
    if (filter_var($remote, FILTER_VALIDATE_IP) === false) return '';
    if (isTrustedProxy($remote, $cfg)) {
        $forwarded = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')[0]);
        if (filter_var($forwarded, FILTER_VALIDATE_IP)) return $forwarded;
    }
    return $remote;
}
if ($path === '/health') jsonResponse(200, ['status'=>'ok']);
if ($path === '/internal/authorize') {
    $remote = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!isTrustedProxy($remote, $config)) { http_response_code(404); exit; }
    if (!$service->hasClearance($_COOKIE[$cookieName] ?? null, $host)) {
        $ip = clientIp($config);
        $country = (new GeoIp($config['geoip_db']))->countryCode($ip);
        if ($country && in_array($country, $config['countries'], true)) {
            http_response_code(401); exit;
        }
    }
    http_response_code(204); exit;
}
if ($path === '/challenge' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $challenge = $service->issue($host);
    header('Content-Type: text/html; charset=utf-8');
    $ticket = htmlspecialchars($challenge['ticket'], ENT_QUOTES, 'UTF-8');
    $nonce = htmlspecialchars($challenge['nonce'], ENT_QUOTES, 'UTF-8');
    $difficulty = (int)$challenge['difficulty'];
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Verify your browser</title><main><h1>One quick verification</h1><p>Your network requires a short browser verification.</p><button id="go">Verify</button><p id="status" role="status"></p></main><script>
const ticket=' . json_encode($ticket) . ', nonce=' . json_encode($nonce) . ', difficulty=' . $difficulty . ';
document.getElementById("go").onclick=async()=>{const s=document.getElementById("status"),b=document.getElementById("go");b.disabled=true;s.textContent="Verifying…";
let n=0;for(;n<100000000;n++){const d=await crypto.subtle.digest("SHA-256",new TextEncoder().encode(nonce+":"+n));const a=new Uint8Array(d);let z=0;for(const x of a){if(x===0){z+=8;continue;}z+=Math.clz32(x)-24;break;}if(z>=difficulty)break;}
const r=await fetch("/verify",{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify({ticket,solution:String(n)})});if(r.ok){if(history.length>1){history.back();}else{location.replace("/");}}else{s.textContent="Verification failed. Reload and try again.";b.disabled=false;}};</script></html>';
    exit;
}
if ($path === '/verify' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($body)) jsonResponse(400, ['error'=>'invalid_request']);
    $clearance = $service->verify((string)($body['ticket'] ?? ''), (string)($body['solution'] ?? ''), $host);
    if (!$clearance) jsonResponse(403, ['error'=>'verification_failed']);
    setcookie($cookieName, $clearance, ['expires'=>time()+$config['clearance_ttl'],'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
    // ModSecurity consumes this response-only marker in phase 3. It is emitted
    // only after the single-use challenge ticket and proof-of-work are valid.
    header('X-Geo-Captcha-Verified: 1');
    http_response_code(204);
    exit;
}
http_response_code(404); echo 'Not found';
