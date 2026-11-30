<?php

function wspStartSession(): bool
{
    return session_status() === PHP_SESSION_ACTIVE || session_start([
        'use_strict_mode' => 1,
        'use_only_cookies' => 1,
        'cookie_httponly' => 1,
        'cookie_samesite' => 'Lax',
        'cookie_secure' => wspUsesHttps(),
    ]);
}

function wspUsesHttps(): bool
{
    $https = strtolower($_SERVER['HTTPS'] ?? '');
    return ($https !== '' && $https !== 'off' && $https !== '0')
        || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
}

function wspIsSameOriginRequest(): bool
{
    $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? null;
    if ($site !== null && $site !== 'same-origin') {
        return false;
    }

    $source = $_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? null;
    if ($source === null) {
        return $site === 'same-origin';
    }

    $scheme = wspUsesHttps() ? 'https' : 'http';
    $target = parse_url($scheme . '://' . ($_SERVER['HTTP_HOST'] ?? ''));
    $origin = parse_url($source);
    $defaultPort = $scheme === 'https' ? 443 : 80;

    return isset($target['host'], $origin['host'], $origin['scheme'])
        && strtolower($origin['scheme']) === $scheme
        && strcasecmp($target['host'], $origin['host']) === 0
        && ($target['port'] ?? $defaultPort) === ($origin['port'] ?? $defaultPort);
}

function wspRejectForeignRequest(): void
{
    if (!wspIsSameOriginRequest()) {
        http_response_code(403);
        exit;
    }
}

function wspActiveUserType(): int
{
    $userId = (int) ($_SESSION['wspvars']['userid'] ?? 0);
    $token = $_SESSION['wspvars']['usevar'] ?? '';
    if ($userId < 1 || !is_string($token) || !preg_match('/\A[a-f0-9]{32}\z/', $token)) {
        return 0;
    }

    $credentials = __DIR__ . '/dbaccess.inc.php';
    if (!is_file($credentials)) {
        return 0;
    }

    require_once __DIR__ . '/globalvars.inc.php';
    require_once __DIR__ . '/funcs.inc.php';
    try {
        require_once $credentials;
        $cutoff = time() - 3600;
        $result = doSQL(
            "SELECT r.`usertype`, r.`rights`, r.`idrights`"
            . " FROM `security` s JOIN `restrictions` r ON r.`rid` = s.`userid`"
            . " WHERE s.`userid` = $userId AND s.`usevar` = '$token' AND s.`timevar` >= $cutoff"
        );
        if ($result['num'] !== 1) {
            return 0;
        }
        $account = $result['set'][0];
        $version = wspRightsVersion($account);
        if (!hash_equals($version, $_SESSION['wspvars']['rightsVersion'] ?? '')) {
            return 0;
        }

        return (int) $account['usertype'];
    } catch (mysqli_sql_exception $error) {
        error_log('WSP could not check the active session against the database.');
        return 0;
    }
}

function wspRightsVersion(array $account): string
{
    return hash('sha256', serialize([
        (int) $account['usertype'], $account['rights'], $account['idrights'],
    ]));
}

function wspRequireAjaxSession(): void
{
    header('Cache-Control: no-store');
    if (!wspStartSession() || ($userType = wspActiveUserType()) < 1) {
        http_response_code(401);
        exit;
    }

    wspRejectForeignRequest();
    $_SESSION['wspvars']['usertype'] = $userType;
}

function wspVerifyPassword(string $password, string $stored): bool
{
    if (preg_match('/\A[a-f0-9]{32}\z/', $stored)) {
        return hash_equals($stored, md5($password));
    }

    return password_verify(hash('sha256', $password), $stored);
}

function wspHashPassword(string $password): string
{
    // Hash the full input first so bcrypt's input limit cannot truncate a password.
    return password_hash(hash('sha256', $password), PASSWORD_BCRYPT);
}

