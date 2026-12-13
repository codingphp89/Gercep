<?php
declare(strict_types=1);

/**
 * GERCEP DELIVERY JSON API
 * Compatible with index.html's existing contract:
 *   GET  api.php?action=load
 *   POST api.php?action=login  (JSON body)
 *   POST api.php?action=save   (JSON body)
 */

ini_set('display_errors', '0');
error_reporting(E_ALL);

// Sesi autentikasi server: cookie tidak dapat dibaca JavaScript.
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_name('GERCEPSESSID');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Strict',
]);
ini_set('session.use_strict_mode', '1');
ini_set('session.cookie_httponly', '1');
session_start();

function requireLogin(): void {
    if (empty($_SESSION['user_id']) || empty($_SESSION['user_role'])) {
        respond(401, ['ok' => false, 'error' => 'Sesi login berakhir. Silakan login kembali.']);
    }
    if (!empty($_SESSION['last_activity']) && time() - (int)$_SESSION['last_activity'] > 28800) {
        $_SESSION = [];
        session_destroy();
        respond(401, ['ok' => false, 'error' => 'Sesi login kedaluwarsa. Silakan login kembali.']);
    }
    $_SESSION['last_activity'] = time();
}

function validateSameOrigin(): void {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin === '') return; // Browser same-origin form/clients may omit Origin.
    $originHost = parse_url($origin, PHP_URL_HOST);
    $host = preg_replace('/:\\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? ''));
    if (!$originHost || strcasecmp((string)$originHost, $host) !== 0) {
        respond(403, ['ok' => false, 'error' => 'Permintaan lintas situs ditolak.']);
    }
}

if (ob_get_level() === 0) {
    ob_start();
}

const DB_FILE = __DIR__ . '/db.json';
const BACKUP_DIR = __DIR__ . '/backups';
const MAX_BODY_BYTES = 15 * 1024 * 1024;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

function respond(int $status, array $payload): void {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function defaultInitialDatabase(): array {
    $now = (int) floor(microtime(true) * 1000);
    return [
        'app' => 'GERCEP DELIVERY Jatibarang Indramayu - Aplikasi Driver',
        'schema' => 'pandawa_json_db_v1',
        'updatedAt' => $now,
        'lastEvent' => ['type' => 'server-init', 'ts' => $now],
        'idMigrations' => [],
        'appMeta' => [
            'key' => 'app_version_config',
            'copyright' => 'Copyright @ 2026 GERCEP DELIVERY System',
            'version' => '0.9',
            'serviceFeePercent' => 25,
            'serviceTariffs' => [
                'ojek' => ['name' => 'OJEK', 'service' => 'ojek', 'base' => 5000],
                'ojek-2' => ['name' => 'OJEK', 'service' => 'ojek', 'base' => 5000],
                'food' => ['name' => 'FOOD', 'service' => 'food', 'base' => 5000],
                'food-2' => ['name' => 'FOOD', 'service' => 'food', 'base' => 5000],
                'kurir' => ['name' => 'KURIR', 'service' => 'kurir', 'base' => 5000],
                'kurir-2' => ['name' => 'KURIR', 'service' => 'kurir', 'base' => 5000],
                'expres-1' => ['name' => 'EXPRES', 'service' => 'kurir', 'base' => 50000],
                'expres-2' => ['name' => 'EXPRES', 'service' => 'kurir', 'base' => 100000],
                'hemat' => ['name' => 'HEMAT', 'service' => 'hemat', 'base' => null],
            ],
        ],
        'radarZones' => [],
        'users' => [],
        'transactions' => [],
        'withdrawals' => [],
        'notifications' => [],
    ];
}

function ensureStorage(): void {
    if (!is_dir(BACKUP_DIR) && !mkdir(BACKUP_DIR, 0755, true) && !is_dir(BACKUP_DIR)) {
        respond(500, ['ok' => false, 'error' => 'Tidak dapat membuat folder backup. Periksa izin direktori.']);
    }
    if (!file_exists(DB_FILE)) {
        $initial = defaultInitialDatabase();
        $written = file_put_contents(
            DB_FILE,
            json_encode($initial, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            LOCK_EX
        );
        if ($written === false) {
            respond(500, ['ok' => false, 'error' => 'Tidak dapat membuat db.json. Periksa izin tulis folder.']);
        }
    }
}

function readDatabase(): array {
    ensureStorage();
    $fp = fopen(DB_FILE, 'rb');
    if (!$fp) {
        respond(500, ['ok' => false, 'error' => 'Database db.json tidak dapat dibuka untuk dibaca.']);
    }
    flock($fp, LOCK_SH);
    $raw = stream_get_contents($fp);
    flock($fp, LOCK_UN);
    fclose($fp);

    if (trim((string)$raw) === '') {
        $fallback = defaultInitialDatabase();
        file_put_contents(
            DB_FILE,
            json_encode($fallback, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            LOCK_EX
        );
        return $fallback;
    }

    $data = json_decode((string)$raw, true);
    if (!is_array($data) || !isset($data['users']) || !is_array($data['users'])) {
        respond(500, ['ok' => false, 'error' => 'Format db.json rusak atau struktur users tidak valid.']);
    }
    return $data;
}

function saveDatabase(array $data): array {
    ensureStorage();

    if (!isset($data['users']) || !is_array($data['users'])) {
        respond(422, ['ok' => false, 'error' => 'Format users tidak valid.']);
    }

    $nowMs = (int) floor(microtime(true) * 1000);
    $data['app'] = $data['app'] ?? 'GERCEP DELIVERY Jatibarang Indramayu - Aplikasi Driver';
    $data['schema'] = 'pandawa_json_db_v1';
    $data['updatedAt'] = $nowMs;
    $data['lastEvent'] = is_array($data['lastEvent'] ?? null)
        ? $data['lastEvent']
        : ['type' => 'server-save', 'ts' => $nowMs];
    $data['idMigrations'] = is_array($data['idMigrations'] ?? null) ? $data['idMigrations'] : [];
    $data['appMeta'] = is_array($data['appMeta'] ?? null) ? $data['appMeta'] : defaultInitialDatabase()['appMeta'];
    $data['radarZones'] = is_array($data['radarZones'] ?? null) ? $data['radarZones'] : [];
    $data['transactions'] = is_array($data['transactions'] ?? null) ? $data['transactions'] : [];
    $data['withdrawals'] = is_array($data['withdrawals'] ?? null) ? $data['withdrawals'] : [];
    $data['notifications'] = is_array($data['notifications'] ?? null) ? $data['notifications'] : [];

    $seen = [];
    foreach ($data['users'] as $user) {
        if (!is_array($user) || trim((string)($user['id'] ?? '')) === '') {
            respond(422, ['ok' => false, 'error' => 'Ada data user tanpa ID yang valid.']);
        }
        $id = strtolower(trim((string)$user['id']));
        if (isset($seen[$id])) {
            respond(422, ['ok' => false, 'error' => 'ID user duplikat: ' . $id]);
        }
        $seen[$id] = true;
    }

    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        respond(422, ['ok' => false, 'error' => 'Data tidak dapat diubah menjadi JSON.']);
    }

    $lockPath = __DIR__ . '/db.lock';
    $lock = fopen($lockPath, 'c');
    if (!$lock) {
        respond(500, ['ok' => false, 'error' => 'Tidak dapat mengunci file database.']);
    }
    flock($lock, LOCK_EX);

    if (is_file(DB_FILE) && filesize(DB_FILE) > 0) {
        $backupName = BACKUP_DIR . '/db-' . date('Ymd-His') . '-' . substr(bin2hex(random_bytes(4)), 0, 8) . '.json';
        @copy(DB_FILE, $backupName);
    }

    $tmp = DB_FILE . '.tmp.' . getmypid();
    $written = file_put_contents($tmp, $json, LOCK_EX);
    if ($written === false || !rename($tmp, DB_FILE)) {
        @unlink($tmp);
        flock($lock, LOCK_UN);
        fclose($lock);
        respond(500, ['ok' => false, 'error' => 'Gagal menyimpan db.json. Periksa izin folder hosting.']);
    }

    flock($lock, LOCK_UN);
    fclose($lock);

    $backups = glob(BACKUP_DIR . '/db-*.json') ?: [];
    rsort($backups);
    foreach (array_slice($backups, 30) as $old) {
        @unlink($old);
    }

    return $data;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? '';

if ($method === 'GET' && $action === 'load') {
    requireLogin();
    respond(200, readDatabase());
}

if ($method === 'POST' && $action === 'logout') {
    validateSameOrigin();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], '', $params['secure'], $params['httponly']);
    }
    session_destroy();
    respond(200, ['ok' => true, 'message' => 'Logout berhasil.']);
}

