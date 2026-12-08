<?php
include_once "app/php/core/partials/envloader.php";

/**
 * This is CTR-X database management page
 * Where you can manage your entire database
 * Made by CodeYro
 * Modified date: July 21 2026
 *
 * Added Multi-Database Support (MySQL, PostgreSQL, SQLite)
 * Updated Export to use INSERT IGNORE / ON CONFLICT based on driver
 * Added eye icon to show credentials modal
 * Added pagination for table data (Next button for next 100 records)
 * Added cross-engine (MySQL <-> PostgreSQL) migration normalization
 */

$dbname = env("database");
if (!$dbname) {
    die("❌ No Database found @ .env");
}
$host = env('dbhost');
define('DB_NAME', $dbname);
define('DB_USER', env('dbuser'));
define('DB_PASS', env('dbpass'));
define('DB_CHARSET', env('dbcharset'));
$port = env('dbport') ?? "3306";
global $driver;
$driver = env("dbdriver") ?? "mysql";

$driver = strtolower($driver);

$__dbExists = databaseExists($driver, $host, $port, $dbname, DB_CHARSET);

if (!$__dbExists) {
    $missingDbName = htmlspecialchars($dbname);
    $missingDriver = htmlspecialchars($driver);
    $ctrxStyles = '/views/code/src/style/dtbs.css';
?>
    <!DOCTYPE html>
    <html lang="en">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Database Not Found - <?= $missingDbName ?></title>
        <?= ctrx_icons() ?>
        <link rel="stylesheet" href="<?= $ctrxStyles ?>">
        <style>
            .db-missing-wrap {
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 20px;
                background: #f4f6f9;
            }

            .db-missing-card {
                max-width: 640px;
                width: 100%;
                background: #fff;
                border-radius: 10px;
                box-shadow: 0 10px 30px rgba(0, 0, 0, .08);
                padding: 36px 32px;
                border-top: 4px solid #0d6efd;
            }

            .db-missing-card h1 {
                font-size: 22px;
                color: #0d6efd;
                margin: 0 0 8px;
                display: flex;
                align-items: center;
                gap: 10px;
            }

            .db-missing-card .db-name {
                font-family: monospace;
                background: #f1f3f5;
                padding: 2px 8px;
                border-radius: 4px;
                color: #212529;
            }

            .db-missing-card p {
                color: #6c757d;
                font-size: 14px;
                line-height: 1.6;
                margin: 12px 0;
            }

            .code-block {
                background: #1e1e1e;
                color: #d4d4d4;
                padding: 14px 16px;
                border-radius: 6px;
                font-family: monospace;
                font-size: 13px;
                margin: 16px 0;
                user-select: all;
            }

            .db-missing-actions {
                display: flex;
                gap: 10px;
                flex-wrap: wrap;
                margin-top: 22px;
            }

            .db-missing-meta {
                font-size: 12px;
                color: #adb5bd;
                margin-top: 20px;
                border-top: 1px solid #eef0f2;
                padding-top: 14px;
            }
        </style>
    </head>

    <body>
        <div class="db-missing-wrap">
            <div class="db-missing-card">
                <h1><span class="icon"></span> Database Not Found</h1>
                <p>
                    DATABASE <span class="db-name">'<?= $missingDbName ?>'</span> (driver:
                    <code><?= $missingDriver ?></code>) was not found on this server.
                </p>
                <p>You can create it in one of two ways:</p>

                <p><strong>Command line:</strong></p>
                <div class="code-block">php cli db:load</div>

                <p><strong>Command line (Using docker):</strong></p>
                <div class="code-block">php cli - db:load</div>

                <div class="db-missing-meta">
                    Host: <?= htmlspecialchars($host) ?>:<?= htmlspecialchars($port) ?> &nbsp;•&nbsp;
                    User: <?= htmlspecialchars(env('dbuser')) ?>
                </div>
            </div>
        </div>

        <script>
            async function ctrxCreateDatabase() {
                const btn = document.getElementById('ctrxCreateDbBtn');
                const original = btn.innerHTML;
                btn.disabled = true;
                btn.innerHTML = '⏳ Creating...';
                try {
                    const fd = new FormData();
                    fd.append('action', 'createDatabase');
                    const res = await fetch(window.location.href, {
                        method: 'POST',
                        body: fd
                    });
                    const data = await res.json();
                    if (data.success) {
                        btn.innerHTML = '✅ Created — reloading...';
                        setTimeout(() => window.location.reload(), 900);
                    } else {
                        alert(data.message || 'Creation failed');
                        btn.disabled = false;
                        btn.innerHTML = original;
                    }
                } catch (e) {
                    alert('Error: ' + e.message);
                    btn.disabled = false;
                    btn.innerHTML = original;
                }
            }
        </script>
    </body>

    </html>
<?php
    exit;
}

function getDBConnection($driver, $host, $port, $dbname, $charSet)
{
    try {
        switch ($driver) {
            case 'mysql':
            case 'mariadb':
                $dsn = "mysql:host=$host;port=$port;dbname=$dbname;charset=$charSet;";
                break;
            case 'pgsql':
            case 'postgres':
            case 'postgresql':
                $dsn = "pgsql:host=$host;port=$port;dbname=$dbname;";
                break;
            case 'sqlite':
                $dsn = "sqlite:" . $dbname;
                break;
            default:
                throw new Exception("Unsupported database driver: $driver");
        }

        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]);
        return $pdo;
    } catch (PDOException $e) {
        die(json_encode(['success' => false, 'message' => 'Database connection failed: ' . $e->getMessage()]));
    }
}

function databaseExists($driver, $host, $port, $dbname, $charSet)
{
    $driver = strtolower($driver);
    try {
        switch ($driver) {
            case 'mysql':
            case 'mariadb':
                $dsn = "mysql:host=$host;port=$port;charset=$charSet;";
                $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_TIMEOUT => 5,
                ]);
                $stmt = $pdo->prepare("SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?");
                $stmt->execute([$dbname]);
                return $stmt->fetchColumn() !== false;

            case 'pgsql':
            case 'postgres':
            case 'postgresql':
                $dsn = "pgsql:host=$host;port=$port;dbname=postgres;";
                $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_TIMEOUT => 5,
                ]);
                $stmt = $pdo->prepare("SELECT 1 FROM pg_database WHERE datname = ?");
                $stmt->execute([$dbname]);
                return $stmt->fetchColumn() !== false;

            case 'sqlite':
                $path = $dbname;
                if ($path === ':memory:') return true;
                return file_exists($path) && filesize($path) > 0;

            default:
                return false;
        }
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Attempt to create the database (MySQL/Postgres/SQLite).
 * Returns ['success' => bool, 'message' => string, 'debug' => string|null]
 */
function createDatabase($driver, $host, $port, $dbname, $charSet)
{
    $driver = strtolower($driver);
    try {
        switch ($driver) {
            case 'mysql':
            case 'mariadb':
                $dsn = "mysql:host=$host;port=$port;charset=$charSet;";
                $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_TIMEOUT => 5,
                ]);
                $safe = str_replace('`', '``', $dbname);
                $pdo->exec("CREATE DATABASE IF NOT EXISTS `$safe` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                return ['success' => true, 'message' => "Database '$dbname' created.", 'debug' => null];

            case 'pgsql':
            case 'postgres':
            case 'postgresql':
                // Prefer 'postgres' maintenance DB; fall back to 'template1'
                $lastErr = null;
                foreach (['postgres', 'template1'] as $maint) {
                    try {
                        $dsn = "pgsql:host=$host;port=$port;dbname=$maint;";
                        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                            PDO::ATTR_TIMEOUT => 5,
                        ]);
                        $safe = str_replace('"', '""', $dbname);
                        $pdo->exec('CREATE DATABASE "' . $safe . '"');
                        return ['success' => true, 'message' => "Database '$dbname' created.", 'debug' => null];
                    } catch (PDOException $e) {
                        $lastErr = $e->getMessage();
                        // If it already exists, report success
                        if (stripos($lastErr, 'already exists') !== false) {
                            return ['success' => true, 'message' => "Database '$dbname' already exists.", 'debug' => null];
                        }
                    }
                }
                return ['success' => false, 'message' => "Failed to create database '$dbname'.", 'debug' => $lastErr];

            case 'sqlite':
                $dir = dirname($dbname);
                if (!is_dir($dir)) {
                    return ['success' => false, 'message' => "SQLite directory does not exist: $dir", 'debug' => null];
                }
                if (!is_writable($dir)) {
                    return ['success' => false, 'message' => "SQLite directory is not writable: $dir", 'debug' => null];
                }
                if (!file_exists($dbname)) {
                    $pdo = new PDO("sqlite:" . $dbname);
                    $pdo->exec("CREATE TABLE IF NOT EXISTS _ctrx_init (id INTEGER PRIMARY KEY)");
                    $pdo->exec("DROP TABLE _ctrx_init");
                }
                return ['success' => true, 'message' => "SQLite database ready.", 'debug' => null];

            default:
                return ['success' => false, 'message' => "Unsupported driver: $driver", 'debug' => null];
        }
    } catch (PDOException $e) {
        $msg = $e->getMessage();
        if (stripos($msg, 'Access denied') !== false) {
            $msg .= " — The user '" . env('dbuser') . "' lacks CREATE privileges. Run: GRANT CREATE ON *.* TO '" . env('dbuser') . "'@'%';";
        }
        return ['success' => false, 'message' => "Failed to create database '$dbname'.", 'debug' => $msg];
    }
}

function isPostgres()
{
    global $driver;
    return isset(['pgsql' => 1, 'postgres' => 2, 'postgresql' => 3][$driver]);
}

function isSqlite()
{
    global $driver;
    return $driver === 'sqlite';
}

function isMysql()
{
    global $driver;
    return isset(['mysql' => 1, 'mariadb' => 1][$driver]);
}

function quoteIdentifier($identifier)
{
    $identifier = trim((string)$identifier, '`"');
    if (isMysql()) {
        return '`' . str_replace('`', '``', $identifier) . '`';
    } else {
        return '"' . str_replace('"', '""', $identifier) . '"';
    }
}

/**
 * Normalize a MySQL-flavoured type string to an equivalent PostgreSQL type.
 * Used when the connected driver is Postgres but the source snapshot came
 * from MySQL (or the user pasted MySQL DDL).
 */
function mysqlTypeToPg($type)
{
    $t = strtolower(trim((string)$type));
    if ($t === '') return $t;

    if (preg_match('/^(tinyint|smallint)\(1\)/', $t)) return 'boolean';
    if (preg_match('/^(tinyint|smallint|mediumint|int|integer|bigint)(\(\d+\))?(\s+unsigned)?/', $t, $m)) {
        $base = $m[1];
        if ($base === 'tinyint')  return 'smallint';
        if ($base === 'smallint') return 'smallint';
        if ($base === 'mediumint') return 'integer';
        if ($base === 'int' || $base === 'integer') return 'integer';
        if ($base === 'bigint')   return 'bigint';
    }
    if (preg_match('/^(float|double|real)(\(\d+(,\d+)?\))?/', $t)) return 'double precision';
    if (preg_match('/^decimal(\(\d+(,\d+)?\))?/', $t, $m)) {
        return 'numeric' . (isset($m[1]) ? $m[1] : '');
    }
    if (preg_match('/^varchar\((\d+)\)/', $t, $m)) return 'varchar(' . $m[1] . ')';
    if (preg_match('/^(tinytext|text|mediumtext|longtext)/', $t)) return 'text';
    if (preg_match('/^(tinyblob|blob|mediumblob|longblob|binary|varbinary)/', $t)) return 'bytea';
    if (preg_match('/^datetime/', $t)) return 'timestamp';
    if (preg_match('/^timestamp/', $t)) return 'timestamp';
    if (preg_match('/^date/', $t)) return 'date';
    if (preg_match('/^time/', $t)) return 'time';
    if (preg_match('/^year/', $t)) return 'smallint';
    if (preg_match('/^json/', $t)) return 'jsonb';
    if (preg_match('/^enum\(/', $t)) return 'text';
    if (preg_match('/^set\(/', $t)) return 'text';
    if (preg_match('/^bool/', $t)) return 'boolean';
    return $t;
}

/**
 * Normalize a PostgreSQL type string to an equivalent MySQL type.
 */
function pgTypeToMysql($type)
{
    $t = strtolower(trim((string)$type));
    if ($t === '') return $t;

    if ($t === 'boolean' || $t === 'bool') return 'tinyint(1)';
    if (in_array($t, ['smallint', 'int2'], true)) return 'smallint';
    if (in_array($t, ['integer', 'int', 'int4'], true)) return 'int';
    if (in_array($t, ['bigint', 'int8'], true)) return 'bigint';
    if (in_array($t, ['real', 'float4'], true)) return 'float';
    if (in_array($t, ['double precision', 'float8'], true)) return 'double';
    if (preg_match('/^numeric(\(\d+(,\d+)?\))?/', $t, $m)) {
        return 'decimal' . (isset($m[1]) ? $m[1] : '');
    }
    if (preg_match('/^character varying\((\d+)\)/', $t, $m)) return 'varchar(' . $m[1] . ')';
    if ($t === 'character varying') return 'varchar(255)';
    if (preg_match('/^varchar\((\d+)\)/', $t, $m)) return 'varchar(' . $m[1] . ')';
    if ($t === 'text') return 'longtext';
    if ($t === 'bytea') return 'longblob';
    if (preg_match('/^timestamp/', $t)) return 'datetime';
    if (in_array($t, ['date'], true)) return 'date';
    if (in_array($t, ['time', 'time without time zone'], true)) return 'time';
    if (in_array($t, ['jsonb', 'json'], true)) return 'json';
    if (preg_match('/^serial|bigserial/', $t)) return 'int';
    return $t;
}

/**
 * Convert a type string to the canonical form for the current driver.
 */
function toLocalType($type)
{
    if (isPostgres()) return mysqlTypeToPg($type);
    if (isMysql())    return pgTypeToMysql($type);
    return strtolower(trim((string)$type));
}

function executeQuery($pdo, $sql, $params = [])
{
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return ['success' => true, 'data' => $stmt];
    } catch (PDOException $e) {
        return ['success' => false, 'message' => $e->getMessage()];
    }
}

function getTables($pdo)
{
    if (isMysql()) {
        $sql = "SHOW TABLES";
    } elseif (isPostgres()) {
        $sql = "SELECT table_name FROM information_schema.tables WHERE table_schema = 'public' AND table_type='BASE TABLE'";
    } else {
        $sql = "SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'";
    }

    $result = executeQuery($pdo, $sql);
    if (!$result['success']) return $result;

    $tables = [];
    while ($row = $result['data']->fetch()) {
        $tables[] = reset($row);
    }
    return ['success' => true, 'data' => $tables];
}

