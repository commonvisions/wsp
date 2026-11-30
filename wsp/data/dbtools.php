<?php
/** Display the structure XML for a table in the active WSP database. */
require_once __DIR__ . '/include/requestsecurity.inc.php';
wspStartSession();

$isAdmin = wspActiveUserType() === 1;
$hasModuleRights = isset($_SESSION['wspvars']['rights']['modules']) && (int)$_SESSION['wspvars']['rights']['modules'] > 0;
if (!$isAdmin && (!$hasModuleRights || wspActiveUserType() < 1)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    exit("Zugriff verweigert. Bitte mit einem WSP-Konto mit Modulrechten anmelden.\n");
}

$table = isset($_GET['table']) ? (string)$_GET['table'] : (isset($_GET['tabelle']) ? (string)$_GET['tabelle'] : '');
if ($table === '') {
    http_response_code(400);
    header('Content-Type: text/plain; charset=UTF-8');
    exit("Tabellenname fehlt. Verwende ?table=tabellenname.\n");
}

try {
    require_once __DIR__ . DIRECTORY_SEPARATOR . 'include' . DIRECTORY_SEPARATOR . 'funcs.inc.php';
    require_once __DIR__ . DIRECTORY_SEPARATOR . 'include' . DIRECTORY_SEPARATOR . 'dbaccess.inc.php';
    require_once __DIR__ . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'dbtools.inc.php';

    $connection = $GLOBALS['wspDatabaseConnection'] ?? null;
    if (!$connection instanceof mysqli) throw new RuntimeException('Keine aktive WSP-Datenbankverbindung.');

    $dbTools = new dbTools($connection);
    $xml = $dbTools->tableToXml($table);
    if ($xml === false) {
        http_response_code(400);
        header('Content-Type: text/plain; charset=UTF-8');
        exit($dbTools->getLastError() . "\n");
    }

    header('Content-Type: application/xml; charset=UTF-8');
    echo $xml;
} catch (Throwable $error) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "Die Tabellenstruktur konnte nicht geladen werden.\n";
}
