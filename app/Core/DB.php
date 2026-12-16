<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use PDOStatement;

/**
 * Thin PDO wrapper. Every query uses prepared statements — never put a
 * variable directly into SQL text.
 *
 * Every connection gets the same strict settings, whatever the server's own
 * defaults are (shared hosts often differ), so the app behaves the same everywhere:
 *  - strict SQL mode: bad or too-long data is an error, never silently cut or zeroed
 *  - utf8mb4 + one collation: Hindi and emoji round-trip exactly
 *  - Indian time for NOW()/CURDATE(), same as PHP
 *  - one statement per call (no "; DROP TABLE" piggy-backing), real server-side prepares
 *  - short lock waits, automatic retry of transactions that lose a deadlock
 */
final class DB
{
    /** MySQL 8's defaults plus STRICT_ALL_TABLES; also applied on MariaDB and older servers. */
    public const SQL_MODE = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,STRICT_ALL_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,'
        . 'ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';
    public const COLLATION = 'utf8mb4_unicode_ci';

    /** MySQL error numbers */
    private const DEADLOCK = 1213;
    private const LOCK_WAIT_TIMEOUT = 1205;
    private const GONE_AWAY = [2006, 2013];
    private const UNAVAILABLE = [1040, 1045, 1049, 1053, 1203, 2002, 2003, 2005, 2006, 2013];

    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        return self::$pdo ??= self::connect(Config::get('db'));
    }

    /** Use another connection (install/migrate tools with admin rights, tests). */
    public static function use(?PDO $pdo): void
    {
        self::$pdo = $pdo;
    }

    /**
     * Open a connection with the app's safe settings.
     * @param array{host:string,port:int|string,name?:string,user:string,pass:string} $c
     */
    public static function connect(array $c, bool $selectDatabase = true): PDO
    {
        $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $c['host'], (int) ($c['port'] ?? 3306));
        if ($selectDatabase) {
            $dsn .= ';dbname=' . $c['name'];
        }
        // PHP 8.4+ moved the MySQL constants to Pdo\Mysql; use whichever this PHP has
        $multi = defined('Pdo\Mysql::ATTR_MULTI_STATEMENTS') ? \Pdo\Mysql::ATTR_MULTI_STATEMENTS : PDO::MYSQL_ATTR_MULTI_STATEMENTS;

        $pdo = new PDO($dsn, (string) $c['user'], (string) $c['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => 5,      // don't hang a page if the database is down
            $multi                       => false,  // one statement per call
        ]);
        self::configureSession($pdo);
        return $pdo;
    }

    public static function configureSession(PDO $pdo): void
    {
        $offset = (new \DateTime('now'))->format('P'); // e.g. +05:30
        $pdo->exec("SET NAMES utf8mb4 COLLATE " . self::COLLATION);
        $pdo->exec("SET SESSION time_zone = '{$offset}', SESSION sql_mode = '" . self::SQL_MODE . "'");
        try {
            $pdo->exec('SET SESSION innodb_lock_wait_timeout = 15'); // seconds; the server default is 50
        } catch (PDOException) {
            // not allowed on some managed hosts — the server default still works
        }
    }

    public static function query(string $sql, array $params = []): PDOStatement
    {
        try {
            return self::run($sql, $params);
        } catch (PDOException $e) {
            // Long jobs can lose the connection ("server has gone away"). Reconnect once —
            // but never inside a transaction, where the earlier work is already lost.
            if (self::code($e) !== null && in_array(self::code($e), self::GONE_AWAY, true) && !self::inTransaction()) {
                self::$pdo = null;
                return self::run($sql, $params);
            }
            throw $e;
        }
    }

    private static function run(string $sql, array $params): PDOStatement
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public static function fetch(string $sql, array $params = []): ?array
    {
        $row = self::query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function fetchAll(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll();
    }

    public static function value(string $sql, array $params = []): mixed
    {
        $v = self::query($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    public static function insert(string $table, array $data): int
    {
        self::assertIdentifier($table);
        $cols = array_keys($data);
        array_walk($cols, [self::class, 'assertIdentifier']);
        $sql = sprintf(
            'INSERT INTO `%s` (`%s`) VALUES (%s)',
            $table,
            implode('`, `', $cols),
            implode(', ', array_fill(0, count($cols), '?'))
        );
        self::query($sql, array_values($data));
        return (int) self::pdo()->lastInsertId();
    }

    /** UPDATE $table SET ... WHERE $where  ($where uses ? placeholders bound from $params) */
    public static function update(string $table, array $data, string $where, array $params = []): int
    {
        self::assertIdentifier($table);
        if (!$data) {
            return 0;
        }
        $sets = [];
        foreach (array_keys($data) as $col) {
            self::assertIdentifier($col);
            $sets[] = "`{$col}` = ?";
        }
        $sql = sprintf('UPDATE `%s` SET %s WHERE %s', $table, implode(', ', $sets), $where);
        return self::query($sql, [...array_values($data), ...array_values($params)])->rowCount();
    }

    /**
     * Runs $fn in a transaction. Nested calls join the outer transaction.
     *
     * When two people save at the same moment, MySQL may cancel one of them to
     * break a deadlock. That one is simply run again (up to 3 times), so nobody
     * sees an error. $fn must therefore only do database work — send
     * notifications and touch files after the transaction, not inside it.
     */
    public static function transaction(callable $fn, int $attempts = 3): mixed
    {
        if (self::inTransaction()) {
            return $fn();
        }
        for ($try = 1; ; $try++) {
            $pdo = self::pdo();
            $pdo->beginTransaction();
            try {
                $result = $fn();
                $pdo->commit();
                return $result;
            } catch (\Throwable $e) {
                self::rollBackQuietly($pdo);
                if ($try < $attempts && self::isDeadlock($e)) {
                    usleep(random_int(20, 80) * 1000 * $try); // brief, random pause so the two don't collide again
                    continue;
                }
                throw $e;
            }
        }
    }

    public static function inTransaction(): bool
    {
        return self::$pdo !== null && self::$pdo->inTransaction();
    }

    private static function rollBackQuietly(PDO $pdo): void
    {
        try {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        } catch (\Throwable) {
            // the connection is gone; the server rolls back on its own
            self::$pdo = null;
        }
    }

    // ───────── Understanding errors ─────────

    /** MySQL's own error number, e.g. 1062 for a duplicate key. */
    public static function code(\Throwable $e): ?int
    {
        if (!$e instanceof PDOException) {
            return null;
        }
        if (isset($e->errorInfo[1]) && is_int($e->errorInfo[1])) {
            return $e->errorInfo[1];
        }
        // connection errors carry the number in the code or the message ("[2002] ...")
        if (is_int($e->getCode()) && $e->getCode() > 0) {
            return $e->getCode();
        }
        return preg_match('/\[(\d{4})\]/', $e->getMessage(), $m) ? (int) $m[1] : null;
    }

    public static function isDuplicate(\Throwable $e, ?string $key = null): bool
    {
        return self::code($e) === 1062 && ($key === null || str_contains($e->getMessage(), $key));
    }

    public static function isDeadlock(\Throwable $e): bool
    {
        return self::code($e) === self::DEADLOCK
            || ($e instanceof PDOException && $e->getCode() === '40001');
    }

    /** The database is down, refusing us, or too busy: worth a friendly "try again" rather than a 500. */
    public static function isUnavailable(\Throwable $e): bool
    {
        $code = self::code($e);
        return $code !== null && (in_array($code, self::UNAVAILABLE, true) || $code === self::LOCK_WAIT_TIMEOUT);
    }

    /**
     * For setup mistakes, what to do about them in plain words; null for other errors.
     * Shown on this computer while 'debug' is on, and by database/check.php.
     */
    public static function setupHint(\Throwable $e): ?string
    {
        $name = (string) config('db.name');
        return match (self::code($e)) {
            1045, 1044, 1698 => "MySQL refused the user name or password. Check 'user' and 'pass' under 'db' in config/config.local.php.",
            1049             => "The database `{$name}` doesn't exist yet. Set it up once: C:\\xampp\\php\\php.exe database\\install.php --admin-email=you@example.com --admin-pass=ChooseAPassword --demo",
            1146             => "The database `{$name}` is missing tables (were they made by hand?). Set it up with: C:\\xampp\\php\\php.exe database\\install.php --admin-email=you@example.com --admin-pass=ChooseAPassword --demo --fresh",
            2002, 2003, 2006 => 'MySQL is not running, or not on the host/port in config/config.local.php. Start it (Windows: Services → MySQL80, or the XAMPP control panel).',
            default          => null,
        };
    }

    private static function assertIdentifier(string $name): void
    {
        if (!preg_match('/^[a-z_][a-z0-9_]*$/', $name)) {
            throw new \InvalidArgumentException("Unsafe SQL identifier: {$name}");
        }
    }
}