function getTableInfo($pdo, $table)
{
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $quoted = quoteIdentifier($table);

    if (isMysql()) {
        $result = executeQuery($pdo, "SHOW FULL COLUMNS FROM $quoted");
        if (!$result['success']) return $result;
        $columns = [];
        while ($row = $result['data']->fetch()) {
            $columns[] = $row;
        }

        $keyResult = executeQuery($pdo, "SHOW INDEXES FROM $quoted");
        $keys = ['PRIMARY' => [], 'UNIQUE' => []];
        if ($keyResult['success']) {
            while ($row = $keyResult['data']->fetch()) {
                if ($row['Key_name'] == 'PRIMARY') {
                    $keys['PRIMARY'][] = $row['Column_name'];
                } elseif ($row['Non_unique'] == 0) {
                    $keys['UNIQUE'][$row['Key_name']][] = $row['Column_name'];
                }
            }
        }
        return ['success' => true, 'data' => ['columns' => $columns, 'keys' => $keys]];
    } elseif (isPostgres()) {
        $sql = "SELECT
                    column_name AS \"Field\",
                    data_type   AS \"Type\",
                    is_nullable AS \"Null\",
                    column_default AS \"Default\",
                    '' AS \"Extra\"
                FROM information_schema.columns
                WHERE table_schema = 'public' AND table_name = ?
                ORDER BY ordinal_position";
        $result = executeQuery($pdo, $sql, [$table]);
        if (!$result['success']) return $result;

        $pkCols = [];
        $pkCheck = executeQuery($pdo, "
            SELECT a.attname
            FROM pg_index i
            JOIN pg_attribute a ON a.attrelid = i.indrelid AND a.attnum = ANY(i.indkey)
            WHERE i.indrelid = ?::regclass AND i.indisprimary
        ", [$table]);
        if ($pkCheck['success']) {
            while ($r = $pkCheck['data']->fetch()) {
                $pkCols[] = $r['attname'];
            }
        }

        $columns = [];
        while ($row = $result['data']->fetch()) {
            $row['Null']    = ($row['Null'] === 'YES') ? 'YES' : 'NO';
            $row['Key']     = in_array($row['Field'], $pkCols, true) ? 'PRI' : '';
            $row['Extra']   = '';
            if ($row['Default'] !== null && stripos((string)$row['Default'], 'nextval(') !== false) {
                $row['Extra'] = 'auto_increment';
            }
            $columns[] = $row;
        }

        $keys = ['PRIMARY' => $pkCols, 'UNIQUE' => []];
        $keyResult = executeQuery($pdo, "
            SELECT
                i.relname AS key_name,
                a.attname AS column_name,
                i.indisunique AS is_unique
            FROM pg_index i
            JOIN pg_class c ON c.oid = i.indrelid
            JOIN pg_attribute a ON a.attrelid = c.oid AND a.attnum = ANY(i.indkey)
            WHERE c.relname = ? AND i.indisprimary = false AND i.indisunique = true
        ", [$table]);

        if ($keyResult['success']) {
            while ($row = $keyResult['data']->fetch()) {
                $keys['UNIQUE'][$row['key_name']][] = $row['column_name'];
            }
        }

        return ['success' => true, 'data' => ['columns' => $columns, 'keys' => $keys]];
    } else {
        $result = executeQuery($pdo, "PRAGMA table_info($quoted)");
        if (!$result['success']) return $result;

        $columns = [];
        while ($row = $result['data']->fetch()) {
            $columns[] = [
                'Field' => $row['name'],
                'Type' => $row['type'],
                'Null' => $row['notnull'] ? 'NO' : 'YES',
                'Key' => $row['pk'] ? 'PRI' : '',
                'Default' => $row['dflt_value'],
                'Extra' => ''
            ];
        }

        $keys = ['PRIMARY' => [], 'UNIQUE' => []];
        foreach ($columns as $c) {
            if ($c['Key'] === 'PRI') $keys['PRIMARY'][] = $c['Field'];
        }

        return ['success' => true, 'data' => ['columns' => $columns, 'keys' => $keys]];
    }
}

function getTableData($pdo, $table, $limit = 100, $offset = 0)
{
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $quoted = quoteIdentifier($table);

    $countResult = executeQuery($pdo, "SELECT COUNT(*) as total FROM $quoted");
    if (!$countResult['success']) return $countResult;
    $totalCount = (int)$countResult['data']->fetch()['total'];

    if ($offset >= $totalCount) {
        return ['success' => true, 'data' => [], 'total' => $totalCount];
    }

    $limit  = max(1, (int)$limit);
    $offset = max(0, (int)$offset);
    $result = executeQuery($pdo, "SELECT * FROM $quoted LIMIT $limit OFFSET $offset");
    if (!$result['success']) return $result;
    $data = [];
    while ($row = $result['data']->fetch()) {
        $data[] = $row;
    }
    return ['success' => true, 'data' => $data, 'total' => $totalCount];
}

function createTable($pdo, $tableName, $columnDefs)
{
    $tableName = preg_replace('/[^a-zA-Z0-9_]/', '', $tableName);
    $quoted = quoteIdentifier($tableName);
    $sql = "CREATE TABLE IF NOT EXISTS $quoted ($columnDefs)";
    $result = executeQuery($pdo, $sql);
    return $result;
}

function dropTable($pdo, $table)
{
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $quoted = quoteIdentifier($table);
    $result = executeQuery($pdo, "DROP TABLE $quoted");
    return $result;
}

function renameTable($pdo, $oldName, $newName)
{
    $oldName = preg_replace('/[^a-zA-Z0-9_]/', '', $oldName);
    $newName = preg_replace('/[^a-zA-Z0-9_]/', '', $newName);
    $quotedOld = quoteIdentifier($oldName);
    $quotedNew = quoteIdentifier($newName);
    $result = executeQuery($pdo, "ALTER TABLE $quotedOld RENAME TO $quotedNew");
    return $result;
}

function addColumn($pdo, $table, $columnDef)
{
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $quoted = quoteIdentifier($table);
    $result = executeQuery($pdo, "ALTER TABLE $quoted ADD COLUMN $columnDef");
    return $result;
}

function removeColumn($pdo, $table, $columnName)
{
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $columnName = preg_replace('/[^a-zA-Z0-9_]/', '', $columnName);
    $quoted = quoteIdentifier($table);
    $quotedCol = quoteIdentifier($columnName);

    if (isSqlite()) {
        return ['success' => false, 'message' => 'SQLite does not support DROP COLUMN. Please recreate the table.'];
    }

    $result = executeQuery($pdo, "ALTER TABLE $quoted DROP COLUMN $quotedCol");
    return $result;
}

function renameColumn($pdo, $table, $oldName, $newName)
{
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $oldName = preg_replace('/[^a-zA-Z0-9_]/', '', $oldName);
    $newName = preg_replace('/[^a-zA-Z0-9_]/', '', $newName);
    $quoted = quoteIdentifier($table);
    $quotedOld = quoteIdentifier($oldName);
    $quotedNew = quoteIdentifier($newName);

    if (isPostgres()) {
        $sql = "ALTER TABLE $quoted RENAME COLUMN $quotedOld TO $quotedNew";
        return executeQuery($pdo, $sql);
    } elseif (isSqlite()) {
        return ['success' => false, 'message' => 'SQLite does not support RENAME COLUMN directly. Please recreate the table.'];
    } else {
        $info = getTableInfo($pdo, $table);
        if (!$info['success']) return $info;
        $col = null;
        foreach ($info['data']['columns'] as $c) {
            if ($c['Field'] == $oldName) {
                $col = $c;
                break;
            }
        }
        if (!$col) {
            return ['success' => false, 'message' => 'Column not found'];
        }
        $type = $col['Type'];
        $null = $col['Null'] == 'YES' ? '' : 'NOT NULL';
        $default = $col['Default'] !== null ? "DEFAULT '" . addslashes($col['Default']) . "'" : '';
        $extra = $col['Extra'] ? $col['Extra'] : '';
        $sql = "ALTER TABLE $quoted CHANGE $quotedOld $quotedNew $type $null $default $extra";
        return executeQuery($pdo, $sql);
    }
}

function modifyColumn($pdo, $table, $columnName, $newDef)
{
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $columnName = preg_replace('/[^a-zA-Z0-9_]/', '', $columnName);
    $quoted = quoteIdentifier($table);
    $quotedCol = quoteIdentifier($columnName);

    if (isMysql()) {
        $sql = "ALTER TABLE $quoted MODIFY $quotedCol $newDef";
    } elseif (isPostgres()) {
        $sql = "ALTER TABLE $quoted ALTER COLUMN $quotedCol TYPE $newDef";
    } else {
        return ['success' => false, 'message' => 'SQLite does not support MODIFY COLUMN directly. Please recreate the table.'];
    }
    return executeQuery($pdo, $sql);
}

function setPrimaryKey($pdo, $table, $column)
{
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $column = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
    $quoted = quoteIdentifier($table);
    $quotedCol = quoteIdentifier($column);
    $result = executeQuery($pdo, "ALTER TABLE $quoted ADD PRIMARY KEY ($quotedCol)");
    return $result;
}

function setUniqueKey($pdo, $table, $column)
{
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $column = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
    $quoted = quoteIdentifier($table);
    $quotedCol = quoteIdentifier($column);
    $result = executeQuery($pdo, "ALTER TABLE $quoted ADD UNIQUE ($quotedCol)");
    return $result;
}

function dropKey($pdo, $table, $keyName)
{
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $quoted = quoteIdentifier($table);

    if (strtoupper($keyName) == 'PRIMARY') {
        if (isPostgres()) {
            $result = executeQuery($pdo, "ALTER TABLE $quoted DROP CONSTRAINT IF EXISTS {$quoted}_pkey");
        } elseif (isSqlite()) {
            return ['success' => false, 'message' => 'SQLite does not support dropping PRIMARY KEY. Recreate the table.'];
        } else {
            $result = executeQuery($pdo, "ALTER TABLE $quoted DROP PRIMARY KEY");
        }
    } else {
        $keyName = preg_replace('/[^a-zA-Z0-9_]/', '', $keyName);
        if (isPostgres()) {
            $result = executeQuery($pdo, "ALTER TABLE $quoted DROP CONSTRAINT IF EXISTS " . quoteIdentifier($keyName));
        } else {
            $quotedKey = quoteIdentifier($keyName);
            $result = executeQuery($pdo, "ALTER TABLE $quoted DROP INDEX $quotedKey");
        }
    }
    return $result;
}

function insertRow($pdo, $table, $data)
{
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $quoted = quoteIdentifier($table);
    $columns = array_keys($data);
    $quotedColumns = array_map('quoteIdentifier', $columns);
    $placeholders = array_fill(0, count($columns), '?');
    $sql = "INSERT INTO $quoted (" . implode(', ', $quotedColumns) . ") VALUES (" . implode(', ', $placeholders) . ")";

    if (isPostgres()) {
        $sql .= " RETURNING *";
    }

    $result = executeQuery($pdo, $sql, array_values($data));
    return $result;
}

function updateRow($pdo, $table, $data, $where, $whereValue)
{
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $where = preg_replace('/[^a-zA-Z0-9_]/', '', $where);
    $quoted = quoteIdentifier($table);
    $quotedWhere = quoteIdentifier($where);

    $sets = [];
    $params = [];
    foreach ($data as $col => $val) {
        $col = preg_replace('/[^a-zA-Z0-9_]/', '', $col);
        $quotedCol = quoteIdentifier($col);
        $sets[] = "$quotedCol = ?";
        $params[] = $val;
    }
    $params[] = $whereValue;
    $sql = "UPDATE $quoted SET " . implode(', ', $sets) . " WHERE $quotedWhere = ?";
    $result = executeQuery($pdo, $sql, $params);
    return $result;
}

function deleteRow($pdo, $table, $where, $value)
{
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $where = preg_replace('/[^a-zA-Z0-9_]/', '', $where);
    $quoted = quoteIdentifier($table);
    $quotedWhere = quoteIdentifier($where);
    $result = executeQuery($pdo, "DELETE FROM $quoted WHERE $quotedWhere = ?", [$value]);
    return $result;
}

function truncateTable($pdo, $table)
{
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $quoted = quoteIdentifier($table);

    if (isPostgres()) {
        $sql = "TRUNCATE TABLE $quoted RESTART IDENTITY CASCADE";
    } else {
        $sql = "TRUNCATE TABLE $quoted";
    }
    $result = executeQuery($pdo, $sql);
    return $result;
}

/**
 * Build a portable CREATE TABLE statement for the current driver.
 * Handles auto-increment / identity, defaults and primary key.
 */
function buildCreateTableStatement($table, $srcTable)
{
    $qTable = quoteIdentifier($table);
    $pk = $srcTable['primary_key'] ?? [];
    $colDefs = [];

    foreach ($srcTable['columns'] as $colName => $col) {
        $qCol  = quoteIdentifier($colName);
        $type  = toLocalType($col['type'] ?? 'text');
        $extra = strtolower((string)($col['extra'] ?? ''));
        $isAuto = (strpos($extra, 'auto_increment') !== false);

        if (isPostgres()) {
            if ($isAuto) {
                if (preg_match('/^bigint/', $type)) {
                    $type = 'bigserial';
                } else {
                    $type = 'serial';
                }
                $def = "$qCol $type";
            } else {
                $def = "$qCol $type";
                if (empty($col['nullable'])) $def .= " NOT NULL";
                if ($col['default'] !== null && $col['default'] !== '') {
                    $lower = strtolower((string)$col['default']);
                    if ($lower === 'current_timestamp' || $lower === 'current_timestamp()' || $lower === 'now()') {
                        $def .= " DEFAULT CURRENT_TIMESTAMP";
                    } elseif ($lower === 'null') {
                        $def .= " DEFAULT NULL";
                    } elseif (is_numeric($col['default'])) {
                        $def .= " DEFAULT " . $col['default'];
                    } else {
                        $def .= " DEFAULT " . var_export((string)$col['default'], true);
                    }
                }
            }
        } elseif (isMysql()) {
            $def = "$qCol $type";
            if (empty($col['nullable'])) $def .= " NOT NULL";
            if ($isAuto) $def .= " AUTO_INCREMENT";
            if ($col['default'] !== null && $col['default'] !== '') {
                $lower = strtolower((string)$col['default']);
                if ($lower === 'current_timestamp' || $lower === 'current_timestamp()' || $lower === 'now()') {
                    $def .= " DEFAULT CURRENT_TIMESTAMP";
                } elseif (is_numeric($col['default'])) {
                    $def .= " DEFAULT " . $col['default'];
                } else {
                    $def .= " DEFAULT " . var_export((string)$col['default'], true);
                }
            }
            if (strpos($extra, 'on update current_timestamp') !== false) {
                $def .= " ON UPDATE CURRENT_TIMESTAMP";
            }
        } else {
            $def = "$qCol $type";
            if (empty($col['nullable'])) $def .= " NOT NULL";
            if ($col['default'] !== null && $col['default'] !== '') {
                $def .= " DEFAULT " . var_export((string)$col['default'], true);
            }
        }
        $colDefs[] = $def;
    }

    if (!empty($pk)) {
        $pkCols = array_map('quoteIdentifier', $pk);
        $colDefs[] = "PRIMARY KEY (" . implode(', ', $pkCols) . ")";
    }

    return "CREATE TABLE IF NOT EXISTS $qTable (\n  " . implode(",\n  ", $colDefs) . "\n)";
}

function exportDatabaseSQL($pdo, $tablesWithData = [], $singleTable = null)
{
    $tablesResult = getTables($pdo);
    if (!$tablesResult['success']) {
        return ['success' => false, 'message' => 'Failed to get tables'];
    }

    $allTables = $tablesResult['data'];
    if ($singleTable && !in_array($singleTable, $allTables)) {
        return ['success' => false, 'message' => 'Table not found'];
    }

    $tablesToExport = $singleTable ? [$singleTable] : $allTables;

    $sql = "-- ============================================\n";
    $sql .= "-- Database Export By CTR-X\n";
    $sql .= "-- Database: " . DB_NAME . "\n";
    $sql .= "-- Driver: " . $GLOBALS['driver'] . "\n";
    $sql .= "-- Export Date: " . date('Y-m-d H:i:s') . "\n";
    if ($singleTable) {
        $sql .= "-- Table: " . $singleTable . " (Single Table Export)\n";
    }
    $sql .= "-- ============================================\n\n";

    if (!isSqlite()) {
        $sql .= "-- CREATE DATABASE " . quoteIdentifier(DB_NAME) . ";\n";
        $sql .= "-- USE " . quoteIdentifier(DB_NAME) . ";\n\n";
    }

    if (isMysql()) {
        $sql .= "SET FOREIGN_KEY_CHECKS=0;\n\n";
    } elseif (isPostgres()) {
        $sql .= "SET session_replication_role = replica;\n\n";
    }

    foreach ($tablesToExport as $table) {
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        $quoted = quoteIdentifier($table);

        $sql .= "-- Table structure for $quoted\n";

        if (isMysql()) {
            $createResult = executeQuery($pdo, "SHOW CREATE TABLE $quoted");
            if ($createResult['success']) {
                $row = $createResult['data']->fetch();
                $createStatement = $row['Create Table'];
                $createStatement = preg_replace('/CREATE TABLE/', 'CREATE TABLE IF NOT EXISTS', $createStatement, 1);
                $sql .= $createStatement . ";\n\n";
            }
        } else {
            $info = getTableInfo($pdo, $table);
            if ($info['success']) {
                $sql .= buildCreateTableStatement($table, [
                    'columns' => array_combine(
                        array_column($info['data']['columns'], 'Field'),
                        array_map(function ($c) {
                            return [
                                'type' => $c['Type'],
                                'nullable' => ($c['Null'] === 'YES'),
                                'default' => $c['Default'],
                                'extra' => $c['Extra'] ?? ''
                            ];
                        }, $info['data']['columns'])
                    ),
                    'primary_key' => $info['data']['keys']['PRIMARY'] ?? []
                ]) . ";\n\n";
            }
        }

        $includeData = in_array($table, $tablesWithData);

        if ($includeData) {
            $dataResult = executeQuery($pdo, "SELECT * FROM $quoted");
            if ($dataResult['success']) {
                $rows = $dataResult['data']->fetchAll();
                if (count($rows) > 0) {
                    $columns = array_keys($rows[0]);
                    $escapedColumns = array_map('quoteIdentifier', $columns);
                    $columnList = implode(', ', $escapedColumns);

                    $sql .= "-- Dumping data for table $quoted\n";

                    if (isPostgres()) {
                        $sql .= "INSERT INTO $quoted ($columnList) VALUES\n";
                    } else {
                        $sql .= "INSERT IGNORE INTO $quoted ($columnList) VALUES\n";
                    }

                    $values = [];
                    foreach ($rows as $row) {
                        $escapedValues = array_map(function ($value) use ($pdo) {
                            if ($value === null) {
                                return 'NULL';
                            }
                            return $pdo->quote($value);
                        }, array_values($row));
                        $values[] = "(" . implode(', ', $escapedValues) . ")";
                    }
                    $sql .= implode(",\n", $values) . ";\n";

                    if (isPostgres()) {
                        $sql .= "ON CONFLICT DO NOTHING;\n\n";
                    } else {
                        $sql .= "\n";
                    }
                } else {
                    $sql .= "-- No data for table $quoted\n\n";
                }
            }
        } else {
            $sql .= "-- Skipping data for table $quoted (structure only)\n\n";
        }
    }

    if (isMysql()) {
        $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";
    } elseif (isPostgres()) {
        $sql .= "SET session_replication_role = DEFAULT;\n";
    }

    return ['success' => true, 'sql' => $sql];
}

function getCreateTableSQL($pdo, $table)
{
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $quoted = quoteIdentifier($table);

    if (isMysql()) {
        $createResult = executeQuery($pdo, "SHOW CREATE TABLE $quoted");
        if ($createResult['success']) {
            $row = $createResult['data']->fetch();
            $createStatement = $row['Create Table'];
            $createStatement = preg_replace('/CREATE TABLE/', 'CREATE TABLE IF NOT EXISTS', $createStatement, 1);
            return ['success' => true, 'sql' => $createStatement];
        }
        return ['success' => false, 'message' => 'Failed to get create table SQL'];
    } else {
        $info = getTableInfo($pdo, $table);
        if ($info['success']) {
            $sql = buildCreateTableStatement($table, [
                'columns' => array_combine(
                    array_column($info['data']['columns'], 'Field'),
                    array_map(function ($c) {
                        return [
                            'type' => $c['Type'],
                            'nullable' => ($c['Null'] === 'YES'),
                            'default' => $c['Default'],
                            'extra' => $c['Extra'] ?? ''
                        ];
                    }, $info['data']['columns'])
                ),
                'primary_key' => $info['data']['keys']['PRIMARY'] ?? []
            ]);
            return ['success' => true, 'sql' => $sql . ';'];
        }
        return ['success' => false, 'message' => 'Failed to get create table SQL'];
    }
}

/**
 * Split SQL text into statements, handling:
 *  - single/double quoted strings
 *  - MySQL backslash escapes
 *  - PostgreSQL dollar-quoted bodies ($$ ... $$, $tag$ ... $tag$)
 *  - line and block comments
 */
function splitSqlStatements($sql)
{
    $statements = [];
    $current = '';
    $len = strlen($sql);
    $i = 0;

    $inSingle = false;
    $inDouble = false;
    $inLineComment = false;
    $inBlockComment = false;
    $dollarTag = null;

    while ($i < $len) {
        $char = $sql[$i];
        $next = ($i + 1 < $len) ? $sql[$i + 1] : '';

        if ($inLineComment) {
            $current .= $char;
            if ($char === "\n") $inLineComment = false;
            $i++;
            continue;
        }
        if ($inBlockComment) {
            $current .= $char;
            if ($char === '*' && $next === '/') {
                $current .= $next;
                $i += 2;
                $inBlockComment = false;
                continue;
            }
            $i++;
            continue;
        }
        if ($dollarTag !== null) {
            if ($char === '$' && substr($sql, $i, strlen($dollarTag)) === $dollarTag) {
                $current .= $dollarTag;
                $i += strlen($dollarTag);
                $dollarTag = null;
                continue;
            }
            $current .= $char;
            $i++;
            continue;
        }
        if ($inSingle) {
            if ($char === '\\' && $i + 1 < $len) {
                $current .= $char . $next;
                $i += 2;
                continue;
            }
            if ($char === "'") {
                if ($next === "'") {
                    $current .= "''";
                    $i += 2;
                    continue;
                }
                $inSingle = false;
            }
            $current .= $char;
            $i++;
            continue;
        }
        if ($inDouble) {
            if ($char === '\\' && $i + 1 < $len) {
                $current .= $char . $next;
                $i += 2;
                continue;
            }
            if ($char === '"') {
                if ($next === '"') {
                    $current .= '""';
                    $i += 2;
                    continue;
                }
                $inDouble = false;
            }
            $current .= $char;
            $i++;
            continue;
        }

        if ($char === '-' && $next === '-') {
            $inLineComment = true;
            $current .= $char . $next;
            $i += 2;
            continue;
        }
        if ($char === '#') {
            $inLineComment = true;
            $current .= $char;
            $i++;
            continue;
        }
        if ($char === '/' && $next === '*') {
            $inBlockComment = true;
            $current .= $char . $next;
            $i += 2;
            continue;
        }
        if ($char === "'") {
            $inSingle = true;
            $current .= $char;
            $i++;
            continue;
        }
        if ($char === '"') {
            $inDouble = true;
            $current .= $char;
            $i++;
            continue;
        }
        if ($char === '$') {
            if (preg_match('/^\$[A-Za-z0-9_]*\$/', substr($sql, $i), $m)) {
                $dollarTag = $m[0];
                $current .= $dollarTag;
                $i += strlen($dollarTag);
                continue;
            }
        }
        if ($char === ';') {
            $stmt = trim($current);
            if ($stmt !== '') $statements[] = $stmt;
            $current = '';
            $i++;
            continue;
        }
        $current .= $char;
        $i++;
    }
    $stmt = trim($current);
    if ($stmt !== '') $statements[] = $stmt;
    return $statements;
}

/**
 * Rewrite a statement so it is valid on the current driver when the source
 * dump was written for a different one. Conservative: only rewrites the
 * boilerplate that PDO cannot abstract.
 */
function adaptStatementForDriver($stmt)
{
    $trimmed = ltrim($stmt);

    if (isPostgres()) {
        if (preg_match('/^SET\s+(FOREIGN_KEY_CHECKS|UNIQUE_CHECKS|SQL_MODE|TIME_ZONE|NAMES)\b/i', $trimmed)) {
            return null;
        }
        if (preg_match('/^USE\s+/i', $trimmed)) {
            return null;
        }
        $stmt = preg_replace('/\bINSERT\s+IGNORE\s+INTO\b/i', 'INSERT INTO', $stmt);
        $stmt = preg_replace('/\bAUTO_INCREMENT\b/i', '', $stmt);
        $stmt = preg_replace('/\bENGINE\s*=\s*\w+/i', '', $stmt);
        $stmt = preg_replace('/\bDEFAULT\s+CHARSET\s*=\s*\w+/i', '', $stmt);
        $stmt = preg_replace('/\bCHARACTER\s+SET\s+\w+/i', '', $stmt);
        $stmt = preg_replace('/\bCOLLATE\s+\w+/i', '', $stmt);
        $stmt = preg_replace('/\bUNSIGNED\b/i', '', $stmt);
        $stmt = preg_replace_callback('/\b(tinyint|smallint|mediumint|int|integer|bigint)\s*\(\s*\d+\s*\)/i', function ($m) {
            return mysqlTypeToPg($m[0]);
        }, $stmt);
        $stmt = preg_replace_callback('/\b(datetime|timestamp)\b/i', function () {
            return 'timestamp';
        }, $stmt);
        if (preg_match('/^INSERT\s+INTO/i', $trimmed) && stripos($stmt, 'ON CONFLICT') === false) {
            $stmt = rtrim(rtrim($stmt), ';') . ' ON CONFLICT DO NOTHING';
        }
        return $stmt;
    }

    if (isMysql()) {
        if (preg_match('/^SET\s+session_replication_role\b/i', $trimmed)) {
            return null;
        }
        $stmt = preg_replace('/\bON\s+CONFLICT\s+DO\s+NOTHING\b/i', 'ON DUPLICATE KEY UPDATE id=id', $stmt);
        $stmt = preg_replace('/\bRETURNING\s+\*/i', '', $stmt);
        $stmt = preg_replace('/::[a-zA-Z_][a-zA-Z0-9_]*/', '', $stmt);
        $stmt = preg_replace_callback('/\b(boolean|bool)\b/i', function () {
            return 'tinyint(1)';
        }, $stmt);
        $stmt = preg_replace_callback('/\b(integer|int4)\b/i', function () {
            return 'int';
        }, $stmt);
        $stmt = preg_replace_callback('/\b(bigint|int8)\b/i', function () {
            return 'bigint';
        }, $stmt);
        $stmt = preg_replace_callback('/\b(double\s+precision|float8)\b/i', function () {
            return 'double';
        }, $stmt);
        $stmt = preg_replace_callback('/\b(serial|bigserial)\b/i', function () {
            return 'int AUTO_INCREMENT';
        }, $stmt);
        $stmt = preg_replace('/\bbytea\b/i', 'longblob', $stmt);
        $stmt = preg_replace('/\bjsonb\b/i', 'json', $stmt);
        return $stmt;
    }

    return $stmt;
}

function importSQL($pdo, $sql, $isFile = false)
{
    if ($isFile) {
        if (!isset($_FILES['sql_file']) || $_FILES['sql_file']['error'] !== UPLOAD_ERR_OK) {
            return ['success' => false, 'message' => 'File upload failed'];
        }
        $sql = file_get_contents($_FILES['sql_file']['tmp_name']);
        if ($sql === false) {
            return ['success' => false, 'message' => 'Failed to read file content'];
        }
    }

    $sql = trim($sql);
    if (empty($sql)) {
        return ['success' => false, 'message' => 'SQL is empty'];
    }

    $statements = splitSqlStatements($sql);

    if (empty($statements)) {
        return ['success' => false, 'message' => 'No valid SQL statements found'];
    }

    $errors = [];
    $successCount = 0;
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    foreach ($statements as $stmt) {
        $stmt = trim($stmt);
        if (empty($stmt)) continue;

        $adapted = adaptStatementForDriver($stmt);
        if ($adapted === null) {
            continue;
        }
        $adapted = trim($adapted);
        if ($adapted === '') continue;

        try {
            $pdo->exec($adapted);
            $successCount++;
        } catch (PDOException $e) {
            $errors[] = "Error in statement: " . substr($adapted, 0, 100) . "... - " . $e->getMessage();
        }
    }

    if ($successCount > 0 && empty($errors)) {
        return ['success' => true, 'message' => "Import completed successfully. $successCount statements executed."];
    } elseif ($successCount > 0 && !empty($errors)) {
        return ['success' => true, 'message' => "Import completed with some errors. $successCount statements executed successfully. Errors: " . implode('; ', $errors)];
    } else {
        return ['success' => false, 'message' => 'Import failed. Errors: ' . implode('; ', $errors)];
    }
}

function executeCustomQuery($pdo, $sql)
{
    $sql = trim($sql);
    if (empty($sql)) {
        return ['success' => false, 'message' => 'SQL query is empty'];
    }

    try {
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $stmt = $pdo->prepare($sql);
        $stmt->execute();

        $isSelect = stripos(trim($sql), 'SELECT') === 0
            || stripos(trim($sql), 'WITH') === 0;

        if ($isSelect) {
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
            return [
                'success' => true,
                'data' => $data,
                'rowCount' => count($data),
                'isSelect' => true
            ];
        } else {
            $rowCount = $stmt->rowCount();
            return [
                'success' => true,
                'rowCount' => $rowCount,
                'isSelect' => false,
                'message' => "Query executed successfully. $rowCount row(s) affected."
            ];
        }
    } catch (PDOException $e) {
        return ['success' => false, 'message' => $e->getMessage()];
    }
}

function getDBTimezone($pdo)
{
    try {
        if (isMysql()) {
            $sql = "SELECT DATE_FORMAT(NOW(), '%M %e %Y %l:%i%p') AS cdate, CONCAT(IF(TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW()) >= 0, '+', '-'), DATE_FORMAT(SEC_TO_TIME(ABS(TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW()))), '%H:%i')) AS timezone";
            $result = executeQuery($pdo, $sql);
            if ($result['success']) {
                $row = $result['data']->fetch();
                return ["timezone" => $row['timezone'], "ctime" => $row['cdate'] ?? null] ?? 'Unknown';
            }
        } elseif (isPostgres()) {
            $sql = "SELECT to_char(NOW(), 'FMMonth FMDD YYYY FMHH12:MIam') AS cdate, TO_CHAR(EXTRACT(TIMEZONE FROM NOW()) * INTERVAL '1 second', 'HH24:MI') AS timezone";
            $result = executeQuery($pdo, $sql);
            if ($result['success']) {
                $row = $result['data']->fetch();
                return ["timezone" => $row['timezone'], "ctime" => $row['cdate'] ?? null] ?? 'Unknown';
            }
        } elseif (isSqlite()) {
            return ['timezone' => 'UTC', 'ctime' => date('F j Y g:ia')];
        }
        return 'Unknown';
    } catch (Exception $e) {
        return 'Error retrieving timezone';
    }
}

function exportSchemaJSON($pdo, $singleTable = null)
{
    $tablesResult = getTables($pdo);
    if (!$tablesResult['success']) {
        return ['success' => false, 'message' => 'Failed to get tables'];
    }

    $allTables = $tablesResult['data'];
    if ($singleTable && !in_array($singleTable, $allTables)) {
        return ['success' => false, 'message' => 'Table not found'];
    }

    $tablesToExport = $singleTable ? [$singleTable] : $allTables;

    $snapshot = [
        'meta' => [
            'database'    => DB_NAME,
            'driver'      => $GLOBALS['driver'],
            'exported_at' => date('Y-m-d H:i:s'),
            'version'     => 2
        ],
        'tables' => []
    ];

    foreach ($tablesToExport as $table) {
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        $info = getTableInfo($pdo, $table);
        if (!$info['success']) continue;

        $columns = [];
        foreach ($info['data']['columns'] as $col) {
            $columns[$col['Field']] = [
                'type'     => $col['Type'],
                'nullable' => ($col['Null'] === 'YES'),
                'default'  => $col['Default'],
                'extra'    => $col['Extra'] ?? ''
            ];
        }

        $snapshot['tables'][$table] = [
            'columns'     => $columns,
            'primary_key' => $info['data']['keys']['PRIMARY'] ?? []
        ];
    }

    return ['success' => true, 'json' => $snapshot];
}

function getLiveSchemaCanonical($pdo)
{
    $tablesResult = getTables($pdo);
    if (!$tablesResult['success']) {
        return ['success' => false, 'message' => 'Failed to get tables'];
    }

    $live = ['tables' => []];
    foreach ($tablesResult['data'] as $table) {
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        $info = getTableInfo($pdo, $table);
        if (!$info['success']) continue;

        $columns = [];
        foreach ($info['data']['columns'] as $col) {
            $columns[$col['Field']] = [
                'type'     => $col['Type'],
                'nullable' => ($col['Null'] === 'YES'),
                'default'  => $col['Default'],
                'extra'    => $col['Extra'] ?? ''
            ];
        }

        $live['tables'][$table] = [
            'columns'     => $columns,
            'primary_key' => $info['data']['keys']['PRIMARY'] ?? []
        ];
    }

    return ['success' => true, 'schema' => $live];
}

/**
 * Canonical type for comparison: convert to the local driver's dialect,
 * strip length hints that differ across engines, and normalize synonyms.
 */
function canonicalType($type)
{
    $t = strtolower(trim((string)$type));
    if ($t === '') return '';

    $t = preg_replace('/\s+unsigned\b/i', '', $t);
    $t = preg_replace('/\s+zerofill\b/i', '', $t);
    $t = preg_replace('/\s+without time zone\b/i', '', $t);

    if (isPostgres()) {
        $t = mysqlTypeToPg($t);
    } elseif (isMysql()) {
        $t = pgTypeToMysql($t);
    }

    $t = strtolower($t);

    $aliases = [
        'int'                 => 'integer',
        'int4'                => 'integer',
        'int8'                => 'bigint',
        'int2'                => 'smallint',
        'bool'                => 'boolean',
        'float8'              => 'double precision',
        'float4'              => 'real',
        'character varying'   => 'varchar',
        'double'              => 'double precision',
        'numeric'             => 'decimal',
    ];
    if (isset($aliases[$t])) return $aliases[$t];

    if (preg_match('/^varchar\((\d+)\)$/', $t, $m)) return 'varchar(' . (int)$m[1] . ')';
    if ($t === 'varchar') return 'varchar(255)';
    if (preg_match('/^decimal(\((\d+),(\d+)\))?$/', $t, $m)) {
        if (!empty($m[2])) return 'decimal(' . (int)$m[2] . ',' . (int)$m[3] . ')';
        return 'decimal';
    }
    if ($t === 'timestamp' || $t === 'datetime') return 'timestamp';
    if ($t === 'text' || $t === 'longtext' || $t === 'mediumtext' || $t === 'tinytext') return 'text';
    if ($t === 'bytea' || $t === 'blob' || $t === 'longblob' || $t === 'mediumblob' || $t === 'tinyblob') return 'bytea';
    if ($t === 'json' || $t === 'jsonb') return 'json';

    return $t;
}

function normalizeDefaultForCompare($default)
{
    if ($default === null) return '__NULL__';
    $d = strtolower(trim((string)$default));
    if ($d === 'null') return '__NULL__';
    if (in_array($d, ['current_timestamp', 'current_timestamp()', 'now()', 'current_timestamp(6)'], true)) {
        return 'current_timestamp';
    }
    if (preg_match("/^'(.*)'$/", $d, $m)) return $m[1];
    return $d;
}

function normalizeColumnForCompare($col)
{
    $type     = canonicalType($col['type'] ?? '');
    $nullable = !empty($col['nullable']);
    $default  = normalizeDefaultForCompare($col['default'] ?? null);
    $extra    = strtolower(trim((string)($col['extra'] ?? '')));
    if (strpos($extra, 'auto_increment') !== false) $extra = 'auto_increment';
    if (strpos($extra, 'on update current_timestamp') !== false) $extra = trim($extra . ' on update current_timestamp');
    return [
        'type'     => $type,
        'nullable' => $nullable,
        'default'  => $default,
        'extra'    => $extra
    ];
}

function columnsMatch($a, $b)
{
    $na = normalizeColumnForCompare($a);
    $nb = normalizeColumnForCompare($b);
    return $na['type'] === $nb['type']
        && $na['nullable'] === $nb['nullable']
        && $na['default'] === $nb['default']
        && $na['extra'] === $nb['extra'];
}

function renderColumnDefinition($name, $col)
{
    $qname = quoteIdentifier($name);
    $type  = toLocalType($col['type'] ?? 'text');
    $extra = strtolower((string)($col['extra'] ?? ''));
    $isAuto = (strpos($extra, 'auto_increment') !== false);

    if (isPostgres()) {
        if ($isAuto) {
            $type = preg_match('/^bigint/', $type) ? 'bigserial' : 'serial';
            return "$qname $type";
        }
        $def = "$qname $type";
        if (empty($col['nullable'])) $def .= " NOT NULL";
        if ($col['default'] !== null && $col['default'] !== '') {
            $lower = strtolower((string)$col['default']);
            if (in_array($lower, ['current_timestamp', 'current_timestamp()', 'now()'], true)) {
                $def .= " DEFAULT CURRENT_TIMESTAMP";
            } elseif ($lower === 'null') {
                $def .= " DEFAULT NULL";
            } elseif (is_numeric($col['default'])) {
                $def .= " DEFAULT " . $col['default'];
            } else {
                $def .= " DEFAULT " . var_export((string)$col['default'], true);
            }
        }
        return $def;
    }

    $def = "$qname $type";
    if (empty($col['nullable'])) $def .= " NOT NULL";

    if ($isAuto) $def .= " AUTO_INCREMENT";

    if ($col['default'] !== null && $col['default'] !== '') {
        $defaultVal = $col['default'];
        $lower = strtolower((string)$defaultVal);
        if (in_array($lower, ['current_timestamp', 'now()', 'current_timestamp()'], true)) {
            $def .= " DEFAULT CURRENT_TIMESTAMP";
        } elseif (preg_match('/^(int|tinyint|smallint|mediumint|bigint|decimal|numeric|float|double|real|bit|serial)/i', $type)) {
            $def .= " DEFAULT " . $defaultVal;
        } elseif ($lower === 'null') {
            $def .= " DEFAULT NULL";
        } else {
            $def .= " DEFAULT " . var_export((string)$defaultVal, true);
        }
    }

    if (strpos($extra, 'on update current_timestamp') !== false) {
        $def .= " ON UPDATE CURRENT_TIMESTAMP";
    }

    return $def;
}

function buildMigrationPlan($sourceJson, $liveSchema)
{
    $plan = [
        'tables_to_create'   => [],
        'columns_to_add'     => [],
        'columns_to_modify'  => [],
        'columns_unchanged'  => 0,
        'orphaned_columns'   => [],
        'orphaned_tables'    => [],
        'warnings'           => []
    ];

    $sourceTables = $sourceJson['tables'] ?? [];
    $liveTables   = $liveSchema['tables'] ?? [];

    foreach ($sourceTables as $table => $srcTable) {
        if (!isset($liveTables[$table])) {
            $plan['tables_to_create'][$table] = $srcTable;
            continue;
        }

        $srcCols  = $srcTable['columns'] ?? [];
        $liveCols = $liveTables[$table]['columns'] ?? [];

        foreach ($srcCols as $colName => $srcCol) {
            if (!isset($liveCols[$colName])) {
                $plan['columns_to_add'][] = [
                    'table'  => $table,
                    'column' => $colName,
                    'definition' => renderColumnDefinition($colName, $srcCol)
                ];
            } else {
                $liveCol = $liveCols[$colName];
                if (!columnsMatch($srcCol, $liveCol)) {
                    $plan['columns_to_modify'][] = [
                        'table'    => $table,
                        'column'   => $colName,
                        'from'     => $liveCol,
                        'to'       => $srcCol,
                        'definition' => renderColumnDefinition($colName, $srcCol)
                    ];

                    $srcNorm  = normalizeColumnForCompare($srcCol);
                    $liveNorm = normalizeColumnForCompare($liveCol);
                    if (
                        preg_match('/varchar\((\d+)\)/', $liveNorm['type'], $m1)
                        && preg_match('/varchar\((\d+)\)/', $srcNorm['type'], $m2)
                    ) {
                        if ((int)$m2[1] < (int)$m1[1]) {
                            $plan['warnings'][] = "Column `$table`.`$colName` is being shrunk from {$liveNorm['type']} to {$srcNorm['type']} — existing data may be truncated.";
                        }
                    }
                } else {
                    $plan['columns_unchanged']++;
                }
            }
        }

        foreach ($liveCols as $liveColName => $liveCol) {
            if (!isset($srcCols[$liveColName])) {
                $plan['orphaned_columns'][] = [
                    'table'  => $table,
                    'column' => $liveColName
                ];
            }
        }
    }

    foreach ($liveTables as $liveTableName => $liveTable) {
        if (!isset($sourceTables[$liveTableName])) {
            $plan['orphaned_tables'][] = $liveTableName;
        }
    }

    return $plan;
}

function applyMigrationPlan($pdo, $plan)
{
    $executed = 0;
    $errors   = [];

    foreach ($plan['tables_to_create'] as $table => $srcTable) {
        $sql = buildCreateTableStatement($table, $srcTable);
        $res = executeQuery($pdo, $sql);
        if ($res['success']) {
            $executed++;
        } else {
            $errors[] = "CREATE TABLE `$table` failed: " . ($res['message'] ?? 'unknown');
        }
    }

    foreach ($plan['columns_to_add'] as $change) {
        $qTable = quoteIdentifier($change['table']);
        $sql = "ALTER TABLE $qTable ADD COLUMN " . $change['definition'];
        $res = executeQuery($pdo, $sql);
        if ($res['success']) {
            $executed++;
        } else {
            $errors[] = "ADD COLUMN `{$change['table']}`.`{$change['column']}` failed: " . ($res['message'] ?? 'unknown');
        }
    }

    foreach ($plan['columns_to_modify'] as $change) {
        $qTable = quoteIdentifier($change['table']);
        $qCol   = quoteIdentifier($change['column']);
        $toType = toLocalType($change['to']['type'] ?? '');
        $nullable = !empty($change['to']['nullable']);
        $default  = $change['to']['default'] ?? null;
        $extra = strtolower((string)($change['to']['extra'] ?? ''));
        $isAuto = (strpos($extra, 'auto_increment') !== false);

        $res = ['success' => true];
        if (isMysql()) {
            $sql = "ALTER TABLE $qTable MODIFY COLUMN " . $change['definition'];
            $res = executeQuery($pdo, $sql);
        } elseif (isPostgres()) {
            if (!$isAuto) {
                $sql = "ALTER TABLE $qTable ALTER COLUMN $qCol TYPE $toType";
                $res = executeQuery($pdo, $sql);
                if ($res['success']) {
                    $nullSql = $nullable
                        ? "ALTER TABLE $qTable ALTER COLUMN $qCol DROP NOT NULL"
                        : "ALTER TABLE $qTable ALTER COLUMN $qCol SET NOT NULL";
                    $res = executeQuery($pdo, $nullSql);
                }
                if ($res['success']) {
                    if ($default === null) {
                        $res = executeQuery($pdo, "ALTER TABLE $qTable ALTER COLUMN $qCol DROP DEFAULT");
                    } else {
                        $lower = strtolower((string)$default);
                        $defExpr = in_array($lower, ['current_timestamp', 'now()', 'current_timestamp()'], true)
                            ? 'CURRENT_TIMESTAMP'
                            : (is_numeric($default) ? $default : $pdo->quote((string)$default));
                        $res = executeQuery($pdo, "ALTER TABLE $qTable ALTER COLUMN $qCol SET DEFAULT $defExpr");
                    }
                }
            }
        } else {
            $res = ['success' => false, 'message' => 'SQLite does not support MODIFY COLUMN.'];
        }
        if ($res['success']) {
            $executed++;
        } else {
            $errors[] = "MODIFY COLUMN `{$change['table']}`.`{$change['column']}` failed: " . ($res['message'] ?? 'unknown');
        }
    }

    return [
        'success'      => empty($errors),
        'executed'     => $executed,
        'errors'       => $errors
    ];
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    $pdo = getDBConnection($driver, $host, $port, $dbname, DB_CHARSET);
    $action = $_POST['action'];
    $response = ['success' => false, 'message' => 'Invalid action'];

    try {
        switch ($action) {
            case 'getTables':
                $response = getTables($pdo);
                break;
            case 'getTableInfo':
                $response = getTableInfo($pdo, $_POST['table'] ?? '');
                break;
            case 'getTableData':
                $limit = isset($_POST['limit']) ? intval($_POST['limit']) : 100;
                $offset = isset($_POST['offset']) ? intval($_POST['offset']) : 0;
                $response = getTableData($pdo, $_POST['table'] ?? '', $limit, $offset);
                break;
            case 'createTable':
                $response = createTable($pdo, $_POST['tableName'] ?? '', $_POST['columns'] ?? '');
                break;
            case 'dropTable':
                $response = dropTable($pdo, $_POST['table'] ?? '');
                break;
            case 'renameTable':
                $response = renameTable($pdo, $_POST['oldName'] ?? '', $_POST['newName'] ?? '');
                break;
            case 'addColumn':
                $response = addColumn($pdo, $_POST['table'] ?? '', $_POST['columnDef'] ?? '');
                break;
            case 'removeColumn':
                $response = removeColumn($pdo, $_POST['table'] ?? '', $_POST['columnName'] ?? '');
                break;
            case 'renameColumn':
                $response = renameColumn($pdo, $_POST['table'] ?? '', $_POST['oldName'] ?? '', $_POST['newName'] ?? '');
                break;
            case 'modifyColumn':
                $response = modifyColumn($pdo, $_POST['table'] ?? '', $_POST['columnName'] ?? '', $_POST['newDef'] ?? '');
                break;
            case 'setPrimaryKey':
                $response = setPrimaryKey($pdo, $_POST['table'] ?? '', $_POST['column'] ?? '');
                break;
            case 'setUniqueKey':
                $response = setUniqueKey($pdo, $_POST['table'] ?? '', $_POST['column'] ?? '');
                break;
            case 'dropKey':
                $response = dropKey($pdo, $_POST['table'] ?? '', $_POST['keyName'] ?? '');
                break;
            case 'insertRow':
                $data = [];
                $skipColumns = isset($_POST['skip_columns']) ? json_decode($_POST['skip_columns'], true) : [];
                $skipColumns = $skipColumns ?? [];
                foreach ($_POST as $key => $value) {
                    if (strpos($key, 'col_') === 0) {
                        $colName = substr($key, 4);
                        if (!in_array($colName, $skipColumns)) {
                            $data[$colName] = $value;
                        }
                    }
                }
                $response = insertRow($pdo, $_POST['table'] ?? '', $data);
                break;
            case 'updateRow':
                $data = [];
                $skipColumns = isset($_POST['skip_columns']) ? json_decode($_POST['skip_columns'] ?? [], true) : [];
                $skipColumns = $skipColumns ?? [];
                foreach ($_POST as $key => $value) {
                    if (strpos($key, 'col_') === 0) {
                        $colName = substr($key, 4);
                        if (!in_array($colName, $skipColumns)) {
                            $data[$colName] = $value;
                        }
                    }
                }
                $response = updateRow($pdo, $_POST['table'] ?? '', $data, $_POST['whereCol'] ?? '', $_POST['whereVal'] ?? '');
                break;
            case 'deleteRow':
                $response = deleteRow($pdo, $_POST['table'] ?? '', $_POST['whereCol'] ?? '', $_POST['whereVal'] ?? '');
                break;
            case 'truncateTable':
                $response = truncateTable($pdo, $_POST['table'] ?? '');
                break;
            case 'exportSQL':
                $tablesWithData = isset($_POST['tables_with_data']) ? json_decode($_POST['tables_with_data'], true) : [];
                $singleTable = $_POST['single_table'] ?? null;
                $response = exportDatabaseSQL($pdo, $tablesWithData, $singleTable);
                break;
            case 'importSQL':
                $isFile = isset($_POST['import_type']) && $_POST['import_type'] === 'file';
                if ($isFile) {
                    $response = importSQL($pdo, '', true);
                } else {
                    $sqlQuery = $_POST['sql_query'] ?? '';
                    $response = importSQL($pdo, $sqlQuery, false);
                }
                break;
            case 'executeQuery':
                $sqlQuery = $_POST['sql_query'] ?? '';
                $response = executeCustomQuery($pdo, $sqlQuery);
                break;
            case 'getTimezone':
                $timezone = getDBTimezone($pdo);
                $response = ['success' => true, 'timezone' => $timezone];
                break;
            case 'getCreateTableSQL':
                $response = getCreateTableSQL($pdo, $_POST['table'] ?? '');
                break;
            case 'migrationExport':
                $singleTable = $_POST['single_table'] ?? null;
                if ($singleTable === '') $singleTable = null;
                $response = exportSchemaJSON($pdo, $singleTable);
                break;

            case 'migrationPreview':
                $jsonRaw = $_POST['migration_json'] ?? '';
                $parsed = json_decode($jsonRaw, true);
                if (!is_array($parsed) || !isset($parsed['tables'])) {
                    $response = ['success' => false, 'message' => 'Invalid migration JSON'];
                    break;
                }
                $liveRes = getLiveSchemaCanonical($pdo);
                if (!$liveRes['success']) {
                    $response = $liveRes;
                    break;
                }
                $plan = buildMigrationPlan($parsed, $liveRes['schema']);
                $response = ['success' => true, 'plan' => $plan];
                break;

            case 'migrationApply':
                $jsonRaw = $_POST['migration_json'] ?? '';
                $parsed = json_decode($jsonRaw, true);
                if (!is_array($parsed) || !isset($parsed['tables'])) {
                    $response = ['success' => false, 'message' => 'Invalid migration JSON'];
                    break;
                }
                $liveRes = getLiveSchemaCanonical($pdo);
                if (!$liveRes['success']) {
                    $response = $liveRes;
                    break;
                }
                $plan = buildMigrationPlan($parsed, $liveRes['schema']);
                $apply = applyMigrationPlan($pdo, $plan);
                $response = [
                    'success'  => $apply['success'],
                    'executed' => $apply['executed'],
                    'errors'   => $apply['errors'],
                    'message'  => $apply['success']
                        ? "Migration applied. {$apply['executed']} statement(s) executed."
                        : "Migration finished with errors."
                ];
                break;
        }
    } catch (Exception $e) {
        $response = ['success' => false, 'message' => $e->getMessage()];
    }

    if ($action === 'exportSQL' && $response['success']) {
        header('Content-Type: application/sql');
        $filename = DB_NAME . '_backup_' . date('Y-m-d_H-i-s');
        if (isset($_POST['single_table']) && $_POST['single_table']) {
            $filename .= '_' . $_POST['single_table'];
        }
        header('Content-Disposition: attachment; filename="' . $filename . '.sql"');
        header('Pragma: no-cache');
        header('Expires: 0');
        echo $response['sql'];
        exit;
    }

    if ($action === 'migrationExport' && $response['success']) {
        header('Content-Type: application/json');
        $filename = DB_NAME . '_migration_' . date('Y-m-d_H-i-s') . '.json';
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');
        echo json_encode($response['json'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }

    echo json_encode($response);
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Manager - <?= $dbname ?></title>
    <?= ctrx_icons() ?>
    <link rel="stylesheet" href="/views/code/src/style/dtbs.css">
</head>

<body>

    <div class="container" id="app">
        <div class="header">
            <div class="db-header">
                <h2>
                    <span class="icon"></span>CTRX DBMS</span>
                    <button class="eye-icon" onclick="showCredentialsModal()" title="View Database Credentials"><span class="icon"></span></button>
                </h2>

            </div>

            <div class="db-header-actions">
                <button class="btn btn-success btn-sm export-sql-btn" onclick="showExportModal()">
                    <span class="icon"></span>Export SQL
                </button>
                <button class="btn btn-info btn-sm" onclick="showImportModal()">
                    <span class="icon"></span>Import SQL
                </button>
                <button class="btn btn-warning btn-sm" onclick="showMigrationModal()">
                    <span class="icon"></span>Migration
                </button>
                <button class="btn btn-outline-secondary btn-sm" onclick="refreshAll()">
                    <span class="icon"></span>Refresh
                </button>
                <a href="/ctrx">
                    <button class="btn btn-outline-secondary btn-sm"><span class="icon"></span>Home</button>
                </a>
            </div>
        </div>

        <div class="query-wrapper">
            <div class="input-group">
                <textarea class="form-control" id="queryInput" placeholder="Enter SQL query here... (e.g., SELECT * FROM users)"></textarea>
                <button class="btn btn-primary" onclick="executeCustomQuery()">
                    <span class="icon"></span>Execute
                </button>
            </div>
            <div id="queryResultContainer" class="query-result-container"></div>
        </div>

        <div id="alertContainer"></div>

        <div class="row">
            <div class="col-md-3">
                <div class="card sidebar">
                    <div class="card-header">
                        <h5><span class="icon"></span>Tables</h5>
                        <button class="btn btn-primary btn-sm" onclick="showCreateTableModal()">
                            <span class="icon"></span>New
                        </button>
                    </div>
                    <div id="tableList">
                        <div class="text-center text-muted py-3">Loading tables...</div>
                    </div>
                    <hr style="margin: 15px 0;">
                    <div>
                        <button class="btn btn-outline-danger btn-sm w-100" onclick="dropTable()">
                            <span class="icon"></span>Drop Table
                        </button>
                        <button class="btn btn-outline-secondary btn-sm w-100 mt-2" onclick="showRenameTableModal()">
                            <span class="icon"></span>Rename Table
                        </button>
                    </div>
                </div>
            </div>

            <div class="col-md-9">
                <div class="card main-content">
                    <div id="tableContent">
                        <div class="text-center text-muted py-5">
                            <div style="font-size: 48px; margin-bottom: 15px;">📊</div>
                            <p>Select a table from the left to manage it</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="credentialsModal">
        <div class="modal">
            <div class="modal-header">
                <h5><span class="icon"><span class="icon"></span></span> Database Credentials</h5>
                <button class="btn-close" onclick="closeModal('credentialsModal')">×</button>
            </div>
            <div align="center" style="margin-top: 5px;">
                <span class="" id="timezoneDisplay"><span class="icon"></span> Loading timezone...</span>
            </div>
            <div class="modal-body">
                <?php
                $actualPassword = env('dbpass');
                $displayPassword = $actualPassword ? '••••••••' : '(empty)';
                ?>
                <div class="credential-item">
                    <span class="label">HOST (dbhost)</span>
                    <span class="value" id="cred_host"><?= env('dbhost') ?></span>
                    <button class="btn btn-sm btn-outline-secondary copy-btn" onclick="copyCredential('cred_host')"><span class="icon"></span></button>
                </div>
                <div class="credential-item">
                    <span class="label">PORT (dbport)</span>
                    <span class="value" id="cred_port"><?= env('dbport') ?: '3306' ?></span>
                    <button class="btn btn-sm btn-outline-secondary copy-btn" onclick="copyCredential('cred_port')"><span class="icon"></span></button>
                </div>
                <div class="credential-item">
                    <span class="label">DATABASE (database)</span>
                    <span class="value" id="cred_database"><?= env('database') ?></span>
                    <button class="btn btn-sm btn-outline-secondary copy-btn" onclick="copyCredential('cred_database')"><span class="icon"></span></button>
                </div>
                <div class="credential-item">
                    <span class="label">USER (dbuser)</span>
                    <span class="value" id="cred_user"><?= env('dbuser') ?></span>
                    <button class="btn btn-sm btn-outline-secondary copy-btn" onclick="copyCredential('cred_user')"><span class="icon"></span></button>
                </div>
                <div class="credential-item">
                    <span class="label">PASSWORD (dbpass)</span>
                    <span class="value" id="cred_password" data-actual="<?= htmlspecialchars($actualPassword) ?>"><?= $displayPassword ?></span>
                    <button class="btn btn-sm btn-outline-secondary copy-btn" onclick="copyCredential('cred_password')"><span class="icon"></span></button>
                </div>
                <div class="credential-item">
                    <span class="label">CHARSET (dbcharset)</span>
                    <span class="value" id="cred_charset"><?= env('dbcharset') ?: 'utf8mb4' ?></span>
                    <button class="btn btn-sm btn-outline-secondary copy-btn" onclick="copyCredential('cred_charset')"><span class="icon"></span></button>
                </div>
                <div class="credential-item">
                    <span class="label">DRIVER (dbdriver)</span>
                    <span class="value" id="cred_driver"><?= env('dbdriver') ?: 'mysql' ?></span>
                    <button class="btn btn-sm btn-outline-secondary copy-btn" onclick="copyCredential('cred_driver')"><span class="icon"></span></button>
                </div>
                <div style="margin-top: 15px; text-align: center;">
                    <button class="btn btn-primary btn-sm" onclick="copyAllCredentials()"><span class="icon"></span> Copy All Credentials</button>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('credentialsModal')">Close</button>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="exportModal">
        <div class="modal">
            <div class="modal-header">
                <h5><span class="icon"></span>Export Database as SQL</h5>
                <button class="btn-close" onclick="closeModal('exportModal')">×</button>
            </div>
            <div class="modal-body">
                <p style="margin-bottom: 12px; color: #6c757d; font-size: 14px;">
                    Select which tables should include data in the export.
                    <strong>Unchecked tables will export structure only</strong> (no data).
                </p>

                <div class="select-all-container">
                    <input type="checkbox" id="selectAllTables" onchange="toggleAllTables()">
                    <label for="selectAllTables">Select All Tables</label>
                    <span class="hint">Include data for all tables</span>
                </div>

                <div id="tableCheckboxList" class="checkbox-list">
                </div>

                <div style="margin-top: 10px; font-size: 13px; color: #6c757d;">
                    <span id="selectedCount">0</span> tables selected to include data
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('exportModal')">Cancel</button>
                <button class="btn btn-success" onclick="exportSQL()">
                    <span class="icon"></span>Export SQL
                </button>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="importModal">
        <div class="modal modal-lg">
            <div class="modal-header">
                <h5><span class="icon"></span> Import SQL</h5>
                <button class="btn-close" onclick="closeModal('importModal')">×</button>
            </div>
            <div class="modal-body">
                <div class="import-tabs">
                    <div class="import-tab active" data-tab="file" onclick="switchImportTab('file')"><span class="icon"></span> Upload SQL File</div>
                    <div class="import-tab" data-tab="paste" onclick="switchImportTab('paste')"><span class="icon"></span> Paste Query</div>
                </div>

                <div class="import-panel active" id="importPanelFile">
                    <p style="margin-bottom: 12px; color: #6c757d; font-size: 14px;">
                        Upload a <strong>.sql</strong> file to import. The file can contain multiple statements separated by semicolons.
                    </p>
                    <div class="file-upload-area" id="fileDropArea">
                        <div style="font-size: 48px; margin-bottom: 10px;">📄</div>
                        <p>
                            <span class="file-label" onclick="document.getElementById('sqlFileInput').click()">
                                Click to select a SQL file
                            </span>
                            or drag and drop here
                        </p>
                        <input type="file" id="sqlFileInput" accept=".sql,.txt" onchange="handleFileSelect(event)">
                        <div class="file-info">Supported: .sql files</div>
                        <div class="file-selected" id="fileSelectedInfo">
                            📎 Selected: <span id="selectedFileName"></span>
                        </div>
                    </div>
                    <div style="margin-top: 10px; font-size: 13px; color: #6c757d;">
                        <span id="importFileStatus">No file selected</span>
                    </div>
                </div>

                <div class="import-panel" id="importPanelPaste">
                    <p style="margin-bottom: 12px; color: #6c757d; font-size: 14px;">
                        Paste your SQL query below. Multiple statements separated by semicolons are supported.
                    </p>
                    <textarea id="sqlPasteInput" class="form-control" rows="12"
                        placeholder="-- Paste your SQL here
CREATE TABLE IF NOT EXISTS users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100)
);
INSERT IGNORE INTO users (id, name) VALUES (1, 'John');"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('importModal')">Cancel</button>
                <button class="btn btn-primary" onclick="importSQL()">
                    <span class="icon">▶️</span> Import
                </button>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="migrationModal">
        <div class="modal modal-lg">
            <div class="modal-header">
                <h5><span class="icon">🧬</span>Migration (Tables &amp; Columns)</h5>
                <button class="btn-close" onclick="closeModal('migrationModal')">×</button>
            </div>
            <div class="modal-body" style="display:block;">

                <div class="import-tabs">
                    <div class="import-tab active" data-tab="export" onclick="switchMigrationTab('export')"><span class="icon"></span> Export JSON</div>
                    <div class="import-tab" data-tab="import" onclick="switchMigrationTab('import')"><span class="icon"></span> Import JSON</div>
                </div>

                <div class="import-panel active" id="migrationPanelExport">
                    <p style="margin-bottom: 12px; color: #6c757d; font-size: 14px;">
                        Export a JSON snapshot of <strong>tables and columns only</strong>.
                        No data is included. Use this file to migrate structure to another environment.
                    </p>

                    <div class="select-all-container">
                        <input type="checkbox" id="selectAllMigrationTables" onchange="toggleAllMigrationTables()">
                        <label for="selectAllMigrationTables">Select All Tables</label>
                        <span class="hint">Empty selection = export all tables</span>
                    </div>

                    <div id="migrationTableCheckboxList" class="checkbox-list"></div>

                    <div style="margin-top: 10px; font-size: 13px; color: #6c757d;">
                        <span id="migrationSelectedCount">0</span> tables selected
                    </div>
                </div>

                <div class="import-panel" id="migrationPanelImport">
                    <p style="margin-bottom: 12px; color: #6c757d; font-size: 14px;">
                        Upload a migration JSON file. CTR-X will compare it against the live database
                        and show only the changes (new tables, new columns, modified columns).
                        No data is touched, and nothing is ever dropped automatically.
                    </p>

                    <div class="file-upload-area" id="migrationDropArea">
                        <div style="font-size: 48px; margin-bottom: 10px;">🧬</div>
                        <p>
                            <span class="file-label" onclick="document.getElementById('migrationFileInput').click()">
                                Click to select a migration JSON file
                            </span>
                            or drag and drop here
                        </p>
                        <input type="file" id="migrationFileInput" accept=".json" onchange="handleMigrationFileSelect(event)">
                        <div class="file-info">Supported: .json</div>
                        <div class="file-selected" id="migrationFileSelectedInfo">
                            📎 Selected: <span id="migrationSelectedFileName"></span>
                        </div>
                    </div>

                    <div style="margin-top: 10px; font-size: 13px; color: #6c757d;">
                        <span id="migrationFileStatus">No file selected</span>
                    </div>

                    <div id="migrationPreviewContainer" style="margin-top: 15px;"></div>
                </div>

            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('migrationModal')">Close</button>
                <button class="btn btn-success" id="migrationExportBtn" onclick="migrationExportJSON()">
                    <span class="icon">📤</span> Export JSON
                </button>
                <button class="btn btn-primary" id="migrationPreviewBtn" style="display:none;" onclick="migrationPreview()">
                    <span class="icon">🔍</span> Preview Changes
                </button>
                <button class="btn btn-warning" id="migrationApplyBtn" style="display:none;" onclick="migrationApply()">
                    <span class="icon">▶️</span> Apply Migration
                </button>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="createTableModal">
        <div class="modal modal-lg">
            <div class="modal-header">
                <h5><span class="icon"></span> Create Table</h5>
                <button class="btn-close" onclick="closeModal('createTableModal')">×</button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Table Name</label>
                    <input id="newTableName" class="form-control" placeholder="e.g., products">
                </div>
                <div class="mb-3">
                    <label class="form-label">Column Definitions</label>
                    <textarea id="newTableColumns" class="form-control" rows="6" placeholder="id INT PRIMARY KEY AUTO_INCREMENT,&#10;name VARCHAR(100) NOT NULL,&#10;price DECIMAL(10,2),&#10;created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP"></textarea>
                    <small class="text-muted">Separate columns with commas. Use standard MySQL column definitions.</small>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('createTableModal')">Cancel</button>
                <button class="btn btn-primary" onclick="createTable()">Create Table</button>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="addColumnModal">
        <div class="modal">
            <div class="modal-header">
                <h5><span class="icon"></span> Add Column</h5>
                <button class="btn-close" onclick="closeModal('addColumnModal')">×</button>
            </div>
            <div class="modal-body">
                <label class="form-label">Column Definition</label>
                <input id="addColumnDef" class="form-control" placeholder="email VARCHAR(100) NOT NULL">
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('addColumnModal')">Cancel</button>
                <button class="btn btn-primary" onclick="addColumn()">Add Column</button>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="removeColumnModal">
        <div class="modal">
            <div class="modal-header">
                <h5><span class="icon"></span>Remove Column</h5>
                <button class="btn-close" onclick="closeModal('removeColumnModal')">×</button>
            </div>
            <div class="modal-body">
                <p style="margin-bottom: 12px; color: #6c757d; font-size: 14px;">
                    Select a column to remove from table <strong id="removeColumnTableName"></strong>.
                    <span style="color: #dc3545;">⚠️ This action cannot be undone!</span>
                </p>

                <label class="form-label">Column Name</label>
                <select id="removeColumnSelect" class="form-control">
                    <option value="">— Select a column —</option>
                </select>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('removeColumnModal')">Cancel</button>
                <button class="btn btn-danger" onclick="removeColumn()">
                    <span class="icon"></span>Remove Column
                </button>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="renameColumnModal">
        <div class="modal">
            <div class="modal-header">
                <h5><span class="icon"></span>Rename Column</h5>
                <button class="btn-close" onclick="closeModal('renameColumnModal')">×</button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Current Column Name</label>
                    <input id="renameOldCol" class="form-control" placeholder="old_column_name">
                </div>
                <div class="mb-3">
                    <label class="form-label">New Column Name</label>
                    <input id="renameNewCol" class="form-control" placeholder="new_column_name">
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('renameColumnModal')">Cancel</button>
                <button class="btn btn-warning" onclick="renameColumn()">Rename</button>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="modifyColumnModal">
        <div class="modal">
            <div class="modal-header">
                <h5><span class="icon"></span> Modify Column</h5>
                <button class="btn-close" onclick="closeModal('modifyColumnModal')">×</button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Column Name</label>
                    <input id="modifyColName" class="form-control" placeholder="column_name">
                </div>
                <div class="mb-3">
                    <label class="form-label">New Definition</label>
                    <input id="modifyColDef" class="form-control" placeholder="VARCHAR(255) NOT NULL">
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('modifyColumnModal')">Cancel</button>
                <button class="btn btn-warning" onclick="modifyColumn()">Modify</button>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="keyModal">
        <div class="modal">
            <div class="modal-header">
                <h5><span class="icon"></span> Manage Keys</h5>
                <button class="btn-close" onclick="closeModal('keyModal')">×</button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Set PRIMARY KEY</label>
                    <div class="input-group">
                        <input id="pkColumn" class="form-control" placeholder="column_name">
                        <button class="btn btn-primary" onclick="setPrimaryKey()">Set</button>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Set UNIQUE KEY</label>
                    <div class="input-group">
                        <input id="uniqueColumn" class="form-control" placeholder="column_name">
                        <button class="btn btn-info" onclick="setUniqueKey()">Set</button>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Drop Key</label>
                    <div class="input-group">
                        <input id="dropKeyName" class="form-control" placeholder="key_name (or PRIMARY)">
                        <button class="btn btn-danger" onclick="dropKey()">Drop</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="renameTableModal">
        <div class="modal">
            <div class="modal-header">
                <h5><span class="icon"></span>Rename Table</h5>
                <button class="btn-close" onclick="closeModal('renameTableModal')">×</button>
            </div>
            <div class="modal-body">
                <label class="form-label">New Table Name</label>
                <input id="renameTableName" class="form-control" placeholder="new_table_name">
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('renameTableModal')">Cancel</button>
                <button class="btn btn-warning" onclick="renameTable()">Rename</button>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="insertRowModal">
        <div class="modal modal-lg">
            <div class="modal-header">
                <h5><span class="icon"></span> Insert Row</h5>
                <button class="btn-close" onclick="closeModal('insertRowModal')">×</button>
            </div>
            <div class="modal-body" id="insertRowFields">
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('insertRowModal')">Cancel</button>
                <button class="btn btn-success" onclick="insertRow()">Insert</button>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="editRowModal">
        <div class="modal modal-lg">
            <div class="modal-header">
                <h5><span class="icon"></span> Edit Row</h5>
                <button class="btn-close" onclick="closeModal('editRowModal')">×</button>
            </div>
            <div class="modal-body" id="editRowFields">

            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('editRowModal')">Cancel</button>
                <button class="btn btn-primary" onclick="updateRow()">Update</button>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="createCodeModal">
        <div class="modal modal-lg">
            <div class="modal-header">
                <h5><span class="icon"></span> Create Table SQL</h5>
                <button class="btn-close" onclick="closeModal('createCodeModal')">×</button>
            </div>
            <div class="modal-body">
                <p style="margin-bottom: 12px; color: #6c757d; font-size: 14px;">
                    SQL statement to create table <strong id="createCodeTableName"></strong>
                </p>
                <div class="sql-code-block" id="createCodeContent">
                    Loading...
                </div>
                <div style="margin-top: 10px;">
                    <button class="btn btn-sm btn-outline-secondary" onclick="copyCreateCode()"><span class="icon"></span> Copy SQL</button>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('createCodeModal')">Close</button>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="exportSingleModal">
        <div class="modal">
            <div class="modal-header">
                <h5><span class="icon"></span> Export Table: <span id="exportSingleTableName"></span></h5>
                <button class="btn-close" onclick="closeModal('exportSingleModal')">×</button>
            </div>
            <div class="modal-body">
                <p style="margin-bottom: 12px; color: #6c757d; font-size: 14px;">
                    Export the table <strong id="exportSingleTableNameStrong"></strong> with or without data.
                </p>
                <div style="margin: 10px 0;">
                    <label style="display: block; margin-bottom: 8px; font-weight: 500;">Include Data?</label>
                    <div style="display: flex; gap: 20px;">
                        <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                            <input type="radio" name="single_export_data" value="1">
                            Yes, include data
                        </label>
                        <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                            <input type="radio" name="single_export_data" value="0" checked>
                            No, structure only
                        </label>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('exportSingleModal')">Cancel</button>
                <button class="btn btn-success" onclick="exportSingleTable()">
                    <span class="icon"></span>Export
                </button>
            </div>
        </div>
    </div>

    <script>
        let currentTable = null;
        let currentColumns = [];
        let currentKeys = [];
        let tableData = [];
        let allTableNames = [];
        let selectedFile = null;
        let currentPage = 0;
        let totalRecords = 0;
        const dataLimit = 100;
        let filteredData = [];

        let migrationFileText = null;
        let migrationFileName = null;
        let migrationCurrentTab = 'export';

        function openModal(id) {
            document.getElementById(id).classList.add('show');
        }

        function closeModal(id) {
            document.getElementById(id).classList.remove('show');
        }

        document.addEventListener('click', function(e) {
            if (e.target.classList.contains('modal-overlay')) {
                e.target.classList.remove('show');
            }
        });

        function showAlert(message, type = 'info') {
            const container = document.getElementById('alertContainer');
            const alert = document.createElement('div');
            alert.className = `alert alert-${type} alert-dismissible`;
            alert.innerHTML = `
        ${message}
        <button class="btn-close" onclick="this.parentElement.remove()">×</button>
    `;
            container.appendChild(alert);
            setTimeout(() => {
                if (alert.parentElement) alert.remove();
            }, 5000);
        }

        function showLoading(element) {
            if (!element) return;
            element.classList.add('loading');
            element.innerHTML = '<div class="text-center py-3"><span class="spinner-border"></span> Loading...</div>';
        }

        function hideLoading(element) {
            if (!element) return;
            element.classList.remove('loading');
        }

        function showCredentialsModal() {
            openModal('credentialsModal');
        }

        async function apiRequest(action, data = {}) {
            data.action = action;
            const formData = new FormData();
            for (const key in data) {
                formData.append(key, data[key]);
            }
            try {
                const response = await fetch(window.location.href, {
                    method: 'POST',
                    body: formData
                });

                const contentType = response.headers.get('Content-Type');
                if (contentType && contentType.includes('application/sql')) {
                    const blob = await response.blob();
                    const url = URL.createObjectURL(blob);
                    const a = document.createElement('a');
                    a.href = url;
                    a.download = '<?= $dbname ?>_backup_' + new Date().toISOString().slice(0, 19).replace(/[:-]/g, '_') + '.sql';
                    document.body.appendChild(a);
                    a.click();
                    a.remove();
                    URL.revokeObjectURL(url);
                    return {
                        success: true,
                        message: 'SQL export started'
                    };
                }

                if (contentType && contentType.includes('application/json') && response.headers.get('Content-Disposition')) {
                    const blob = await response.blob();
                    const url = URL.createObjectURL(blob);
                    const a = document.createElement('a');
                    const disposition = response.headers.get('Content-Disposition');
                    let filename = 'migration.json';
                    const match = disposition.match(/filename="?([^";]+)"?/);
                    if (match) filename = match[1];
                    a.href = url;
                    a.download = filename;
                    document.body.appendChild(a);
                    a.click();
                    a.remove();
                    URL.revokeObjectURL(url);
                    return {
                        success: true,
                        message: 'Migration JSON export started'
                    };
                }

                const result = await response.json();
                if (!result.success) {
                    showAlert(result.message || 'Operation failed', 'danger');
                }
                return result;
            } catch (error) {
                showAlert('Network error: ' + error.message, 'danger');
                return {
                    success: false,
                    message: error.message
                };
            }
        }

        async function showExportModal() {
            if (allTableNames.length === 0) {
                const result = await apiRequest('getTables');
                if (result.success && result.data) {
                    allTableNames = result.data;
                } else {
                    showAlert('Failed to load tables', 'danger');
                    return;
                }
            }

            const container = document.getElementById('tableCheckboxList');
            if (allTableNames.length === 0) {
                container.innerHTML = '<div class="text-muted text-center">No tables found</div>';
            } else {
                document.querySelector("#selectAllTables").checked = false;
                container.innerHTML = allTableNames.map(table => `
                    <div class="checkbox-item">
                        <input type="checkbox" id="table_${table}" value="${table}" onchange="updateSelectedCount()">
                        <label for="table_${table}">${table}</label>
                    </div>
                `).join('');
            }

            updateSelectedCount();
            openModal('exportModal');
        }

        function toggleAllTables() {
            const checked = document.getElementById('selectAllTables').checked;
            document.querySelectorAll('#tableCheckboxList input[type="checkbox"]').forEach(cb => {
                cb.checked = checked;
            });
            updateSelectedCount();
        }

        function updateSelectedCount() {
            const checked = document.querySelectorAll('#tableCheckboxList input[type="checkbox"]:checked').length;
            document.getElementById('selectedCount').textContent = checked;
        }

        async function exportSQL() {
            const selectedTables = [];
            document.querySelectorAll('#tableCheckboxList input[type="checkbox"]:checked').forEach(cb => {
                selectedTables.push(cb.value);
            });

            closeModal('exportModal');

            const btn = document.querySelector('.export-sql-btn');
            const originalText = btn.innerHTML;
            btn.innerHTML = '⏳ Exporting...';
            btn.disabled = true;

            try {
                const result = await apiRequest('exportSQL', {
                    tables_with_data: JSON.stringify(selectedTables)
                });
                if (result.success) {
                    showAlert('Database exported successfully!', 'success');
                }
            } catch (error) {
                showAlert('Export failed: ' + error.message, 'danger');
            } finally {
                btn.innerHTML = originalText;
                btn.disabled = false;
            }
        }

        function showImportModal() {
            document.getElementById('sqlFileInput').value = '';
            document.getElementById('fileSelectedInfo').classList.remove('show');
            document.getElementById('selectedFileName').textContent = '';
            document.getElementById('importFileStatus').textContent = 'No file selected';
            document.getElementById('sqlPasteInput').value = '';
            selectedFile = null;
            openModal('importModal');
        }

        function switchImportTab(tab) {
            document.querySelectorAll('.import-tab').forEach(el => el.classList.remove('active'));
            document.querySelector(`.import-tab[data-tab="${tab}"]`).classList.add('active');
            document.querySelectorAll('.import-panel').forEach(el => el.classList.remove('active'));
            document.getElementById(`importPanel${tab.charAt(0).toUpperCase() + tab.slice(1)}`).classList.add('active');
        }

        function handleFileSelect(event) {
            const file = event.target.files[0];
            if (file) {
                selectedFile = file;
                document.getElementById('selectedFileName').textContent = file.name + ' (' + (file.size / 1024).toFixed(1) +
                    ' KB)';
                document.getElementById('fileSelectedInfo').classList.add('show');
                document.getElementById('importFileStatus').textContent = '✅ File selected: ' + file.name;
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            const dropArea = document.getElementById('fileDropArea');
            if (dropArea) {
                dropArea.addEventListener('dragover', function(e) {
                    e.preventDefault();
                    this.style.borderColor = '#0d6efd';
                    this.style.background = '#e9ecef';
                });
                dropArea.addEventListener('dragleave', function(e) {
                    e.preventDefault();
                    this.style.borderColor = '#ced4da';
                    this.style.background = '#fafbfc';
                });
                dropArea.addEventListener('drop', function(e) {
                    e.preventDefault();
                    this.style.borderColor = '#ced4da';
                    this.style.background = '#fafbfc';
                    const files = e.dataTransfer.files;
                    if (files.length > 0) {
                        const file = files[0];
                        if (file.name.endsWith('.sql') || file.name.endsWith('.txt')) {
                            selectedFile = file;
                            document.getElementById('sqlFileInput').files = files;
                            document.getElementById('selectedFileName').textContent = file.name + ' (' + (file
                                .size / 1024).toFixed(1) + ' KB)';
                            document.getElementById('fileSelectedInfo').classList.add('show');
                            document.getElementById('importFileStatus').textContent = '✅ File selected: ' + file
                                .name;
                        } else {
                            showAlert('Please select a .sql file', 'warning');
                        }
                    }
                });
            }

            loadTimezone();

            document.getElementById('queryInput').addEventListener('keydown', function(e) {
                if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
                    e.preventDefault();
                    executeCustomQuery();
                }
            });

            const mDrop = document.getElementById('migrationDropArea');
            if (mDrop) {
                mDrop.addEventListener('dragover', function(e) {
                    e.preventDefault();
                    this.style.borderColor = '#0d6efd';
                    this.style.background = '#e9ecef';
                });
                mDrop.addEventListener('dragleave', function(e) {
                    e.preventDefault();
                    this.style.borderColor = '#ced4da';
                    this.style.background = '#fafbfc';
                });
                mDrop.addEventListener('drop', function(e) {
                    e.preventDefault();
                    this.style.borderColor = '#ced4da';
                    this.style.background = '#fafbfc';
                    const files = e.dataTransfer.files;
                    if (files.length > 0) {
                        const file = files[0];
                        if (file.name.endsWith('.json')) {
                            const reader = new FileReader();
                            reader.onload = function(ev) {
                                migrationFileText = ev.target.result;
                                migrationFileName = file.name;
                                document.getElementById('migrationSelectedFileName').textContent =
                                    file.name + ' (' + (file.size / 1024).toFixed(1) + ' KB)';
                                document.getElementById('migrationFileSelectedInfo').classList.add('show');
                                document.getElementById('migrationFileStatus').textContent =
                                    '✅ File selected: ' + file.name;
                                document.getElementById('migrationPreviewBtn').style.display = '';
                            };
                            reader.readAsText(file);
                        } else {
                            showAlert('Please select a .json file', 'warning');
                        }
                    }
                });
            }
        });

        async function loadTimezone() {
            try {
                const result = await apiRequest('getTimezone');
                if (result.success && result.timezone) {
                    let timezone = result.timezone?.timezone ?? undefined;
                    let ctime = result.timezone?.ctime ?? undefined;
                    let timeandctime = `${ctime}<br><span class="icon"></span>Timezone: ${timezone}`;
                    document.getElementById('timezoneDisplay').innerHTML = timeandctime;
                } else {
                    document.getElementById('timezoneDisplay').innerText = '⏰ Timezone: Unknown';
                }
            } catch (error) {
                document.getElementById('timezoneDisplay').innerText = '⏰ Timezone: Error';
            }
        }

        async function importSQL() {
            const activeTab = document.querySelector('.import-tab.active');
            const tabType = activeTab ? activeTab.dataset.tab : 'file';

            const btn = document.querySelector('#importModal .modal-footer .btn-primary');
            const originalText = btn.innerHTML;
            btn.innerHTML = '⏳ Importing...';
            btn.disabled = true;

            try {
                let result;

                if (tabType === 'file') {
                    if (!selectedFile) {
                        showAlert('Please select a SQL file to import', 'warning');
                        btn.innerHTML = originalText;
                        btn.disabled = false;
                        return;
                    }

                    const formData = new FormData();
                    formData.append('action', 'importSQL');
                    formData.append('import_type', 'file');
                    formData.append('sql_file', selectedFile);

                    const response = await fetch(window.location.href, {
                        method: 'POST',
                        body: formData
                    });
                    result = await response.json();

                } else {
                    const query = document.getElementById('sqlPasteInput').value.trim();
                    if (!query) {
                        showAlert('Please paste a SQL query to import', 'warning');
                        btn.innerHTML = originalText;
                        btn.disabled = false;
                        return;
                    }
                    result = await apiRequest('importSQL', {
                        import_type: 'paste',
                        sql_query: query
                    });
                }

                if (result.success) {
                    showAlert(result.message || 'Import completed successfully!', 'success');
                    closeModal('importModal');
                    await loadTables();
                    if (currentTable) {
                        await loadTableInfo();
                        await loadTableData();
                    } else {
                        await loadTables();
                    }
                } else {
                    showAlert(result.message || 'Import failed', 'danger');
                }
            } catch (error) {
                showAlert('Import error: ' + error.message, 'danger');
            } finally {
                btn.innerHTML = originalText;
                btn.disabled = false;
            }
        }

        function showRemoveColumnModal() {
            if (!currentTable) {
                showAlert('Please select a table first', 'warning');
                return;
            }

            if (!currentColumns.length) {
                showAlert('No columns found in this table', 'warning');
                return;
            }

            document.getElementById('removeColumnTableName').textContent = currentTable;

            const select = document.getElementById('removeColumnSelect');
            select.innerHTML = '<option value="">— Select a column —</option>';

            currentColumns.forEach(col => {
                const option = document.createElement('option');
                option.value = col.Field;
                option.textContent = col.Field + ' (' + col.Type + ')';
                select.appendChild(option);
            });

            openModal('removeColumnModal');
        }

        async function removeColumn() {
            const select = document.getElementById('removeColumnSelect');
            const columnName = select.value.trim();

            if (!columnName) {
                showAlert('Please select a column to remove', 'warning');
                return;
            }

            if (!confirm(`Are you sure you want to remove column "${columnName}" from table "${currentTable}"? This cannot be undone!`)) {
                return;
            }

            const result = await apiRequest('removeColumn', {
                table: currentTable,
                columnName: columnName
            });

            if (result.success) {
                showAlert(`Column "${columnName}" removed successfully`, 'success');
                closeModal('removeColumnModal');
                await loadTableInfo();
                await loadTableData();
            } else {
                window.scrollTo({
                    top: 0,
                    behavior: "smooth"
                });
                closeModal('removeColumnModal');
            }
        }

        async function loadTables() {
            const container = document.getElementById('tableList');
            if (!container) return;
            showLoading(container);
            const result = await apiRequest('getTables');
            hideLoading(container);
            if (result.success && result.data) {
                allTableNames = result.data;
                if (result.data.length === 0) {
                    container.innerHTML = '<div class="text-muted text-center py-3">No tables found</div>';
                } else {
                    container.innerHTML = result.data.map(table => `
                <div class="table-list-item ${currentTable === table ? 'active' : ''}" 
                     onclick="selectTable('${table}')">
                    <span>📊 ${table}</span>
                </div>
            `).join('');
                }
            } else {
                container.innerHTML = '<div class="text-danger text-center py-3">Failed to load tables</div>';
            }
        }

        async function selectTable(table) {
            currentTable = table;
            currentPage = 0;
            totalRecords = 0;
            filteredData = [];
            await loadTables();
            await loadTableInfo();
            await loadTableData();
        }

        async function loadTableInfo() {
            if (!currentTable) return;
            const result = await apiRequest('getTableInfo', {
                table: currentTable
            });
            if (result.success && result.data) {
                currentColumns = result.data.columns || [];
                currentKeys = result.data.keys || {};
                renderTableInfo();
                await loadTableData();
            }
        }

        function renderTableInfo() {
            const container = document.getElementById('tableContent');
            if (!container) return;
            if (!currentColumns.length) {
                container.innerHTML = '<div class="text-center text-muted py-5">No columns found</div>';
                return;
            }

            let html = `
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; flex-wrap: wrap; gap: 8px;">
            <h5 style="font-size: 16px; font-weight: 600;">
                <span class="icon"><span class="icon"></span></span>Table: <strong>${currentTable}</strong>
            </h5>
            <div class="btn-group">
                <button class="btn btn-outline-primary btn-sm" onclick="showAddColumnModal()">
                <span class="icon"></span>Column
                </button>
                <button class="btn btn-outline-danger btn-sm" onclick="showRemoveColumnModal()">
                <span class="icon"></span>Remove
                </button>
                <button class="btn btn-outline-secondary btn-sm" onclick="showRenameColumnModal()">
                <span class="icon"></span>Rename
                </button>
                <button class="btn btn-outline-warning btn-sm" onclick="showModifyColumnModal()">
                <span class="icon"></span>Modify
                </button>
                <button class="btn btn-outline-info btn-sm" onclick="showKeyModal()">
                <span class="icon"></span>Keys
                </button>
                <button class="btn btn-success btn-sm" onclick="showInsertRowModal()">
                <span class="icon"></span>Insert
                </button>
                <button class="btn btn-danger btn-sm" onclick="truncateTable()">
                <span class="icon"></span>Truncate
                </button>
                <button class="btn btn-outline-success btn-sm" onclick="showExportSingleModal()">
                <span class="icon"></span>Export
                </button>
                <button class="btn btn-outline-secondary btn-sm" onclick="showCreateCodeModal()">
                <span class="icon"></span>Create Code
                </button>
            </div>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Field</th>
                        <th>Type</th>
                        <th>Null</th>
                        <th>Key</th>
                        <th>Default</th>
                        <th>Extra</th>
                    </tr>
                </thead>
                <tbody>
    `;

            currentColumns.forEach(col => {
                let keyBadges = '';
                if (col.Key === 'PRI') keyBadges = '<span class="badge-key bg-primary">PRI</span>';
                else if (col.Key === 'UNI') keyBadges = '<span class="badge-key bg-info">UNI</span>';
                else if (col.Key === 'MUL') keyBadges = '<span class="badge-key bg-secondary">MUL</span>';

                html += `
            <tr>
                <td><strong>${col.Field}</strong></td>
                <td>${col.Type}</td>
                <td>${col.Null}</td>
                <td>${keyBadges || '—'}</td>
                <td>${col.Default !== null && col.Default !== undefined ? col.Default : 'NULL'}</td>
                <td>${col.Extra || ''}</td>
            </tr>
        `;
            });

            html += `
                </tbody>
            </table>
        </div>
        <div class="mt-4" id="tableDataContainer">
            <div class="text-center text-muted py-3">Loading data...</div>
        </div>
    `;

            container.innerHTML = html;
        }

        async function loadTableData() {
            if (!currentTable) return;
            const container = document.getElementById('tableDataContainer');
            if (!container) return;

            showLoading(container);
            const offset = currentPage * dataLimit;
            const result = await apiRequest('getTableData', {
                table: currentTable,
                limit: dataLimit,
                offset: offset
            });
            hideLoading(container);

            if (result.success && result.data) {
                tableData = result.data;
                totalRecords = result.total || 0;
                renderTableData();
            } else {
                container.innerHTML = '<div class="text-center text-danger py-3">Failed to load data</div>';
            }
        }

        function goToPage(page) {
            const totalPages = Math.ceil(totalRecords / dataLimit);
            if (page < 0 || page >= totalPages) return;
            currentPage = page;
            loadTableData();
        }

        function renderTableData(filtered = false) {
            const container = document.getElementById('tableDataContainer');
            if (!container) return;
            const dataToShow = filteredData.length ? filteredData : tableData;

            if (!dataToShow.length) {
                container.innerHTML =
                    `<div class="text-center text-muted py-3">${filteredData.length ? 'No matching rows found' : 'No rows found'}</div>`;
                return;
            }

            const columns = Object.keys(dataToShow[0]);
            const primaryKey = currentColumns.find(c => c.Key === 'PRI')?.Field || columns[0];
            let totalPages = Math.ceil(totalRecords / dataLimit);

            if (filtered == false || filteredData.length != 0) {
                if (filteredData.length) {
                    totalPages = Math.ceil(filteredData.length / dataLimit);
                } else {
                    totalPages = Math.ceil(totalRecords / dataLimit);
                }
            }

            const columnOptions = ['all', ...columns].map(col =>
                `<option value="${col}">${col === 'all' ? 'All Columns' : col}</option>`
            ).join('');

            let html = `
        <h6 style="margin-bottom: 10px;"><span class="icon">📊</span>Data (${dataToShow.length} of ${totalRecords} rows)</h6>
        
        <div class="filter-bar">
            <span class="filter-label">🔍 Search:</span>
            <select id="filterColumnSelect" class="form-control" style="width:auto;display:inline-block;">
                ${columnOptions}
            </select>
            <input type="text" id="filterInputValue" class="form-control" placeholder="Enter value..." style="width:auto;display:inline-block;">
            <button class="btn btn-primary btn-sm" onclick="applyFilter()">Submit</button>
            <button class="btn btn-outline-secondary btn-sm" onclick="clearFilter()">Clear</button>
        </div>

        <div class="table-responsive" style="max-height: 400px;">
            <table>
                <thead>
                    <tr>
                        ${columns.map(col => `<th>${col}</th>`).join('')}
                        <th style="min-width: 100px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
    `;

            if (filtered == false || filteredData.length != 0) {
                dataToShow.forEach(row => {
                    html += '<tr>';
                    columns.forEach(col => {
                        html += `<td>${row[col] !== null ? row[col] : '<span class="text-muted">NULL</span>'}</td>`;
                    });
                    const pkValue = row[primaryKey];
                    html += `
            <td>
                <button class="btn btn-outline-primary btn-sm" onclick="showEditRowModal('${pkValue}')" style="margin: 2px;">
                <span class="icon"></span>
                </button>
                <button class="btn btn-outline-danger btn-sm" onclick="deleteRow('${pkValue}')" style="margin: 2px;">
                <span class="icon"></span>
                </button>
            </td>
        </tr>
        `;
                });
            }

            html += `
                </tbody>
            </table>
        </div>
    `;

            if (totalPages > 1 || currentPage > 0) {
                html += `
            <div class="pagination-bar">
                <span class="info">Page ${currentPage + 1} of ${totalPages}</span>
                <div>
                    <button class="btn btn-outline-secondary btn-sm" onclick="goToPage(${currentPage - 1})" ${currentPage === 0 ? 'disabled' : ''}>
                        ← Previous
                    </button>
                    <button class="btn btn-outline-primary btn-sm" onclick="goToPage(${currentPage + 1})" ${currentPage >= totalPages - 1 ? 'disabled' : ''}>
                        Next →
                    </button>
                </div>
            </div>
        `;
            }

            container.innerHTML = html;
        }

        function applyFilter() {
            const column = document.getElementById('filterColumnSelect').value;
            const value = document.getElementById('filterInputValue').value.trim();

            if (!value) {
                filteredData = [];
                renderTableData();
                return;
            }

            if (column === 'all') {
                filteredData = tableData.filter(row => {
                    for (let key in row) {
                        if (row[key] !== null && String(row[key]).toLowerCase().includes(value.toLowerCase())) {
                            return true;
                        }
                    }
                    return false;
                });
            } else {
                filteredData = tableData.filter(row => {
                    if (row[column] === null) return false;
                    return String(row[column]).toLowerCase().includes(value.toLowerCase());
                });
            }
            renderTableData(true);

            setTimeout(() => {
                document.getElementById('filterColumnSelect').value = column;
                document.getElementById('filterInputValue').value = value;
            }, 1000);
        }

        function clearFilter() {
            document.getElementById('filterInputValue').value = '';
            filteredData = [];
            renderTableData();
        }

        async function createTable() {
            const tableName = document.getElementById('newTableName').value.trim();
            const columns = document.getElementById('newTableColumns').value.trim();

            if (!tableName || !columns) {
                showAlert('Table name and columns are required', 'warning');
                return;
            }

            const result = await apiRequest('createTable', {
                tableName,
                columns
            });
            if (result.success) {
                showAlert(`Table "${tableName}" created successfully`, 'success');
                document.getElementById('newTableName').value = '';
                document.getElementById('newTableColumns').value = '';
                closeModal('createTableModal');
                await loadTables();
                currentTable = tableName;
                await selectTable(tableName);
            }
        }

        async function dropTable() {
            if (!currentTable) {
                showAlert('Please select a table first', 'warning');
                return;
            }
            if (!confirm(`Are you sure you want to drop table "${currentTable}"? This cannot be undone!`)) return;

            const result = await apiRequest('dropTable', {
                table: currentTable
            });
            if (result.success) {
                showAlert(`Table "${currentTable}" dropped`, 'warning');
                currentTable = null;
                document.getElementById('tableContent').innerHTML = `
            <div class="text-center text-muted py-5">
                <div style="font-size: 48px; margin-bottom: 15px;">📊</div>
                <p>Select a table from the left to manage it</p>
            </div>
        `;
                await loadTables();
            }
        }

        function showRenameTableModal() {
            if (!currentTable) {
                showAlert('Please select a table first', 'warning');
                return;
            }
            document.getElementById('renameTableName').value = currentTable;
            openModal('renameTableModal');
        }

        async function renameTable() {
            const newName = document.getElementById('renameTableName').value.trim();
            if (!newName) {
                showAlert('New table name is required', 'warning');
                return;
            }
            if (newName === currentTable) {
                closeModal('renameTableModal');
                return;
            }

            const result = await apiRequest('renameTable', {
                oldName: currentTable,
                newName
            });
            if (result.success) {
                showAlert(`Table renamed to "${newName}"`, 'success');
                closeModal('renameTableModal');
                currentTable = newName;
                await loadTables();
                await selectTable(newName);
            }
        }

        async function truncateTable() {
            if (!currentTable) {
                showAlert('Please select a table first', 'warning');
                return;
            }
            if (!confirm(`Truncate all data from "${currentTable}"?`)) return;

            const result = await apiRequest('truncateTable', {
                table: currentTable
            });
            if (result.success) {
                showAlert(`Table "${currentTable}" truncated`, 'warning');
                currentPage = 0;
                await loadTableData();
            }
        }

        function showAddColumnModal() {
            if (!currentTable) {
                showAlert('Please select a table first', 'warning');
                return;
            }
            document.getElementById('addColumnDef').value = '';
            openModal('addColumnModal');
        }

        async function addColumn() {
            const columnDef = document.getElementById('addColumnDef').value.trim();
            if (!columnDef) {
                showAlert('Column definition is required', 'warning');
                return;
            }

            const result = await apiRequest('addColumn', {
                table: currentTable,
                columnDef
            });
            if (result.success) {
                showAlert('Column added successfully', 'success');
                closeModal('addColumnModal');
                await loadTableInfo();
                await loadTableData();
            }
        }

        function showRenameColumnModal() {
            if (!currentTable) {
                showAlert('Please select a table first', 'warning');
                return;
            }
            document.getElementById('renameOldCol').value = '';
            document.getElementById('renameNewCol').value = '';
            openModal('renameColumnModal');
        }

        async function renameColumn() {
            const oldName = document.getElementById('renameOldCol').value.trim();
            const newName = document.getElementById('renameNewCol').value.trim();
            if (!oldName || !newName) {
                showAlert('Both column names are required', 'warning');
                return;
            }

            const result = await apiRequest('renameColumn', {
                table: currentTable,
                oldName,
                newName
            });
            if (result.success) {
                showAlert(`Column renamed from "${oldName}" to "${newName}"`, 'success');
                closeModal('renameColumnModal');
                await loadTableInfo();
                await loadTableData();
            }
        }

        function showModifyColumnModal() {
            if (!currentTable) {
                showAlert('Please select a table first', 'warning');
                return;
            }
            document.getElementById('modifyColName').value = '';
            document.getElementById('modifyColDef').value = '';
            openModal('modifyColumnModal');
        }

        async function modifyColumn() {
            const columnName = document.getElementById('modifyColName').value.trim();
            const newDef = document.getElementById('modifyColDef').value.trim();
            if (!columnName || !newDef) {
                showAlert('Column name and new definition are required', 'warning');
                return;
            }

            const result = await apiRequest('modifyColumn', {
                table: currentTable,
                columnName,
                newDef
            });
            if (result.success) {
                showAlert(`Column "${columnName}" modified`, 'success');
                closeModal('modifyColumnModal');
                await loadTableInfo();
                await loadTableData();
            }
        }

        function showKeyModal() {
            if (!currentTable) {
                showAlert('Please select a table first', 'warning');
                return;
            }
            document.getElementById('pkColumn').value = '';
            document.getElementById('uniqueColumn').value = '';
            document.getElementById('dropKeyName').value = '';
            openModal('keyModal');
        }

        async function setPrimaryKey() {
            const column = document.getElementById('pkColumn').value.trim();
            if (!column) {
                showAlert('Column name is required', 'warning');
                return;
            }
            const result = await apiRequest('setPrimaryKey', {
                table: currentTable,
                column
            });
            if (result.success) {
                showAlert(`PRIMARY KEY set on "${column}"`, 'success');
                document.getElementById('pkColumn').value = '';
                await loadTableInfo();
            }
        }

        async function setUniqueKey() {
            const column = document.getElementById('uniqueColumn').value.trim();
            if (!column) {
                showAlert('Column name is required', 'warning');
                return;
            }
            const result = await apiRequest('setUniqueKey', {
                table: currentTable,
                column
            });
            if (result.success) {
                showAlert(`UNIQUE KEY set on "${column}"`, 'success');
                document.getElementById('uniqueColumn').value = '';
                await loadTableInfo();
            }
        }

        async function dropKey() {
            const keyName = document.getElementById('dropKeyName').value.trim();
            if (!keyName) {
                showAlert('Key name is required', 'warning');
                return;
            }
            const result = await apiRequest('dropKey', {
                table: currentTable,
                keyName
            });
            if (result.success) {
                showAlert(`Key "${keyName}" dropped`, 'info');
                document.getElementById('dropKeyName').value = '';
                await loadTableInfo();
            }
        }

        function showInsertRowModal() {
            if (!currentTable || !currentColumns.length) {
                showAlert('Please select a valid table', 'warning');
                return;
            }

            const container = document.getElementById('insertRowFields');
            let html = `<input type="hidden" name="table" value="${currentTable}">`;
            html += `<input type="hidden" id="insertSkipColumns" name="skip_columns" value="">`;

            currentColumns.forEach(col => {
                if (col.Extra && col.Extra.includes('auto_increment')) {
                    html += `<div class="field-row text-muted" style="padding: 6px 0;">
                        <span style="min-width: 120px;">${col.Field}</span>
                        <span style="flex:1; font-size:13px;">(auto-increment, will be generated)</span>
                    </div>`;
                } else {
                    html += `
                <label class="form-label">${col.Field} <small class="text-muted">(${col.Type})</small></label>
                <div class="field-row">
                    
                    <input class="form-control" name="col_${col.Field}" placeholder="Enter value for ${col.Field}" id="input_${col.Field}" disabled>
                    <div class="skip-checkbox" id="skip_${col.Field}">
                        <input type="checkbox" id="skip_check_${col.Field}" onchange="toggleSkip('${col.Field}')" checked>
                        <label for="skip_check_${col.Field}">Skip</label>
                    </div>
                </div>
            `;
                }
            });
            container.innerHTML = html;
            openModal('insertRowModal');
            updateSkipColumnsList();
        }

        function toggleSkip(columnName) {
            const checkbox = document.getElementById(`skip_check_${columnName}`);
            const row = checkbox.closest('.field-row');
            const skipDiv = row.querySelector('.skip-checkbox');
            const input = document.getElementById(`input_${columnName}`);

            if (checkbox.checked) {
                skipDiv.classList.add('checked');
                input.disabled = true;
                input.style.opacity = '0.5';
                input.style.background = '#f0f0f0';
                input.value = '';
            } else {
                skipDiv.classList.remove('checked');
                input.disabled = false;
                input.style.opacity = '1';
                input.style.background = '';
            }

            updateSkipColumnsList();
        }

        function updateSkipColumnsList() {
            const skipInput = document.getElementById('insertSkipColumns');
            const checkboxes = document.querySelectorAll('#insertRowFields .skip-checkbox input[type="checkbox"]');
            const skipped = [];
            checkboxes.forEach(cb => {
                if (cb.checked) {
                    const colName = cb.id.replace('skip_check_', '');
                    skipped.push(colName);
                }
            });
            skipInput.value = JSON.stringify(skipped);
        }

        async function insertRow() {
            const form = document.getElementById('insertRowFields');
            const inputs = form.querySelectorAll('input');
            const data = {
                table: currentTable
            };

            inputs.forEach(input => {
                if (input.name.startsWith('col_')) {
                    const colName = input.name.substring(4);
                    data[`col_${colName}`] = input.value;
                } else if (input.name === 'skip_columns') {
                    data.skip_columns = input.value;
                }
            });

            const result = await apiRequest('insertRow', data);
            if (result.success) {
                showAlert('Row inserted successfully', 'success');
                closeModal('insertRowModal');
                currentPage = 0;
                await loadTableData();
            } else {
                window.scrollTo({
                    top: 0,
                    behavior: "smooth"
                });
                closeModal('insertRowModal');
            }
        }

        function showEditRowModal(primaryKeyValue) {
            if (!currentTable || !currentColumns.length) {
                showAlert('Please select a valid table', 'warning');
                return;
            }

            const primaryKey = currentColumns.find(c => c.Key === 'PRI')?.Field || 'id';
            const row = tableData.find(r => String(r[primaryKey]) === String(primaryKeyValue));
            if (!row) {
                showAlert('Row not found', 'danger');
                return;
            }

            const container = document.getElementById('editRowFields');
            let html = `
        <input type="hidden" name="table" value="${currentTable}">
        <input type="hidden" name="whereCol" value="${primaryKey}">
        <input type="hidden" name="whereVal" value="${primaryKeyValue}">
        <input type="hidden" id="editSkipColumns" name="skip_columns" value="">
    `;

            currentColumns.forEach(col => {
                const value = row[col.Field] !== null ? row[col.Field] : '';
                if (col.Extra && col.Extra.includes('auto_increment')) {
                    html += `<div class="field-row text-muted" style="padding: 6px 0;">
                        <span style="min-width: 120px;">${col.Field}</span>
                        <span style="flex:1; font-size:13px;">(auto-increment, will be generated)</span>
                        <span style="flex-shrink:0; font-size:13px;">value: ${value}</span>
                    </div>`;
                } else {
                    let checkBoxDynamic = `<input type="checkbox" id="edit_skip_check_${col.Field}" onchange="toggleEditSkip('${col.Field}')">`;
                    let inputDynamic = `<input class="form-control" name="col_${col.Field}" value="${value}" id="edit_input_${col.Field}">`;
                    if (!value || value == "" || value == null) {
                        checkBoxDynamic = `<input type="checkbox" id="edit_skip_check_${col.Field}" checked onchange="toggleEditSkip('${col.Field}')">`;
                        inputDynamic = `<input class="form-control" name="col_${col.Field}" value="${value}" id="edit_input_${col.Field}" style="opacity: 0.5; background: rgb(240, 240, 240);" disabled>`;
                    }
                    html += `
                <label class="form-label">${col.Field} <small class="text-muted">(${col.Type})</small></label>
                <div class="field-row">
                    ${inputDynamic}
                    <div class="skip-checkbox" id="edit_skip_${col.Field}">
                        ${checkBoxDynamic}
                        <label for="edit_skip_check_${col.Field}">Skip</label>
                    </div>
                </div>
            `;
                }
            });
            container.innerHTML = html;
            openModal('editRowModal');
            updateEditSkipColumnsList();
        }

        function toggleEditSkip(columnName) {
            const checkbox = document.getElementById(`edit_skip_check_${columnName}`);
            const row = checkbox.closest('.field-row');
            const skipDiv = row.querySelector('.skip-checkbox');
            const input = document.getElementById(`edit_input_${columnName}`);

            if (checkbox.checked) {
                skipDiv.classList.add('checked');
                input.disabled = true;
                input.style.opacity = '0.5';
                input.style.background = '#f0f0f0';
            } else {
                skipDiv.classList.remove('checked');
                input.disabled = false;
                input.style.opacity = '1';
                input.style.background = '';
            }

            updateEditSkipColumnsList();
        }

        function updateEditSkipColumnsList() {
            const skipInput = document.getElementById('editSkipColumns');
            const checkboxes = document.querySelectorAll('#editRowFields .skip-checkbox input[type="checkbox"]');
            const skipped = [];
            checkboxes.forEach(cb => {
                if (cb.checked) {
                    const colName = cb.id.replace('edit_skip_check_', '');
                    skipped.push(colName);
                }
            });
            skipInput.value = JSON.stringify(skipped);
        }

        async function updateRow() {
            const form = document.getElementById('editRowFields');
            const inputs = form.querySelectorAll('input');
            const data = {
                table: currentTable
            };

            inputs.forEach(input => {
                if (input.name.startsWith('col_')) {
                    const colName = input.name.substring(4);
                    data[`col_${colName}`] = input.value;
                } else if (input.name === 'whereCol') {
                    data.whereCol = input.value;
                } else if (input.name === 'whereVal') {
                    data.whereVal = input.value;
                } else if (input.name === 'skip_columns') {
                    data.skip_columns = input.value;
                }
            });

            const result = await apiRequest('updateRow', data);
            if (result.success) {
                showAlert('Row updated successfully', 'success');
                closeModal('editRowModal');
                currentPage = 0;
                await loadTableData();
            } else {
                window.scrollTo({
                    top: 0,
                    behavior: "smooth"
                });
                closeModal('editRowModal');
            }
        }

        async function deleteRow(primaryKeyValue) {
            if (!currentTable) {
                showAlert('Please select a table first', 'warning');
                return;
            }
            if (!confirm('Delete this row?')) return;

            const primaryKey = currentColumns.find(c => c.Key === 'PRI')?.Field || 'id';
            const result = await apiRequest('deleteRow', {
                table: currentTable,
                whereCol: primaryKey,
                whereVal: primaryKeyValue
            });
            if (result.success) {
                showAlert('Row deleted', 'danger');
                currentPage = 0;
                await loadTableData();
            }
        }

        async function refreshAll() {
            await loadTables();
            if (currentTable) {
                currentPage = 0;
                await loadTableInfo();
                await loadTableData();
            }
            showAlert('Refreshed', 'info');
        }

        function showCreateTableModal() {
            document.getElementById('newTableName').value = '';
            document.getElementById('newTableColumns').value = 'id INT PRIMARY KEY AUTO_INCREMENT,\nname VARCHAR(100) NOT NULL';
            openModal('createTableModal');
        }

        function copyCredential(elementId) {
            const element = document.getElementById(elementId);
            let text;
            if (elementId === 'cred_password') {
                text = element.getAttribute('data-actual');
            } else {
                text = element.textContent;
            }

            if (!text || text === '(empty)') {
                showAlert('No value to copy', 'warning');
                return;
            }

            navigator.clipboard.writeText(text).then(() => {
                const btn = element.parentElement.querySelector('.copy-btn');
                const originalText = btn.textContent;
                btn.textContent = '✅';
                setTimeout(() => {
                    btn.textContent = originalText;
                }, 1500);
            }).catch(() => {
                const range = document.createRange();
                range.selectNode(element);
                window.getSelection().removeAllRanges();
                window.getSelection().addRange(range);
                document.execCommand('copy');
                window.getSelection().removeAllRanges();
                showAlert('Copied!', 'success');
            });
        }

        function copyAllCredentials() {
            const credentialItems = document.querySelectorAll('.credential-item .value');
            let allText = '';
            credentialItems.forEach(item => {
                const label = item.parentElement.querySelector('.label').textContent;
                let value;
                if (item.id === 'cred_password') {
                    value = item.getAttribute('data-actual') || '';
                } else {
                    value = item.textContent;
                }
                allText += `${label}: ${value}\n`;
            });

            navigator.clipboard.writeText(allText).then(() => {
                showAlert('All credentials copied!', 'success');
            }).catch(() => {
                const textarea = document.createElement('textarea');
                textarea.value = allText;
                document.body.appendChild(textarea);
                textarea.select();
                document.execCommand('copy');
                document.body.removeChild(textarea);
                showAlert('All credentials copied!', 'success');
            });
        }

        async function executeCustomQuery() {
            const queryInput = document.getElementById('queryInput');
            const query = queryInput.value.trim();

            if (!query) {
                showAlert('Please enter a SQL query to execute', 'warning');
                return;
            }

            const container = document.getElementById('queryResultContainer');
            const btn = document.querySelector('.query-wrapper .btn');
            const originalText = btn.innerHTML;

            btn.innerHTML = '⏳ Executing...';
            btn.disabled = true;
            container.classList.add('show');
            container.innerHTML = '<div class="text-center py-3"><span class="spinner-border"></span> Executing query...</div>';

            try {
                const result = await apiRequest('executeQuery', {
                    sql_query: query
                });

                if (result.success) {
                    if (result.isSelect) {
                        const data = result.data || [];
                        const rowCount = result.rowCount || 0;

                        if (data.length === 0) {
                            container.innerHTML = `
                                <div class="alert alert-info" style="margin: 0;">
                                    Query executed successfully. <strong>0</strong> rows returned.
                                </div>
                            `;
                        } else {
                            const columns = Object.keys(data[0]);
                            let tableHtml = `
                                <div class="query-result-stats">
                                    ✅ Query executed successfully. <strong>${rowCount}</strong> row(s) returned.
                                </div>
                                <div class="table-responsive" style="max-height: 300px;">
                                    <table>
                                        <thead>
                                            <tr>
                                                ${columns.map(col => `<th>${col}</th>`).join('')}
                                            </tr>
                                        </thead>
                                        <tbody>
                            `;

                            data.forEach(row => {
                                tableHtml += '<tr>';
                                columns.forEach(col => {
                                    tableHtml += `<td>${row[col] !== null ? row[col] : '<span class="text-muted">NULL</span>'}</td>`;
                                });
                                tableHtml += '</tr>';
                            });

                            tableHtml += `
                                        </tbody>
                                    </table>
                                </div>
                            `;
                            container.innerHTML = tableHtml;
                        }
                    } else {
                        container.innerHTML = `
                            <div class="alert alert-success" style="margin: 0;">
                                ✅ ${result.message || 'Query executed successfully.'} <strong>${result.rowCount || 0}</strong> row(s) affected.
                            </div>
                        `;

                        if (currentTable) {
                            await loadTableData();
                        }
                        await loadTables();
                    }
                } else {
                    container.innerHTML = `
                        <div class="alert alert-danger" style="margin: 0;">
                            ❌ Query execution failed: ${result.message || 'Unknown error'}
                        </div>
                    `;
                }
            } catch (error) {
                container.innerHTML = `
                    <div class="alert alert-danger" style="margin: 0;">
                        ❌ Error: ${error.message || 'Failed to execute query'}
                    </div>
                `;
            } finally {
                btn.innerHTML = originalText;
                btn.disabled = false;
            }
        }

        function showExportSingleModal() {
            if (!currentTable) {
                showAlert('Please select a table first', 'warning');
                return;
            }
            document.getElementById('exportSingleTableName').textContent = currentTable;
            document.getElementById('exportSingleTableNameStrong').textContent = currentTable;
            openModal('exportSingleModal');
        }

        async function exportSingleTable() {
            const includeData = document.querySelector('input[name="single_export_data"]:checked').value === '1';
            const table = currentTable;

            closeModal('exportSingleModal');

            const btn = document.querySelector('.btn-group .btn-outline-success');
            const originalText = btn.innerHTML;
            btn.innerHTML = '⏳ Exporting...';
            btn.disabled = true;

            try {
                const result = await apiRequest('exportSQL', {
                    tables_with_data: JSON.stringify(includeData ? [table] : []),
                    single_table: table
                });
                if (result.success) {
                    showAlert(`Table "${table}" exported successfully!`, 'success');
                }
            } catch (error) {
                showAlert('Export failed: ' + error.message, 'danger');
            } finally {
                btn.innerHTML = originalText;
                btn.disabled = false;
            }
        }

        async function showCreateCodeModal() {
            if (!currentTable) {
                showAlert('Please select a table first', 'warning');
                return;
            }

            document.getElementById('createCodeTableName').textContent = currentTable;
            const content = document.getElementById('createCodeContent');
            content.textContent = 'Loading...';

            openModal('createCodeModal');

            const result = await apiRequest('getCreateTableSQL', {
                table: currentTable
            });

            if (result.success && result.sql) {
                content.textContent = result.sql;
            } else {
                content.textContent = 'Failed to get CREATE TABLE SQL: ' + (result.message || 'Unknown error');
                content.style.color = '#dc3545';
            }
        }

        function copyCreateCode() {
            const content = document.getElementById('createCodeContent');
            const text = content.textContent;

            if (!text || text === 'Loading...' || text.includes('Failed')) {
                showAlert('No SQL to copy', 'warning');
                return;
            }

            navigator.clipboard.writeText(text).then(() => {
                showAlert('SQL copied to clipboard!', 'success');
            }).catch(() => {
                const range = document.createRange();
                range.selectNode(content);
                window.getSelection().removeAllRanges();
                window.getSelection().addRange(range);
                document.execCommand('copy');
                window.getSelection().removeAllRanges();
                showAlert('SQL copied to clipboard!', 'success');
            });
        }

        document.addEventListener('DOMContentLoaded', async function() {
            try {
                const result = await apiRequest('getTables');
                if (result.success) {
                    await loadTables();
                    if (result.data && result.data.length > 0) {
                        currentTable = result.data[0];
                        await selectTable(currentTable);
                    }
                }
            } catch (error) {
                showAlert('Failed to connect to database: ' + error.message, 'danger');
            }
        });

        function showMigrationModal() {
            migrationFileText = null;
            migrationFileName = null;
            document.getElementById('migrationFileInput').value = '';
            document.getElementById('migrationFileSelectedInfo').classList.remove('show');
            document.getElementById('migrationSelectedFileName').textContent = '';
            document.getElementById('migrationFileStatus').textContent = 'No file selected';
            document.getElementById('migrationPreviewContainer').innerHTML = '';
            document.getElementById('migrationPreviewBtn').style.display = 'none';
            document.getElementById('migrationApplyBtn').style.display = 'none';
            switchMigrationTab('export');
            loadMigrationTableCheckboxes();
            openModal('migrationModal');
        }

        function switchMigrationTab(tab) {
            migrationCurrentTab = tab;
            document.querySelectorAll('#migrationModal .import-tab').forEach(el => el.classList.remove('active'));
            document.querySelector(`#migrationModal .import-tab[data-tab="${tab}"]`).classList.add('active');
            document.querySelectorAll('#migrationModal .import-panel').forEach(el => el.classList.remove('active'));
            if (tab === 'export') {
                document.getElementById('migrationPanelExport').classList.add('active');
                document.getElementById('migrationExportBtn').style.display = '';
                document.getElementById('migrationPreviewBtn').style.display = 'none';
                document.getElementById('migrationApplyBtn').style.display = 'none';
            } else {
                document.getElementById('migrationPanelImport').classList.add('active');
                document.getElementById('migrationExportBtn').style.display = 'none';
                document.getElementById('migrationPreviewBtn').style.display = migrationFileText ? '' : 'none';
                document.getElementById('migrationApplyBtn').style.display = 'none';
            }
        }

        async function loadMigrationTableCheckboxes() {
            if (allTableNames.length === 0) {
                const result = await apiRequest('getTables');
                if (result.success && result.data) {
                    allTableNames = result.data;
                }
            }

            const container = document.getElementById('migrationTableCheckboxList');
            if (!allTableNames.length) {
                container.innerHTML = '<div class="text-muted text-center">No tables found</div>';
                document.getElementById('migrationSelectedCount').textContent = '0';
                return;
            }

            document.getElementById('selectAllMigrationTables').checked = false;
            container.innerHTML = allTableNames.map(table => `
                <div class="checkbox-item">
                    <input type="checkbox" id="mtable_${table}" value="${table}" onchange="updateMigrationSelectedCount()">
                    <label for="mtable_${table}">${table}</label>
                </div>
            `).join('');
            updateMigrationSelectedCount();
        }

        function toggleAllMigrationTables() {
            const checked = document.getElementById('selectAllMigrationTables').checked;
            document.querySelectorAll('#migrationTableCheckboxList input[type="checkbox"]').forEach(cb => {
                cb.checked = checked;
            });
            updateMigrationSelectedCount();
        }

        function updateMigrationSelectedCount() {
            const checked = document.querySelectorAll('#migrationTableCheckboxList input[type="checkbox"]:checked').length;
            document.getElementById('migrationSelectedCount').textContent = checked;
        }

        async function migrationExportJSON() {
            const selected = [];
            document.querySelectorAll('#migrationTableCheckboxList input[type="checkbox"]:checked').forEach(cb => {
                selected.push(cb.value);
            });

            const btn = document.getElementById('migrationExportBtn');
            const originalText = btn.innerHTML;
            btn.innerHTML = '⏳ Exporting...';
            btn.disabled = true;

            try {
                const payload = {};
                if (selected.length === 1) {
                    payload.single_table = selected[0];
                }
                const result = await apiRequest('migrationExport', payload);
                if (result.success) {
                    showAlert('Migration JSON export started', 'success');
                }
            } catch (error) {
                showAlert('Migration export failed: ' + error.message, 'danger');
            } finally {
                btn.innerHTML = originalText;
                btn.disabled = false;
            }
        }

        function handleMigrationFileSelect(event) {
            const file = event.target.files[0];
            if (!file) return;
            if (!file.name.endsWith('.json')) {
                showAlert('Please select a .json file', 'warning');
                return;
            }
            const reader = new FileReader();
            reader.onload = function(ev) {
                migrationFileText = ev.target.result;
                migrationFileName = file.name;
                document.getElementById('migrationSelectedFileName').textContent =
                    file.name + ' (' + (file.size / 1024).toFixed(1) + ' KB)';
                document.getElementById('migrationFileSelectedInfo').classList.add('show');
                document.getElementById('migrationFileStatus').textContent = '✅ File selected: ' + file.name;
                document.getElementById('migrationPreviewBtn').style.display = '';
                document.getElementById('migrationApplyBtn').style.display = 'none';
                document.getElementById('migrationPreviewContainer').innerHTML = '';
            };
            reader.readAsText(file);
        }

        async function migrationPreview() {
            if (!migrationFileText) {
                showAlert('Please select a migration JSON file first', 'warning');
                return;
            }

            const btn = document.getElementById('migrationPreviewBtn');
            const originalText = btn.innerHTML;
            btn.innerHTML = '⏳ Analyzing...';
            btn.disabled = true;

            try {
                const result = await apiRequest('migrationPreview', {
                    migration_json: migrationFileText
                });

                if (!result.success) {
                    showAlert(result.message || 'Preview failed', 'danger');
                    return;
                }

                renderMigrationPlan(result.plan);
                document.getElementById('migrationApplyBtn').style.display = '';
            } catch (error) {
                showAlert('Preview error: ' + error.message, 'danger');
            } finally {
                btn.innerHTML = originalText;
                btn.disabled = false;
            }
        }

        function renderMigrationPlan(plan) {
            const container = document.getElementById('migrationPreviewContainer');

            const createCount = Object.keys(plan.tables_to_create || {}).length;
            const addCount = (plan.columns_to_add || []).length;
            const modCount = (plan.columns_to_modify || []).length;
            const unchanged = plan.columns_unchanged || 0;
            const orphanCols = (plan.orphaned_columns || []).length;
            const orphanTbls = (plan.orphaned_tables || []).length;

            let html = `<div class="migration-summary">
                <div class="migration-stat add">
                    <div class="num">${createCount}</div>
                    <div class="lbl">New Tables</div>
                </div>
                <div class="migration-stat add">
                    <div class="num">${addCount}</div>
                    <div class="lbl">New Columns</div>
                </div>
                <div class="migration-stat mod">
                    <div class="num">${modCount}</div>
                    <div class="lbl">Modified Columns</div>
                </div>
                <div class="migration-stat ok">
                    <div class="num">${unchanged}</div>
                    <div class="lbl">Unchanged</div>
                </div>
                <div class="migration-stat orphan">
                    <div class="num">${orphanCols + orphanTbls}</div>
                    <div class="lbl">Orphaned (not dropped)</div>
                </div>
            </div>`;

            if ((plan.warnings || []).length) {
                html += `<div class="alert alert-warning" style="font-size:13px;">`;
                html += `<strong>⚠️ Warnings:</strong><ul style="margin:6px 0 0 18px;">`;
                plan.warnings.forEach(w => {
                    html += `<li>${w}</li>`;
                });
                html += `</ul></div>`;
            }

            if (createCount === 0 && addCount === 0 && modCount === 0) {
                html += `<div class="alert alert-success" style="font-size:13px;">
                    ✅ No changes needed. The target database already matches the snapshot.
                </div>`;
            }

            if (createCount) {
                html += `<div class="migration-section-title"><span class="icon"></span> Tables to CREATE</div>`;
                Object.keys(plan.tables_to_create).forEach(t => {
                    const cols = Object.keys(plan.tables_to_create[t].columns || {});
                    html += `<div class="migration-code">CREATE TABLE <span class="tbl">\`${t}\`</span> (<br>`;
                    cols.forEach(c => {
                        html += `&nbsp;&nbsp;<span class="col">\`${c}\`</span> ${plan.tables_to_create[t].columns[c].type},<br>`;
                    });
                    html += `);</div>`;
                });
            }

            if (addCount) {
                html += `<div class="migration-section-title"><span class="icon"></span> Columns to ADD</div>`;
                plan.columns_to_add.forEach(c => {
                        html += `<div class="migration-code"><span class="kw">ALTER TABLE</span> <span class="tbl">\`${c.table}\`</span> <span class="kw">ADD COLUMN</span> <span class="col">\`${c.column}\`</span> ${c.definition.replace(/^`[^`]+`\s+/, '')};</div>`;
                });
            }

            if (modCount) {
                html += ` < div class = "migration-section-title" > < span class = "icon" >  < /span> Columns to MODIFY</div > `;
                plan.columns_to_modify.forEach(c => {
                    html += ` < div class = "migration-code" > < span class = "kw" > ALTER TABLE < /span> <span class="tbl">\`${c.table}\`</span > < span class = "kw" > MODIFY COLUMN < /span> <span class="col">\`${c.column}\`</span > $ {
                            c.definition.replace(/^`[^`]+`\s+/, '')
                        }; <
                        span style = "color:#6a9955;" > --from: < /span> ${c.from.type} | null:${c.from.nullable} | default:${c.from.default === null ? 'NULL' : c.from.default} <
                            span style = "color:#6a9955;" > --to: < /span> ${c.to.type} | null:${c.to.nullable} | default:${c.to.default === null ? 'NULL' : c.to.default}</div > `;
                });
            }

            if (orphanCols) {
                html += ` < div class = "migration-section-title" > 🔵Orphaned columns(exist in DB, not in JSON— will NOT be dropped) < /div>`;
                        html += `<div class="migration-code">`;
                        plan.orphaned_columns.forEach(o => {
                            html += `<span class="col">\`${o.table}\`.\`${o.column}\`</span><br>`;
                        });
                        html += `</div>`;
                    }

                    if (orphanTbls) {
                        html += `<div class="migration-section-title">🔵 Orphaned tables (exist in DB, not in JSON — will NOT be dropped)</div>`;
                        html += `<div class="migration-code">`;
                        plan.orphaned_tables.forEach(t => {
                            html += `<span class="tbl">\`${t}\`</span><br>`;
                        });
                        html += `</div>`;
                    }

                    container.innerHTML = html;
                }

                async function migrationApply() {
                    if (!migrationFileText) {
                        showAlert('Please preview the migration first', 'warning');
                        return;
                    }
                    if (!confirm('Apply this migration to the database? Only ADD/MODIFY/CREATE operations will be executed. Nothing will be dropped.')) {
                        return;
                    }

                    const btn = document.getElementById('migrationApplyBtn');
                    const originalText = btn.innerHTML;
                    btn.innerHTML = '⏳ Applying...';
                    btn.disabled = true;

                    try {
                        const result = await apiRequest('migrationApply', {
                            migration_json: migrationFileText
                        });

                        if (result.success) {
                            showAlert(result.message || 'Migration applied successfully', 'success');
                            document.getElementById('migrationApplyBtn').style.display = 'none';
                            document.getElementById('migrationPreviewContainer').innerHTML = '';
                            await loadTables();
                            if (currentTable) {
                                await loadTableInfo();
                                await loadTableData();
                            }
                        } else {
                            showAlert((result.message || 'Migration failed') +
                                (result.errors && result.errors.length ? ' — ' + result.errors.join('; ') : ''),
                                'danger');
                        }
                    } catch (error) {
                        showAlert('Migration apply error: ' + error.message, 'danger');
                    } finally {
                        btn.innerHTML = originalText;
                        btn.disabled = false;
                    }
                }
    </script>
</body>

</html>