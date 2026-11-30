<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
/** Install or update the module whose Composer project invokes this script. */
$modulesDirectory = realpath(__DIR__);
$moduleDirectory = getcwd();
$resolvedModuleDirectory = realpath($moduleDirectory);
if ($modulesDirectory === false || $resolvedModuleDirectory === false || dirname($resolvedModuleDirectory) !== $modulesDirectory) {
    throw new RuntimeException('Run this script from a module directory directly under wsp/modules.');
}
$moduleDirectory = $resolvedModuleDirectory;
$moduleName = basename($moduleDirectory);
$wspRoot = dirname(__DIR__);
$workspaceRoot = dirname($wspRoot);

$copyTree = function (string $source, string $target) use (&$copyTree): void {
    if (!is_dir($source)) {
        throw new RuntimeException("Required module directory does not exist: {$source}");
    }
    if (!is_dir($target) && !mkdir($target, 0775, true) && !is_dir($target)) {
        throw new RuntimeException("Could not create destination directory: {$target}");
    }
    $entries = scandir($source);
    if ($entries === false) throw new RuntimeException("Could not read module directory: {$source}");
    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..') continue;
        $sourcePath = $source . DIRECTORY_SEPARATOR . $entry;
        $targetPath = $target . DIRECTORY_SEPARATOR . $entry;
        if (is_dir($sourcePath)) {
            $copyTree($sourcePath, $targetPath);
        } elseif (!copy($sourcePath, $targetPath)) {
            throw new RuntimeException("Could not copy {$sourcePath} to {$targetPath}");
        }
    }
};

$moduleDataTarget = $wspRoot . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . $moduleName;
$publicDataTarget = $workspaceRoot . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . $moduleName;
$copyTree($moduleDirectory . DIRECTORY_SEPARATOR . 'modules', $moduleDataTarget);
$copyTree($moduleDirectory . DIRECTORY_SEPARATOR . 'public', $publicDataTarget);
$copyTree($moduleDirectory . DIRECTORY_SEPARATOR . 'interpreter', $wspRoot . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'interpreter');
fwrite(STDOUT, "Copied module files for {$moduleName}.\n");

$structureFile = $moduleDirectory . DIRECTORY_SEPARATOR . 'postinstall' . DIRECTORY_SEPARATOR . 'structure.xml';
$dbAccess = $wspRoot . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'include' . DIRECTORY_SEPARATOR . 'dbaccess.inc.php';
$funcs = $wspRoot . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'include' . DIRECTORY_SEPARATOR . 'funcs.inc.php';
$dbToolsFile = $wspRoot . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'dbtools.inc.php';
foreach ([$dbAccess, $funcs] as $requiredFile) {
    if (!is_file($requiredFile)) throw new RuntimeException("Required WSP file not found: {$requiredFile}");
}

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once $funcs;
require_once $dbAccess;
$connection = $GLOBALS['wspDatabaseConnection'] ?? null;
if (!$connection instanceof mysqli) throw new RuntimeException('Could not establish the WSP database connection.');

if (is_file($structureFile)) {
    if (!is_file($dbToolsFile)) throw new RuntimeException("Required WSP file not found: {$dbToolsFile}");
    require_once $dbToolsFile;
    $dbTools = new dbTools($connection);
    $result = $dbTools->applyStructure(file_get_contents($structureFile));
    if (!$result['success']) {
        throw new RuntimeException("Database structure import failed for {$moduleName}:\n- " . implode("\n- ", $result['errors']));
    }
    foreach ($result['actions'] as $action) fwrite(STDOUT, $action . "\n");
    fwrite(STDOUT, "Imported structure for {$moduleName}.\n");
}

$composerFile = $moduleDirectory . DIRECTORY_SEPARATOR . 'composer.json';
if (!is_file($composerFile)) throw new RuntimeException("composer.json not found: {$composerFile}");
$composerData = json_decode((string)file_get_contents($composerFile), true);
if (!is_array($composerData)) throw new RuntimeException('composer.json is not valid JSON.');
$wspMetadata = $composerData['extra']['wsp'] ?? [];
if (!is_array($wspMetadata)) throw new RuntimeException('composer.json extra.wsp must be an object.');

$versionProcess = proc_open(
    ['git', 'rev-parse', '--short', 'HEAD'],
    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
    $versionPipes,
    $moduleDirectory
);
if (!is_resource($versionProcess)) throw new RuntimeException('Could not determine the module commit version.');
fclose($versionPipes[0]);
$commitVersion = trim((string)stream_get_contents($versionPipes[1]));
$versionError = trim((string)stream_get_contents($versionPipes[2]));
fclose($versionPipes[1]);
fclose($versionPipes[2]);
$versionExitCode = proc_close($versionProcess);
if ($versionExitCode !== 0 || !preg_match('/^[a-f0-9]{7,40}$/i', $commitVersion)) {
    throw new RuntimeException('Could not determine the module commit version: ' . $versionError);
}

$normalizeFlag = static function ($value, string $key): ?int {
    if ($value === null) return null;
    if (is_bool($value)) return $value ? 1 : 0;
    if (is_int($value) && ($value === 0 || $value === 1)) return $value;
    if (is_string($value)) {
        $value = strtolower(trim($value));
        if (in_array($value, ['1', 'true', 'yes', 'on'], true)) return 1;
        if (in_array($value, ['0', 'false', 'no', 'off'], true)) return 0;
    }
    throw new RuntimeException("extra.wsp.{$key} must be a boolean or integer 0/1.");
};