if ($method === 'POST' && $action === 'login') {
    validateSameOrigin();
    $length = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($length > 8192) {
        respond(413, ['ok' => false, 'error' => 'Data login terlalu besar.']);
    }
    $raw = file_get_contents('php://input');
    $credentials = json_decode((string)$raw, true);
    if (!is_array($credentials)) {
        respond(400, ['ok' => false, 'error' => 'Format data login tidak valid.']);
    }

    $loginId = trim((string)($credentials['id'] ?? ''));
    $loginPin = (string)($credentials['pin'] ?? '');
    if ($loginId === '' || $loginPin === '') {
        respond(422, ['ok' => false, 'error' => 'User ID dan password wajib diisi.']);
    }

    $database = readDatabase();
    $matchedUser = null;
    foreach ($database['users'] as $user) {
        if (!is_array($user)) continue;
        $storedId = trim((string)($user['id'] ?? ''));
        $storedPin = (string)($user['pin'] ?? '');
        if ($storedId !== '' && strcasecmp($storedId, $loginId) === 0 && hash_equals($storedPin, $loginPin)) {
            $matchedUser = $user;
            break;
        }
    }

    if ($matchedUser === null) {
        respond(401, ['ok' => false, 'error' => 'User ID atau password tidak cocok dengan db.json.']);
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (string)$matchedUser['id'];
    $_SESSION['user_role'] = (string)($matchedUser['role'] ?? 'user');
    $_SESSION['last_activity'] = time();

    respond(200, [
        'ok' => true,
        'user' => $matchedUser,
        'updatedAt' => (int)($database['updatedAt'] ?? 0),
    ]);
}

if ($method === 'POST' && $action === 'save') {
    validateSameOrigin();
    requireLogin();
    $length = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($length > MAX_BODY_BYTES) {
        respond(413, ['ok' => false, 'error' => 'Ukuran data terlalu besar.']);
    }
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        respond(400, ['ok' => false, 'error' => 'Body JSON kosong.']);
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        respond(400, ['ok' => false, 'error' => 'JSON tidak valid.']);
    }
    $saved = saveDatabase($data);
    respond(200, [
        'ok' => true,
        'updatedAt' => $saved['updatedAt'],
        'message' => 'Database berhasil disimpan.',
    ]);
}

if ($method === 'OPTIONS') {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(204);
    exit;
}

respond(405, ['ok' => false, 'error' => 'Metode atau action tidak didukung.']);