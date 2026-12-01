<?php

require_once __DIR__ . '/../data/include/requestsecurity.inc.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

$respond = static function (int $status, array $data): never {
    http_response_code($status);
    echo json_encode($data, JSON_THROW_ON_ERROR);
    exit;
};

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    $respond(405, ['ok' => false, 'error' => 'method_not_allowed']);
}

if ($method === 'POST' && ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') {
    $respond(403, ['ok' => false, 'error' => 'request_not_allowed']);
}

if (!wspStartSession()) {
    $respond(500, ['ok' => false, 'error' => 'session_unavailable']);
}
if (wspActiveUserType() < 1) {
    $respond(401, ['ok' => false, 'error' => 'not_authenticated']);
}

require_once __DIR__ . '/../data/include/wspuserproperties.inc.php';

$userId = (int) $_SESSION['wspvars']['userid'];
$validators = [
    'darkmode' => static fn(mixed $value): bool => $value === null || is_bool($value),
];

$request = $_GET;
if ($method === 'POST') {
    $request = json_decode(file_get_contents('php://input'), true);
    if (!is_array($request)) {
        $respond(400, ['ok' => false, 'error' => 'invalid_json']);
    }
}

$name = $request['name'] ?? null;
if (!is_string($name) || !isset($validators[$name])) {
    $respond(400, ['ok' => false, 'error' => 'unknown_setting']);
}

if ($method === 'POST') {
    if (!array_key_exists('value', $request) || !$validators[$name]($request['value'])) {
        $respond(422, ['ok' => false, 'error' => 'invalid_value']);
    }

    if (!wspSaveUserProperty($userId, $name, $request['value'])) {
        $respond(500, ['ok' => false, 'error' => 'save_failed']);
    }

    $_SESSION['wspvars'][$name] = $request['value'];
    if (!session_write_close()) {
        $respond(500, ['ok' => false, 'error' => 'save_failed']);
    }
} else {
    $property = wspReadUserProperty($userId, $name, fallbackToDefault: true);
    if ($property === null) {
        $respond(500, ['ok' => false, 'error' => 'read_failed']);
    }
    if ($property !== []) {
        $value = json_decode((string) $property['varvalue'], true);
        if (json_last_error() !== JSON_ERROR_NONE || !$validators[$name]($value)) {
            $respond(500, ['ok' => false, 'error' => 'invalid_stored_value']);
        }
        $_SESSION['wspvars'][$name] = $value;
    }
}

$respond(200, [
    'ok' => true,
    'name' => $name,
    'stored' => array_key_exists($name, $_SESSION['wspvars']),
    'value' => $_SESSION['wspvars'][$name] ?? null,
    'updated' => $method === 'POST',
]);
