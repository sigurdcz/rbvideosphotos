<?php

declare(strict_types=1);

namespace App\Services\Backup;

use PDO;
use RuntimeException;

final class DatabaseSnapshot
{
    public function write(PDO $db, string $path): void
    {
        $out = fopen($path, 'wb');
        if ($out === false) {
            throw new RuntimeException('Výpis databáze nelze otevřít.');
        }
        try {
            $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $db->beginTransaction();
            $tables = $db->query(
                'SELECT TABLE_NAME, TABLE_TYPE, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME'
            )->fetchAll(PDO::FETCH_NUM);
            if ($db->query('SHOW TRIGGERS')->fetch(PDO::FETCH_NUM) !== false) {
                throw new RuntimeException('Záloha databáze s triggery není podporována.');
            }
            foreach ($tables as [$name, $type, $engine]) {
                if ($type !== 'BASE TABLE' || strcasecmp((string) $engine, 'InnoDB') !== 0) {
                    throw new RuntimeException('Konzistentní záloha vyžaduje tabulky InnoDB bez databázových pohledů.');
                }
                $table = self::identifier($name);
                $schema = $db->query("SHOW CREATE TABLE $table")->fetch(PDO::FETCH_NUM)[1];
                $columns = [];
                foreach ($db->query("SHOW FULL COLUMNS FROM $table")->fetchAll() as $column) {
                    if (!str_contains((string) $column['Extra'], 'GENERATED')) {
                        $columns[] = $column['Field'];
                    }
                }
                $this->line($out, ['table' => $name, 'schema' => $schema, 'columns' => $columns]);
                $fields = implode(', ', array_map(self::identifier(...), $columns));
                $db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
                try {
                    $rows = $db->query("SELECT $fields FROM $table");
                    while (($row = $rows->fetch(PDO::FETCH_NUM)) !== false) {
                        $this->line($out, ['row' => array_map(
                            static fn ($value) => $value === null ? null : base64_encode((string) $value),
                            $row
                        )]);
                    }
                    $rows->closeCursor();
                } finally {
                    $db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
                }
            }
            if ($tables === []) {
                throw new RuntimeException('Databáze je prázdná.');
            }
            $this->line($out, ['end' => count($tables)]);
            if (!fflush($out)) {
                throw new RuntimeException('Zápis databáze na disk selhal.');
            }
            $db->commit();
        } finally {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            fclose($out);
        }
    }

    /** Restore a trusted archive into a database provisioned exclusively for this recovery. */
    public function restore(PDO $db, $input): void
    {
        if ($db->query('SHOW FULL TABLES')->fetch(PDO::FETCH_NUM) !== false) {
            throw new RuntimeException('Cílová databáze musí být prázdná.');
        }
        $this->load($db, $input, static function (string $name, string $schema) use ($db): bool {
            $db->exec($schema);
            return true;
        });
    }

    /** The caller owns the transaction. Only data is read from the archive here. */
    public function replace(PDO $db, $input): void
    {
        if (!$db->inTransaction()) {
            throw new RuntimeException('Obnova vyžaduje otevřenou transakci.');
        }
        $schemas = [];
        $tables = $db->query(
            'SELECT TABLE_NAME, TABLE_TYPE, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME'
        )->fetchAll(PDO::FETCH_NUM);
        foreach ($tables as [$name, $type, $engine]) {
            if ($type !== 'BASE TABLE' || strcasecmp((string) $engine, 'InnoDB') !== 0) {
                throw new RuntimeException('Obnova vyžaduje databázi s tabulkami InnoDB.');
            }
            $table = self::identifier($name);
            $schemas[$table] = $db->query("SHOW CREATE TABLE $table")->fetch(PDO::FETCH_NUM)[1];
        }
        if ($db->query('SHOW TRIGGERS')->fetch(PDO::FETCH_NUM) !== false) {
            throw new RuntimeException('Obnova databáze s triggery není podporována.');
        }
        $siteIdentity = $db->query('SELECT id, domain FROM sites ORDER BY id')->fetchAll(PDO::FETCH_NUM);
        $normalize = static fn(string $schema): string => preg_replace('/ AUTO_INCREMENT=\d+(?=[^\r\n]*\z)/', '', $schema);
        $this->load($db, $input, static function (string $name, string $schema) use ($db, &$schemas, $normalize): bool {
            if (!isset($schemas[$name]) || $normalize($schemas[$name]) !== $normalize($schema)) {
                throw new RuntimeException('Schéma zálohy se liší od instalace. Použijte obnovu do samostatné databáze přes CLI.');
            }
            unset($schemas[$name]);
            if (in_array($name, ['`users`', '`schema_migrations`', '`password_resets`'], true)) {
                return false;
            }
            $db->exec("DELETE FROM $name");
            return true;
        });
        if ($schemas !== []) {
            throw new RuntimeException('V záloze chybí tabulky současné instalace.');
        }
        if ($siteIdentity === [] || $siteIdentity !== $db->query('SELECT id, domain FROM sites ORDER BY id')->fetchAll(PDO::FETCH_NUM)) {
            throw new RuntimeException('Archiv patří k jinému webu. Použijte obnovu do samostatné databáze přes CLI.');
        }
        $this->validateForeignKeys($db);
    }

