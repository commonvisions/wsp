<?php

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}

if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') {
    http_response_code(403);
    exit;
}

session_start();
if (empty($_SESSION['wspvars']['usevar']) || empty($_SESSION['wspvars']['userid'])) {
    http_response_code(401);
    exit;
}

$mode = $_POST['darkmode'] ?? '';
if (!in_array($mode, ['false', 'true', 'null'], true)) {
    http_response_code(400);
    exit;
}

$_SESSION['wspvars']['darkmode'] = match ($mode) {
    'false' => false,
    'true' => true,
    'null' => null,
};
session_write_close();
http_response_code(204);
