<?php
/*
 * GERCEP DELIVERY - JSON API
 * Requires PHP hosting. Place api.php and db.json in the same folder.
 * IMPORTANT: Replace CHANGE_THIS_WITH_A_LONG_RANDOM_SECRET.
 * Do not expose a write API without authentication.
 */
declare(strict_types=1);

const API_TOKEN = 'CHANGE_THIS_WITH_A_LONG_RANDOM_SECRET';
const DB_FILE = __DIR__ . '/db.json';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function respond(int $status, array $payload): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function read_db(): array {
    if (!file_exists(DB_FILE)) {
        $initial = ['users' => [], 'orders' => [], 'notifications' => [], 'withdrawals' => [], 'updatedAt' => gmdate('c')];
        file_put_contents(DB_FILE, json_encode($initial, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
        return $initial;
    }
    $raw = file_get_contents(DB_FILE);
    $data = json_decode($raw === false ? '' : $raw, true);
    if (!is_array($data)) {
        respond(500, ['ok' => false, 'error' => 'db.json bukan JSON yang valid']);
    }
    return $data;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'OPTIONS') {
    header('Allow: GET, POST, OPTIONS');
    http_response_code(204);
    exit;
}

if ($method === 'GET') {
    $data = read_db();
    respond(200, ['ok' => true, 'data' => $data]);
}

if ($method === 'POST') {
    $token = $_SERVER['HTTP_X_GERCEP_TOKEN'] ?? '';
    if (!hash_equals(API_TOKEN, $token) || API_TOKEN === 'CHANGE_THIS_WITH_A_LONG_RANDOM_SECRET') {
        respond(401, ['ok' => false, 'error' => 'Token API belum dikonfigurasi atau tidak valid']);
    }

    $raw = file_get_contents('php://input');
    $incoming = json_decode($raw === false ? '' : $raw, true);
    if (!is_array($incoming)) {
        respond(400, ['ok' => false, 'error' => 'Body harus berupa objek JSON']);
    }

    $incoming['updatedAt'] = gmdate('c');
    $json = json_encode($incoming, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        respond(400, ['ok' => false, 'error' => 'Gagal membentuk JSON']);
    }

    $fp = fopen(DB_FILE, 'c+');
    if ($fp === false) respond(500, ['ok' => false, 'error' => 'Tidak dapat membuka db.json']);
    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        respond(503, ['ok' => false, 'error' => 'Database sedang digunakan']);
    }
    ftruncate($fp, 0);
    rewind($fp);
    $written = fwrite($fp, $json);
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);

    if ($written === false || $written !== strlen($json)) {
        respond(500, ['ok' => false, 'error' => 'Gagal menyimpan db.json']);
    }
    respond(200, ['ok' => true, 'updatedAt' => $incoming['updatedAt']]);
}

header('Allow: GET, POST, OPTIONS');
respond(405, ['ok' => false, 'error' => 'Method tidak didukung']);
?>
