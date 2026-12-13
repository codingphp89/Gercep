<?php
declare(strict_types=1);

/**
 * GERCEP DELIVERY JSON API
 * Compatible with index.html's existing contract:
 *   GET  api.php?action=load
 *   POST api.php?action=save   (JSON body)
 *
 * IMPORTANT:
 * This API is intended to run on the same-origin hosting as index.html.
 * Configure HTTPS. The app's current client-side login is not server-side
 * authentication; do not treat it as a secure public production login.
 */

const DB_FILE = __DIR__ . '/db.json';
const BACKUP_DIR = __DIR__ . '/backups';
const MAX_BODY_BYTES = 15 * 1024 * 1024;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

function respond(int $status, array $payload): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function ensureStorage(): void {
    if (!is_dir(BACKUP_DIR) && !mkdir(BACKUP_DIR, 0750, true) && !is_dir(BACKUP_DIR)) {
        respond(500, ['ok' => false, 'error' => 'Tidak dapat membuat folder backup.']);
    }
    if (!file_exists(DB_FILE)) {
        $initial = [
            'app' => 'GERCEP DELIVERY',
            'schema' => 'pandawa_json_db_v1',
            'updatedAt' => (int) floor(microtime(true) * 1000),
            'lastEvent' => ['type' => 'server-init', 'ts' => (int) floor(microtime(true) * 1000)],
            'idMigrations' => [],
            'appMeta' => new stdClass(),
            'radarZones' => [],
            'users' => [],
            'transactions' => [],
            'withdrawals' => [],
            'notifications' => []
        ];
        file_put_contents(DB_FILE, json_encode($initial, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }
}

function readDatabase(): array {
    ensureStorage();
    $fp = fopen(DB_FILE, 'rb');
    if (!$fp) respond(500, ['ok' => false, 'error' => 'Database tidak dapat dibaca.']);
    flock($fp, LOCK_SH);
    $raw = stream_get_contents($fp);
    flock($fp, LOCK_UN);
    fclose($fp);

    $data = json_decode((string)$raw, true);
    if (!is_array($data) || !isset($data['users']) || !is_array($data['users'])) {
        respond(500, ['ok' => false, 'error' => 'Format db.json rusak atau tidak valid.']);
    }
    return $data;
}

function saveDatabase(array $data): array {
    ensureStorage();

    if (!isset($data['users']) || !is_array($data['users'])) {
        respond(422, ['ok' => false, 'error' => 'Format users tidak valid.']);
    }

    // Preserve the fields expected by the existing app and normalize arrays.
    $data['schema'] = 'pandawa_json_db_v1';
    $data['updatedAt'] = (int) floor(microtime(true) * 1000);
    $data['lastEvent'] = $data['lastEvent'] ?? ['type' => 'server-save', 'ts' => $data['updatedAt']];
    $data['idMigrations'] = is_array($data['idMigrations'] ?? null) ? $data['idMigrations'] : [];
    $data['radarZones'] = is_array($data['radarZones'] ?? null) ? $data['radarZones'] : [];
    $data['transactions'] = is_array($data['transactions'] ?? null) ? $data['transactions'] : [];
    $data['withdrawals'] = is_array($data['withdrawals'] ?? null) ? $data['withdrawals'] : [];
    $data['notifications'] = is_array($data['notifications'] ?? null) ? $data['notifications'] : [];

    // Reject malformed or duplicate user IDs.
    $seen = [];
    foreach ($data['users'] as $user) {
        if (!is_array($user) || trim((string)($user['id'] ?? '')) === '') {
            respond(422, ['ok' => false, 'error' => 'Ada data user tanpa ID yang valid.']);
        }
        $id = strtolower(trim((string)$user['id']));
        if (isset($seen[$id])) respond(422, ['ok' => false, 'error' => 'ID user duplikat: ' . $id]);
        $seen[$id] = true;
    }

    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) respond(422, ['ok' => false, 'error' => 'Data tidak dapat diubah menjadi JSON.']);

    $lockPath = __DIR__ . '/db.lock';
    $lock = fopen($lockPath, 'c');
    if (!$lock) respond(500, ['ok' => false, 'error' => 'Tidak dapat mengunci database.']);
    flock($lock, LOCK_EX);

    // Keep a rolling timestamped backup before replacing the database.
    if (is_file(DB_FILE) && filesize(DB_FILE) > 0) {
        $backupName = BACKUP_DIR . '/db-' . date('Ymd-His') . '-' . substr(bin2hex(random_bytes(4)), 0, 8) . '.json';
        @copy(DB_FILE, $backupName);
    }

    $tmp = DB_FILE . '.tmp';
    $written = file_put_contents($tmp, $json, LOCK_EX);
    if ($written === false || !rename($tmp, DB_FILE)) {
        @unlink($tmp);
        flock($lock, LOCK_UN);
        fclose($lock);
        respond(500, ['ok' => false, 'error' => 'Gagal menyimpan db.json. Periksa izin folder hosting.']);
    }

    flock($lock, LOCK_UN);
    fclose($lock);

    // Limit backup count to the newest 30 files.
    $backups = glob(BACKUP_DIR . '/db-*.json') ?: [];
    rsort($backups);
    foreach (array_slice($backups, 30) as $old) @unlink($old);

    return $data;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? '';

if ($method === 'GET' && $action === 'load') {
    respond(200, readDatabase());
}

if ($method === 'POST' && $action === 'login') {
    $length = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($length > 4096) respond(413, ['ok' => false, 'error' => 'Data login terlalu besar.']);
    $raw = file_get_contents('php://input');
    $credentials = json_decode((string)$raw, true);
    if (!is_array($credentials)) respond(400, ['ok' => false, 'error' => 'Format data login tidak valid.']);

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

    respond(200, ['ok' => true, 'user' => $matchedUser, 'updatedAt' => (int)($database['updatedAt'] ?? 0)]);
}

if ($method === 'POST' && $action === 'save') {
    $length = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($length > MAX_BODY_BYTES) respond(413, ['ok' => false, 'error' => 'Ukuran data terlalu besar.']);
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') respond(400, ['ok' => false, 'error' => 'Body JSON kosong.']);
    $data = json_decode($raw, true);
    if (!is_array($data)) respond(400, ['ok' => false, 'error' => 'JSON tidak valid.']);
    $saved = saveDatabase($data);
    respond(200, ['ok' => true, 'updatedAt' => $saved['updatedAt'], 'message' => 'Database berhasil disimpan.']);
}

if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

respond(405, ['ok' => false, 'error' => 'Metode atau action tidak didukung.']);
