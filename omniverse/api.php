<?php
/*
 * Omniverse shared map: login and saving.
 * Settings: /etc/omniverse/config.php on the server (copy config.example.php there).
 * Data is stored in the settings' data_dir.
 *
 *   GET  api.php?a=status          who is logged in, whether viewing needs a login, names to pick from
 *   GET  api.php?a=meta            version of the shared map and who is online (cheap, polled every few seconds)
 *   GET  api.php?a=map             the shared map
 *   POST api.php?a=login           {user, phrase}
 *   POST api.php?a=logout
 *   POST api.php?a=leave           this page closed: stop showing this person as online
 *   POST api.php?a=save            {data, base}  base = version the edit started from, -1 = overwrite
 *   GET  api.php?a=history         list of saved versions
 *   GET  api.php?a=version&v=N     one saved version
 */
declare(strict_types=1);

// The real settings (with the catchphrase) live outside the website folder.
$cfgFile = getenv('OMNIVERSE_CONFIG') ?: '/etc/omniverse/config.php';
if (!is_file($cfgFile)) $cfgFile = __DIR__ . '/config.php';
if (!is_file($cfgFile)) { http_response_code(503); header('Content-Type: application/json'); echo '{"error":"not_set_up","message":"The shared map is not set up on this server yet."}'; exit; }
$cfg = require $cfgFile;
$DATA = rtrim($cfg['data_dir'] ?? (__DIR__ . '/data'), '/\\');
$KEEP = max(10, (int)($cfg['history_keep'] ?? 500));
const GUARD = "<?php http_response_code(404); exit; ?>\n";   // makes stored files useless to download
const MAX_BYTES = 5000000;

// The editor page lives on another address (itschu.gg), so say which sites may talk to this script.
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowedOrigins = $cfg['allowed_origins'] ?? [];
$originOk = $origin === '' || in_array($origin, $allowedOrigins, true);
if ($origin !== '' && $originOk) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Credentials: true');
    header('Vary: Origin');
}
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    if ($originOk && $origin !== '') {
        header('Access-Control-Allow-Methods: GET, POST');
        header('Access-Control-Allow-Headers: Content-Type, X-Omniverse');
        header('Access-Control-Max-Age: 86400');
    }
    http_response_code(204); exit;
}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function out($data, int $code = 200): void { http_response_code($code); echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); exit; }
function fail(string $msg, int $code, string $err = 'error'): void { out(['error' => $err, 'message' => $msg], $code); }

function readStored(string $file) {
    if (!is_file($file)) return null;
    $raw = file_get_contents($file);
    if ($raw === false) return null;
    if (strncmp($raw, GUARD, strlen(GUARD)) === 0) $raw = substr($raw, strlen(GUARD));
    return json_decode($raw, true);
}
function writeStored(string $file, $value): void {
    $tmp = $file . '.tmp' . bin2hex(random_bytes(4));
    if (file_put_contents($tmp, GUARD . json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) === false || !rename($tmp, $file)) {
        @unlink($tmp);
        fail('The server could not write the map. Check that the data folder is writable.', 500);
    }
}
function ensureDataDir(string $dir): void {
    if (!is_dir($dir . '/history') && !@mkdir($dir . '/history', 0770, true) && !is_dir($dir . '/history'))
        fail('The server could not create the data folder. Check folder permissions.', 500);
    if (!is_file($dir . '/.htaccess')) @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
    if (!is_file($dir . '/index.html')) @file_put_contents($dir . '/index.html', '');
}
// Behind the Cloudflare tunnel every request comes from the tunnel, so use the visitor address Cloudflare passes on.
function ip(): string { return preg_replace('/[^0-9a-fA-F:.]/', '', $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? 'unknown'); }

/* ---------- who is online ----------
   Every open, logged-in page checks in about every 2 seconds (every 10 when its tab is in the background).
   A page that hasn't checked in for 30 seconds is no longer online. Keyed by session, so two tabs count once. */
