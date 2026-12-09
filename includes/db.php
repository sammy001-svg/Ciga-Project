<?php
/**
 * PDO connection + tiny query helpers used everywhere in the project.
 */

require_once __DIR__ . '/config.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        if (DEBUG_MODE) {
            die('<h2>Database connection failed</h2><p>' . htmlspecialchars($e->getMessage())
                . '</p><p>Check the database block in <code>includes/config.php</code>, '
                . 'or run <a href="install/">the installer</a>.</p>');
        }
        error_log('DB connect: ' . $e->getMessage());
        die('The site is temporarily unavailable. Please try again shortly.');
    }

    /**
     * Put the database on the same clock as PHP.
     *
     * Rows are written with PHP's date() but compared against MySQL's NOW()
     * and CURDATE() all over the site. If the server's own time zone differs
     * from the one in config.php - and on a shared host it usually does -
     * those two disagree, and near midnight they disagree by a whole day:
     * a subscription can read as expired in SQL and current in PHP at the
     * same moment, or this month's takings can be counted into last month.
     *
     * A numeric offset is used rather than a zone name because it needs no
     * time zone tables loaded, which many cPanel databases do not have.
     */
    try {
        $pdo->exec("SET time_zone = '" . (new DateTime())->format('P') . "'");
    } catch (PDOException $e) {
        error_log('DB time zone: ' . $e->getMessage());   // never fatal
    }

    return $pdo;
}

/** Run a prepared statement and return the PDOStatement. */
function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

/** First matching row, or null. */
function one(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

/** All matching rows. */
function all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

/** Single scalar value from the first column of the first row. */
function val(string $sql, array $params = [], $default = null)
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? $default : $v;
}

/** INSERT helper — returns the new id. */
function insert(string $table, array $data): int
{
    $cols = array_keys($data);
    $sql  = 'INSERT INTO `' . $table . '` (`' . implode('`,`', $cols) . '`) VALUES ('
          . implode(',', array_fill(0, count($cols), '?')) . ')';
    q($sql, array_values($data));
    return (int) db()->lastInsertId();
}

/** UPDATE helper — returns affected row count. */
function update(string $table, array $data, string $where, array $whereParams = []): int
{
    $set = [];
    foreach (array_keys($data) as $c) {
        $set[] = '`' . $c . '`=?';
    }
    $sql = 'UPDATE `' . $table . '` SET ' . implode(',', $set) . ' WHERE ' . $where;
    return q($sql, array_merge(array_values($data), $whereParams))->rowCount();
}

/** True when a table exists in the current database. */
function table_exists(string $table): bool
{
    try {
        return (bool) val(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=? AND table_name=?',
            [DB_NAME, $table]
        );
    } catch (Throwable $e) {
        return false;
    }
}