$guid = $wspMetadata['guid'] ?? null;
if ($guid !== null) {
    if (!is_string($guid)) throw new RuntimeException('extra.wsp.guid must be a string or null.');
    $guid = trim($guid);
    if ($guid === '') $guid = null;
}

$metadataName = $wspMetadata['name'] ?? null;
if ($metadataName !== null && (!is_string($metadataName) || trim($metadataName) === '')) {
    $metadataName = null;
}
if ($metadataName !== null) $metadataName = trim($metadataName);

$dependencies = $wspMetadata['dependencies'] ?? null;
if ($dependencies !== null) {
    if (is_array($dependencies) || is_object($dependencies)) {
        $dependencies = json_encode($dependencies, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    } elseif (!is_string($dependencies)) {
        throw new RuntimeException('extra.wsp.dependencies must be an array, object, string, or null.');
    }
}

$provided = [
    'name' => $metadataName,
    'version' => $commitVersion,
    'guid' => $guid,
    'dependencies' => $dependencies,
    'isparser' => array_key_exists('isParser', $wspMetadata) ? $normalizeFlag($wspMetadata['isParser'], 'isParser') : null,
    'iscmsmodul' => array_key_exists('isModule', $wspMetadata)
        ? $normalizeFlag($wspMetadata['isModule'], 'isModule')
        : (array_key_exists('isCmsModule', $wspMetadata) ? $normalizeFlag($wspMetadata['isCmsModule'], 'isCmsModule') : null),
    'ismenu' => array_key_exists('isMenu', $wspMetadata) ? $normalizeFlag($wspMetadata['isMenu'], 'isMenu') : null,
];

$bindValues = static function (mysqli_stmt $statement, string $types, array &$values): void {
    $arguments = [$types];
    foreach ($values as &$value) $arguments[] = &$value;
    call_user_func_array([$statement, 'bind_param'], $arguments);
};

$findModuleId = static function (mysqli $connection, string $column, string $value) use ($bindValues): ?int {
    if (!in_array($column, ['guid', 'name'], true)) throw new LogicException('Invalid module lookup column.');
    $statement = $connection->prepare("SELECT `id` FROM `wspmodules` WHERE `{$column}` = ? ORDER BY `id` LIMIT 1");
    if (!$statement) throw new RuntimeException('Could not prepare wspmodules lookup: ' . $connection->error);
    $values = [$value];
    $bindValues($statement, 's', $values);
    if (!$statement->execute()) throw new RuntimeException('Could not read wspmodules: ' . $statement->error);
    $statement->bind_result($id);
    $found = $statement->fetch();
    $statement->close();
    return $found ? (int)$id : null;
};

$moduleId = null;
if ($guid !== null) $moduleId = $findModuleId($connection, 'guid', $guid);
$lookupName = $metadataName ?? $moduleName;
if ($moduleId === null) $moduleId = $findModuleId($connection, 'name', $lookupName);

if ($moduleId === null) {
    $insertValues = [
        $metadataName ?? $moduleName,
        $commitVersion,
        $guid,
        $dependencies ?? '[]',
        $provided['isparser'] ?? 0,
        $provided['iscmsmodul'] ?? 0,
        $provided['ismenu'] ?? 0,
    ];
    $statement = $connection->prepare('INSERT INTO `wspmodules` (`name`, `version`, `guid`, `dependencies`, `isparser`, `iscmsmodul`, `ismenu`) VALUES (?, ?, ?, ?, ?, ?, ?)');
    if (!$statement) throw new RuntimeException('Could not prepare wspmodules insert: ' . $connection->error);
    $bindValues($statement, 'ssssiii', $insertValues);
    if (!$statement->execute()) throw new RuntimeException('Could not insert wspmodules row: ' . $statement->error);
    $statement->close();
    fwrite(STDOUT, "Registered {$moduleName} in wspmodules.\n");
} else {
    $updateValues = [
        $provided['name'],
        $provided['version'],
        $provided['guid'],
        $provided['dependencies'],
        $provided['isparser'],
        $provided['iscmsmodul'],
        $provided['ismenu'],
        $moduleId,
    ];
    $statement = $connection->prepare('UPDATE `wspmodules` SET `name` = COALESCE(?, `name`), `version` = COALESCE(?, `version`), `guid` = COALESCE(?, `guid`), `dependencies` = COALESCE(?, `dependencies`), `isparser` = COALESCE(?, `isparser`), `iscmsmodul` = COALESCE(?, `iscmsmodul`), `ismenu` = COALESCE(?, `ismenu`) WHERE `id` = ?');
    if (!$statement) throw new RuntimeException('Could not prepare wspmodules update: ' . $connection->error);
    $bindValues($statement, 'ssssiiii', $updateValues);
    if (!$statement->execute()) throw new RuntimeException('Could not update wspmodules row: ' . $statement->error);
    $statement->close();
    fwrite(STDOUT, "Updated {$moduleName} in wspmodules.\n");
}
