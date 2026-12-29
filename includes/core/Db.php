<?php
/**
 * Thin helper around mysqli prepared statements so repositories and pages
 * can run a parameterised query in one line:
 *
 *   $rows  = Db::all($conn, 'SELECT * FROM courses WHERE status = ?', [$status]);
 *   $row   = Db::one($conn, 'SELECT * FROM courses WHERE course_id = ?', [$id]);
 *   $count = Db::value($conn, 'SELECT COUNT(*) FROM students');
 *   $newId = Db::insert($conn, 'INSERT INTO ... VALUES (?, ?)', [$a, $b]);
 *
 * Parameter types are detected automatically (int, float, string, null).
 * Values are always bound - never concatenated into SQL.
 */
final class Db
{
    private static function run(mysqli $conn, string $sql, array $params): mysqli_stmt
    {
        $stmt = $conn->prepare($sql);
        if ($params) {
            $types = '';
            foreach ($params as $p) {
                $types .= is_int($p) || is_bool($p) ? 'i' : (is_float($p) ? 'd' : 's');
            }
            $values = array_values($params);
            $stmt->bind_param($types, ...$values);
        }
        $stmt->execute();
        return $stmt;
    }

    public static function all(mysqli $conn, string $sql, array $params = []): array
    {
        $stmt = self::run($conn, $sql, $params);
        $result = $stmt->get_result();
        $rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
        $stmt->close();
        return $rows;
    }

    public static function one(mysqli $conn, string $sql, array $params = []): ?array
    {
        $stmt = self::run($conn, $sql, $params);
        $result = $stmt->get_result();
        $row = $result ? $result->fetch_assoc() : null;
        $stmt->close();
        return $row ?: null;
    }

    public static function value(mysqli $conn, string $sql, array $params = [])
    {
        $stmt = self::run($conn, $sql, $params);
        $result = $stmt->get_result();
        $row = $result ? $result->fetch_row() : null;
        $stmt->close();
        return $row ? $row[0] : null;
    }

    /** Execute INSERT/UPDATE/DELETE; returns affected rows. */
    public static function exec(mysqli $conn, string $sql, array $params = []): int
    {
        $stmt = self::run($conn, $sql, $params);
        $affected = $stmt->affected_rows;
        $stmt->close();
        return $affected;
    }

    public static function insert(mysqli $conn, string $sql, array $params = []): int
    {
        $stmt = self::run($conn, $sql, $params);
        $id = (int) $conn->insert_id;
        $stmt->close();
        return $id;
    }

    /** Run $callback inside a transaction; rolls back and rethrows on error. */
    public static function transaction(mysqli $conn, callable $callback)
    {
        $conn->begin_transaction();
        try {
            $result = $callback($conn);
            $conn->commit();
            return $result;
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        }
    }

    /**
     * Message to show the user for any caught exception: business-rule
     * RuntimeExceptions thrown by repositories are shown as they are, while
     * database errors (mysqli_sql_exception is also a RuntimeException) and
     * anything else go through friendlyError() so SQL details never leak.
     */
    public static function userMessage(Throwable $e, string $fallback = 'The operation could not be completed.'): string
    {
        if ($e instanceof RuntimeException && !$e instanceof mysqli_sql_exception) {
            return $e->getMessage();
        }
        return self::friendlyError($e, $fallback);
    }

    /**
     * Friendly text for errors raised by the schema's business-rule triggers
     * (SIGNAL SQLSTATE '45000' ... MESSAGE_TEXT), otherwise a generic message.
     */
    public static function friendlyError(Throwable $e, string $fallback = 'The operation could not be completed.'): string
    {
        if ($e instanceof mysqli_sql_exception) {
            if ($e->getSqlState() === '45000') {
                return $e->getMessage();
            }
            if ((int) $e->getCode() === 1062) {
                return 'A record with the same unique value already exists.';
            }
            if (in_array((int) $e->getCode(), [1451, 1452], true)) {
                return 'This record is linked to other data and cannot be changed this way.';
            }
        }
        app_log('error', get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        return $fallback;
    }
}