const ONLINE_FOR = 30;
function presence(string $dir, ?string $sid, ?string $name, bool $leaving = false): array {
    if (!is_dir($dir) && !@mkdir($dir, 0770, true)) return [];
    $fh = @fopen($dir . '/presence.lock', 'c');
    if (!$fh || !flock($fh, LOCK_EX)) return [];
    $file = $dir . '/presence.php';
    $list = readStored($file) ?: [];
    $now = time(); $before = $list;
    foreach ($list as $k => $e) if (!is_array($e) || ($e['t'] ?? 0) < $now - ONLINE_FOR) unset($list[$k]);
    if ($sid !== null && $sid !== '') {
        $key = hash('sha256', $sid);
        if ($leaving) unset($list[$key]);
        elseif ($name !== null) $list[$key] = ['u' => $name, 't' => $now];
    }
    if ($list !== $before) writeStored($file, $list);
    flock($fh, LOCK_UN); fclose($fh);
    $names = [];
    foreach ($list as $e) $names[mb_strtolower($e['u'])] = $e['u'];
    $names = array_values($names);
    sort($names, SORT_NATURAL | SORT_FLAG_CASE);
    return $names;
}

/* ---------- session ---------- */
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
    || strpos($_SERVER['HTTP_CF_VISITOR'] ?? '', 'https') !== false;