    private function validateForeignKeys(PDO $db): void
    {
        $keys = $db->query(
            'SELECT TABLE_NAME, CONSTRAINT_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME'
            . ' FROM information_schema.KEY_COLUMN_USAGE'
            . ' WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_SCHEMA = DATABASE()'
            . ' ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION'
        )->fetchAll(PDO::FETCH_NUM);
        $conditions = [];
        foreach ($keys as [$table, $constraint, $column, $target, $targetColumn]) {
            $column = 'source.' . self::identifier($column);
            $key = $table . '.' . $constraint;
            $conditions[$key]['table'] = self::identifier($table);
            $conditions[$key]['target'] = self::identifier($target);
            $conditions[$key]['required'][] = $column . ' IS NOT NULL';
            $conditions[$key]['join'][] = 'target.' . self::identifier($targetColumn) . ' = ' . $column;
        }
        foreach ($conditions as $key) {
            $required = implode(' AND ', $key['required']);
            $join = implode(' AND ', $key['join']);
            $query = "SELECT 1 FROM {$key['table']} source WHERE $required"
                . " AND NOT EXISTS (SELECT 1 FROM {$key['target']} target WHERE $join) LIMIT 1";
            if ($db->query($query)->fetchColumn() !== false) {
                throw new RuntimeException('Záloha odkazuje na neexistující databázové záznamy.');
            }
        }
    }

    private function load(PDO $db, $input, callable $prepareTable): void
    {
        $db->exec('SET SESSION FOREIGN_KEY_CHECKS = 0');
        $db->exec("SET SESSION sql_mode = CONCAT_WS(',', NULLIF(@@sql_mode, ''), 'NO_AUTO_VALUE_ON_ZERO')");
        $insert = null;
        $hasTable = false;
        $tableCount = 0;
        $columns = [];
        try {
            while (($line = fgets($input)) !== false) {
                $record = json_decode($line, true, 16, JSON_THROW_ON_ERROR);
                if (isset($record['table'], $record['schema'], $record['columns'])) {
                    $name = self::identifier($record['table']);
                    $columns = $record['columns'];
                    if (!str_starts_with($record['schema'], 'CREATE TABLE ' . $name . ' (') || !array_is_list($columns) || $columns === []) {
                        throw new RuntimeException('Neplatná definice tabulky v archivu.');
                    }
                    $fields = implode(', ', array_map(self::identifier(...), $columns));
                    $placeholders = implode(', ', array_fill(0, count($columns), '?'));
                    $insert = $prepareTable($name, $record['schema'])
                        ? $db->prepare("INSERT INTO $name ($fields) VALUES ($placeholders)")
                        : null;
                    $hasTable = true;
                    ++$tableCount;
                } elseif (isset($record['row']) && $hasTable && array_is_list($record['row']) && count($record['row']) === count($columns)) {
                    $values = array_map(static function ($encoded) {
                        $value = $encoded === null ? null : base64_decode($encoded, true);
                        if ($value === false) {
                            throw new RuntimeException('Neplatná hodnota databázového řádku.');
                        }
                        return $value;
                    }, $record['row']);
                    $insert?->execute($values);
                } elseif (($record['end'] ?? null) === $tableCount && fgets($input) === false) {
                    return;
                } else {
                    throw new RuntimeException('Neplatný databázový záznam v archivu.');
                }
            }
            throw new RuntimeException('Databázový výpis je neúplný.');
        } finally {
            $db->exec('SET SESSION FOREIGN_KEY_CHECKS = 1');
        }
    }

    private function line($stream, array $value): void
    {
        $line = json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) . "\n";
        if (fwrite($stream, $line) !== strlen($line)) {
            throw new RuntimeException('Zápis databáze na disk selhal.');
        }
    }

    private static function identifier(string $value): string
    {
        if (!preg_match('/\A[A-Za-z0-9_]+\z/', $value)) {
            throw new RuntimeException('Nepodporovaný databázový identifikátor.');
        }
        return '`' . $value . '`';
    }
}
