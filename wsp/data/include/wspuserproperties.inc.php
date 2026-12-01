<?php

function wspUserPropertyKey(int $userId, string $name): string
{
    return escapeSQL('wspvars.user.' . $userId . '.' . $name);
}

function wspReadUserProperty(int $userId, string $name, bool $fallbackToDefault = false): ?array
{
    $key = wspUserPropertyKey($userId, $name);
    $keys = "'$key'";
    if ($fallbackToDefault) {
        $keys .= ", '" . escapeSQL($name) . "'";
    }
    $result = doSQL(
        "SELECT varvalue FROM wspproperties WHERE varname IN ($keys)"
        . " ORDER BY (varname = '$key') DESC, id DESC LIMIT 1"
    );

    return $result['res'] ? ($result['set'][0] ?? []) : null;
}

function wspSaveUserProperty(int $userId, string $name, mixed $value): bool
{
    $key = wspUserPropertyKey($userId, $name);
    $encoded = escapeSQL(json_encode($value, JSON_THROW_ON_ERROR));

    // The table has no unique index on varname. Serialize writes to each property.
    $lockName = "SHA2(CONCAT(DATABASE(), ':wspproperties:', '$key'), 256)";
    $lock = doSQL("SELECT GET_LOCK($lockName, 5) AS acquired");
    if (!$lock['res'] || (int) ($lock['set'][0]['acquired'] ?? 0) !== 1) {
        return false;
    }

    try {
        $existing = wspReadUserProperty($userId, $name);
        if ($existing === null) {
            return false;
        }

        $result = $existing === []
            ? doSQL("INSERT INTO `wspproperties` (`varname`, `varvalue`) VALUES ('$key', '$encoded')")
            : doSQL("UPDATE `wspproperties` SET `varvalue` = '$encoded' WHERE `varname` = '$key'");

        return $result['res'];
    } finally {
        doSQL("SELECT RELEASE_LOCK($lockName)");
    }
}
