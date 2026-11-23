<?php
header('Content-Type: application/json');
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

function ensure_departments_table(mysqli $mysqli): bool {
    $sql = "CREATE TABLE IF NOT EXISTS departments (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(128) NOT NULL UNIQUE,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    )";
    return (bool) $mysqli->query($sql);
}

start_admin_session();
$adminUid = $_SESSION['admin_uid'] ?? null;
$isMaster = is_master_admin();

if (!$adminUid) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

if (!ensure_departments_table($mysqli)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Departments table unavailable']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    // List all departments - any admin can read
    $result = $mysqli->query("SELECT id, name, created_at FROM departments ORDER BY name ASC");
    $rows = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
        $result->free();
    }
    echo json_encode(['ok' => true, 'data' => $rows]);
    exit;
}

if ($method === 'POST') {
    // Add a department - master admin only
    if (!$isMaster) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Master card required']);
        exit;
    }
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    if (!is_array($data) || empty(trim($data['name'] ?? ''))) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Department name is required']);
        exit;
    }
    $name = trim($data['name']);
    $stmt = $mysqli->prepare("INSERT INTO departments (name) VALUES (?)");
    if (!$stmt) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'DB prepare failed']);
        exit;
    }
    $stmt->bind_param('s', $name);
    if (!$stmt->execute()) {
        if ($mysqli->errno === 1062) {
            http_response_code(409);
            echo json_encode(['ok' => false, 'error' => 'Department already exists']);
        } else {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'DB insert failed']);
        }
        $stmt->close();
        exit;
    }
    $id = $mysqli->insert_id;
    $stmt->close();
    echo json_encode(['ok' => true, 'id' => $id, 'name' => $name]);
    exit;
}

if ($method === 'DELETE') {
    // Delete a department - master admin only
    if (!$isMaster) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Master card required']);
        exit;
    }
    $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
    if (!$id) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Department id is required']);
        exit;
    }
    $stmt = $mysqli->prepare("DELETE FROM departments WHERE id = ?");
    if (!$stmt) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'DB prepare failed']);
        exit;
    }
    $stmt->bind_param('i', $id);
    if (!$stmt->execute()) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'DB delete failed']);
        $stmt->close();
        exit;
    }
    $deleted = $stmt->affected_rows;
    $stmt->close();
    if ($deleted === 0) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Department not found']);
        exit;
    }
    echo json_encode(['ok' => true, 'deleted' => $deleted]);
    exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
