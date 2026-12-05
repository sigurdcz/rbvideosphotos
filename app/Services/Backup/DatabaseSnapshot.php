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
        $db->exec('SET SESSION FOREIGN_KEY_CHECKS = 0');
        $db->exec("SET SESSION sql_mode = CONCAT_WS(',', NULLIF(@@sql_mode, ''), 'NO_AUTO_VALUE_ON_ZERO')");
        $insert = null;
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
                    $db->exec($record['schema']);
                    $fields = implode(', ', array_map(self::identifier(...), $columns));
                    $placeholders = implode(', ', array_fill(0, count($columns), '?'));
                    $insert = $db->prepare("INSERT INTO $name ($fields) VALUES ($placeholders)");
                    ++$tableCount;
                } elseif (isset($record['row']) && $insert !== null && array_is_list($record['row']) && count($record['row']) === count($columns)) {
                    $insert->execute(array_map(static function ($encoded) {
                        $value = $encoded === null ? null : base64_decode($encoded, true);
                        if ($value === false) {
                            throw new RuntimeException('Neplatná hodnota databázového řádku.');
                        }
                        return $value;
                    }, $record['row']));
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