function wspPreparePasswordStorage(): bool
{
    $column = doSQL("SHOW COLUMNS FROM `restrictions` LIKE 'pass'");
    $type = $column['set'][0]['Type'] ?? '';
    if (preg_match('/\Avarchar\((\d+)\)\z/i', $type, $matches)) {
        if ((int) $matches[1] >= 60) {
            return true;
        }

        return doSQL("ALTER TABLE `restrictions` MODIFY `pass` VARCHAR(255) NOT NULL DEFAULT ''")['res'];
    }

    return in_array(strtolower($type), ['text', 'mediumtext', 'longtext'], true);
}

function wspUpgradePassword(int $id, string $password, string $stored): void
{
    if (preg_match('/\A[a-f0-9]{32}\z/', $stored) && wspPreparePasswordStorage()) {
        $hash = escapeSQL(wspHashPassword($password));
        doSQL("UPDATE `restrictions` SET `pass` = '$hash' WHERE `rid` = $id AND BINARY `pass` = '$stored'");
    }
}

function wspForbid(): void
{
    http_response_code(403);
    exit;
}

function wspCanAccessPages(string $area, array $pageIds, bool $createOrDelete = false): bool
{
    if ((int) ($_SESSION['wspvars']['usertype'] ?? 0) === 1) {
        return true;
    }

    $rights = $_SESSION['wspvars']['rights'] ?? [];
    $mode = (int) ($rights[$area] ?? 0);
    if ($mode === 1 || ($mode === 3 && !$createOrDelete)) {
        return true;
    }

    $scope = $mode === 15 && $area === 'contents' ? 'sitestructure' : $area;
    $allowed = array_map('intval', (array) ($rights[$scope . '_array'] ?? []));
    if (in_array($mode, [7, 15], true) && ($root = ($allowed[0] ?? 0)) > 0) {
        $allowed = array_merge([$root], returnIDRoot($root));
    } elseif (!in_array($mode, $createOrDelete ? [2] : [2, 4], true)) {
        return false;
    }

    return $pageIds !== [] && !in_array(0, $pageIds, true) && !array_diff($pageIds, $allowed);
}

function wspRequirePageAccess(string $area, array $pageIds, bool $createOrDelete = false): void
{
    if (!wspCanAccessPages($area, $pageIds, $createOrDelete)) {
        wspForbid();
    }
}

function wspRequireContentAccess(int $contentId, bool $createOrDelete = false): void
{
    $pageId = (int) doResultSQL("SELECT `mid` FROM `content` WHERE `cid` = $contentId");
    wspRequirePageAccess('contents', [$pageId], $createOrDelete);
}

function wspRequireMediaFolder(string $folder): string
{
    $folder = '/' . trim($folder, '/');
    if (!preg_match('~^/media/([a-z]+)(?:/|$)~D', $folder, $matches)
        || strpbrk($folder, "\\:\0") !== false || array_intersect(['.', '..'], explode('/', $folder))) {
        wspForbid();
    }

    $base = '/media/' . $matches[1];
    $rights = $_SESSION['wspvars']['rights'] ?? [];
    $right = (string) ($rights[$matches[1] === 'screen' ? 'design' : $matches[1] . 'folder'] ?? '');
    if ((int) ($_SESSION['wspvars']['usertype'] ?? 0) !== 1 && !in_array($right, ['1', '/'], true)) {
        $allowed = '/' . trim($right, '/');
        if ($allowed !== $base && !str_starts_with($allowed, $base . '/')) {
            $allowed = $base . $allowed;
        }
        if ($right === '' || $right === '0' || ($folder !== $allowed && !str_starts_with($folder, $allowed . '/'))) {
            wspForbid();
        }
    }

    $path = rtrim($_SERVER['DOCUMENT_ROOT'], '/') . '/' . trim($_SESSION['wspvars']['wspbasediradd'] ?? '', '/');
    $path = rtrim($path, '/');
    foreach (explode('/', ltrim($folder, '/')) as $part) {
        $path .= '/' . $part;
        if (is_link($path)) {
            wspForbid();
        }
    }

    return $base;
}
