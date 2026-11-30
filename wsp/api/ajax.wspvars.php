<?php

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

if (!session_start(['read_and_close' => $method === 'GET'])) {
    $respond(500, ['ok' => false, 'error' => 'session_unavailable']);
}
if (empty($_SESSION['wspvars']['usevar']) || empty($_SESSION['wspvars']['userid'])) {
    $respond(401, ['ok' => false, 'error' => 'not_authenticated']);
}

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

    $_SESSION['wspvars'][$name] = $request['value'];
    if (!session_write_close()) {
        $respond(500, ['ok' => false, 'error' => 'save_failed']);
    }
}

$respond(200, [
    'ok' => true,
    'name' => $name,
    'stored' => array_key_exists($name, $_SESSION['wspvars']),
    'value' => $_SESSION['wspvars'][$name] ?? null,
    'updated' => $method === 'POST',
]);