// Keep logins in the data folder so they survive the container restarting.
if (is_dir($DATA . '/sessions') || @mkdir($DATA . '/sessions', 0770, true)) session_save_path($DATA . '/sessions');
session_name('omniverse_session');
session_set_cookie_params(['lifetime' => 60 * 60 * 24 * 30, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
ini_set('session.gc_maxlifetime', (string)(60 * 60 * 24 * 30));
ini_set('session.use_strict_mode', '1');
session_start();
$user = $_SESSION['omniverse_user'] ?? null;
$action = $_GET['a'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'POST') {
    // Only the editor page itself may post: browsers will not let other sites send this header without permission.
    if (($_SERVER['HTTP_X_OMNIVERSE'] ?? '') !== '1' || !$originOk) fail('Bad request.', 400);
    $body = json_decode(file_get_contents('php://input') ?: 'null', true);
    if (!is_array($body)) $body = [];
}
session_write_close();   // don't hold the session lock while working; reopened when it must change

$canView = $user !== null || !empty($cfg['public_view']);

switch ($action) {

case 'status':
    // The login box shows these names to pick from.
    out(['user' => $user, 'publicView' => !empty($cfg['public_view']), 'users' => array_values(array_map('strval', $cfg['users'] ?? []))]);

case 'login':
    if ($method !== 'POST') fail('Use POST.', 405);
    ensureDataDir($DATA);
    // Slow down guessing: 10 wrong tries per address per 15 minutes.
    $lf = $DATA . '/logins.php';
    $tries = readStored($lf) ?: [];
    $now = time();
    foreach ($tries as $k => $t) { $tries[$k] = array_values(array_filter($t, fn($x) => $x > $now - 900)); if (!$tries[$k]) unset($tries[$k]); }
    $key = hash('sha256', ip());
    if (count($tries[$key] ?? []) >= 10) fail('Too many wrong tries. Wait 15 minutes and try again.', 429, 'locked');
    $name = trim((string)($body['user'] ?? ''));
    $phrase = (string)($body['phrase'] ?? '');
    $allowed = array_map('strval', $cfg['users'] ?? []);
    $match = null;
    foreach ($allowed as $a) if (strcasecmp($a, $name) === 0) $match = $a;
    if (!$allowed && $name !== '' && mb_strlen($name) <= 40) $match = $name;
    $okPhrase = hash_equals(mb_strtolower(trim((string)$cfg['catchphrase'])), mb_strtolower(trim($phrase)));
    if ($match === null || !$okPhrase || trim((string)$cfg['catchphrase']) === '' || strcasecmp(trim((string)$cfg['catchphrase']), 'CHANGE ME') === 0) {
        $tries[$key][] = $now; writeStored($lf, $tries);
        usleep(400000);
        fail('That username and catchphrase did not match.', 401, 'bad_login');
    }
    unset($tries[$key]); writeStored($lf, $tries);
    session_start(); session_regenerate_id(true); $_SESSION['omniverse_user'] = $match; session_write_close();
    out(['user' => $match]);

case 'leave':
    if ($method !== 'POST') fail('Use POST.', 405);
    if ($user !== null) presence($DATA, session_id(), $user, true);
    out(['ok' => true]);

case 'logout':
    if ($method !== 'POST') fail('Use POST.', 405);
    if ($user !== null) presence($DATA, session_id(), $user, true);
    session_start(); $_SESSION = []; session_destroy();
    setcookie(session_name(), '', ['expires' => 1, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
    out(['user' => null]);

case 'meta':
case 'map':
    if (!$canView) fail('Log in to see the map.', 401, 'login_required');
    $m = readStored($DATA . '/map.php') ?: ['version' => 0, 'updated_at' => null, 'updated_by' => null, 'data' => null];
    if ($action === 'meta') { unset($m['data']); $m['online'] = presence($DATA, session_id(), $user); }
    out($m);

case 'save':
    if ($method !== 'POST') fail('Use POST.', 405);
    if ($user === null) fail('Log in to save.', 401, 'login_required');
    $data = $body['data'] ?? null;
    $base = (int)($body['base'] ?? 0);
    if (!is_array($data) || ($data['format'] ?? null) !== 'omniverse-map') fail('That is not an omniverse map.', 400, 'bad_map');
    if (strlen(json_encode($data)) > MAX_BYTES) fail('The map is too large to save (over 5 MB).', 413, 'too_large');
    ensureDataDir($DATA);
    $lock = fopen($DATA . '/save.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) fail('The server could not lock the map for saving.', 500);
    $cur = readStored($DATA . '/map.php');
    $curV = $cur ? (int)$cur['version'] : 0;
    // An editor page left open from before an update would drop anything it doesn't know about, so it has to refresh first.
    if ($cur && (int)($cur['data']['version'] ?? 0) > (int)($data['version'] ?? 0)) {
        flock($lock, LOCK_UN);
        fail('A newer version of the editor is out. Refresh the page to keep editing (your changes are kept).', 409, 'old_editor');
    }
    if ($base !== -1 && $base !== $curV) {
        flock($lock, LOCK_UN);
        out(['ok' => false, 'version' => $curV, 'updated_at' => $cur['updated_at'] ?? null, 'updated_by' => $cur['updated_by'] ?? null]);
    }
    $v = $curV + 1;
    $row = ['version' => $v, 'updated_at' => gmdate('c'), 'updated_by' => $user, 'data' => $data, 'started_at' => gmdate('c')];
    // Live editing saves every second or so. To keep History readable, one person's saves within
    // 10 minutes of each other become a single entry (the newest one), unless someone else saved in between.
    $prevFile = $DATA . '/history/' . $curV . '.php';
    $prev = $curV > 0 ? readStored($prevFile) : null;
    if ($prev && ($prev['updated_by'] ?? null) === $user && strtotime((string)($prev['started_at'] ?? $prev['updated_at'] ?? '')) > time() - 600) {
        $row['started_at'] = $prev['started_at'] ?? $prev['updated_at'];
        $drop = $prevFile;
    }
    writeStored($DATA . "/history/$v.php", $row);
    writeStored($DATA . '/map.php', $row);
    if (isset($drop)) @unlink($drop);
    $files = glob($DATA . '/history/*.php') ?: [];
    usort($files, fn($a, $b) => (int)basename($b, '.php') <=> (int)basename($a, '.php'));
    foreach (array_slice($files, $KEEP) as $f) @unlink($f);
    flock($lock, LOCK_UN);
    out(['ok' => true, 'version' => $v, 'updated_at' => $row['updated_at'], 'updated_by' => $user]);

case 'history':
    if ($user === null) fail('Log in to see the history.', 401, 'login_required');
    $list = [];
    foreach (glob($DATA . '/history/*.php') ?: [] as $f) {
        $r = readStored($f);
        if ($r) $list[] = ['version' => (int)$r['version'], 'saved_at' => $r['updated_at'], 'saved_by' => $r['updated_by']];
    }
    usort($list, fn($a, $b) => $b['version'] <=> $a['version']);
    out(array_slice($list, 0, 100));

case 'version':
    if ($user === null) fail('Log in to see the history.', 401, 'login_required');
    $r = readStored($DATA . '/history/' . (int)($_GET['v'] ?? 0) . '.php');
    if (!$r) fail('That version is not available.', 404, 'not_found');
    out($r);

default:
    fail('Unknown request.', 404, 'unknown');
}
