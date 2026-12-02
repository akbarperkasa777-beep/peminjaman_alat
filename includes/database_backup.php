<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

const DATABASE_BACKUP_MAX_BYTES = 67108864;

function databaseBackupDirectory(): string
{
    $directory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'backups';
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Folder backup tidak dapat dibuat.');
    }

    $resolved = realpath($directory);
    if ($resolved === false) {
        throw new RuntimeException('Folder backup tidak dapat diakses.');
    }
    return $resolved;
}

function databaseBackupFilename(string $kind = 'backup'): string
{
    if (!in_array($kind, ['backup', 'pre_restore'], true)) {
        throw new InvalidArgumentException('Jenis backup tidak valid.');
    }
    return 'db_peminjaman_alat_' . $kind . '_' . date('Ymd-His') . '_' . bin2hex(random_bytes(4)) . '.sql';
}

function databaseBackupPath(string $filename): string
{
    if (!preg_match('/^db_peminjaman_alat_(?:backup|pre_restore)_\d{8}-\d{6}_[a-f0-9]{8}\.sql$/', $filename)) {
        throw new RuntimeException('Nama file backup tidak valid.');
    }
    $directory = databaseBackupDirectory();
    $path = $directory . DIRECTORY_SEPARATOR . $filename;
    if (!is_file($path) || is_link($path)) {
        throw new RuntimeException('File backup tidak ditemukan.');
    }
    $resolved = realpath($path);
    if ($resolved === false || dirname($resolved) !== $directory) {
        throw new RuntimeException('Lokasi file backup tidak valid.');
    }
    return $resolved;
}

function listDatabaseBackups(): array
{
    $files = glob(databaseBackupDirectory() . DIRECTORY_SEPARATOR . 'db_peminjaman_alat_*.sql') ?: [];
    $backups = [];
    foreach ($files as $path) {
        $name = basename($path);
        if (!preg_match('/^db_peminjaman_alat_(?:backup|pre_restore)_\d{8}-\d{6}_[a-f0-9]{8}\.sql$/', $name)
            || !is_file($path)
            || is_link($path)) {
            continue;
        }
        $backups[] = [
            'filename' => $name,
            'size' => (int) filesize($path),
            'modified' => (int) filemtime($path),
            'kind' => str_contains($name, '_pre_restore_') ? 'Snapshot sebelum restore' : 'Backup database',
        ];
    }
    usort($backups, static fn(array $a, array $b): int => $b['modified'] <=> $a['modified']);
    return $backups;
}

function findDatabaseClient(string $program): ?string
{
    $binary = PHP_OS_FAMILY === 'Windows' ? $program . '.exe' : $program;
    $candidates = [
        dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'mysql' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . $binary,
        'C:\\xampp\\mysql\\bin\\' . $binary,
        'C:\\xamppp\\mysql\\bin\\' . $binary,
    ];
    foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $directory) {
        if ($directory !== '') {
            $candidates[] = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $binary;
        }
    }

    foreach ($candidates as $candidate) {
        if (is_file($candidate) && is_executable($candidate)) {
            return realpath($candidate) ?: $candidate;
        }
    }
    return null;
}

function databaseClientAvailable(string $program): bool
{
    return function_exists('proc_open') && findDatabaseClient($program) !== null;
}

function databaseClientEnvironment(): array
{
    $environment = getenv();
    if (!is_array($environment)) {
        $environment = [];
    }
    $environment['MYSQL_PWD'] = DB_PASS;
    return $environment;
}

function databaseClientArguments(string $binary, bool $forDump): string
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', DB_NAME)) {
        throw new RuntimeException('Nama database yang dikonfigurasi tidak valid.');
    }
    $arguments = [
        $binary,
        '--host=' . DB_HOST,
        '--port=' . DB_PORT,
        '--user=' . DB_USER,
        '--default-character-set=' . DB_CHARSET,
    ];
    if ($forDump) {
        array_push($arguments, '--single-transaction', '--routines', '--triggers', '--events', '--hex-blob', '--no-tablespaces', '--skip-comments', DB_NAME);
    } else {
        array_push($arguments, '--database=' . DB_NAME, '--batch', '--silent');
    }
    return implode(' ', array_map('escapeshellarg', $arguments));
}

function writeBackupHeader($stream, string $kind): void
{
    $header = "-- STERIDA-DATABASE-BACKUP v1\n"
        . '-- Database: ' . DB_NAME . "\n"
        . '-- Type: ' . $kind . "\n"
        . '-- Created: ' . date(DATE_ATOM) . "\n"
        . "SET NAMES utf8mb4;\n";
    if (fwrite($stream, $header) === false) {
        throw new RuntimeException('Gagal menulis header file backup.');
    }
}

function createDatabaseBackup(PDO $pdo, string $kind = 'backup'): string
{
    $filename = databaseBackupFilename($kind);
    $directory = databaseBackupDirectory();
    $finalPath = $directory . DIRECTORY_SEPARATOR . $filename;
    $temporaryPath = $directory . DIRECTORY_SEPARATOR . bin2hex(random_bytes(12)) . '.tmp';
    $dumpClient = databaseClientAvailable('mysqldump') ? findDatabaseClient('mysqldump') : null;

    try {
        if ($dumpClient !== null) {
            $process = proc_open(
                databaseClientArguments($dumpClient, true),
                [0 => ['pipe', 'r'], 1 => ['file', $temporaryPath, 'wb'], 2 => ['pipe', 'w']],
                $pipes,
                null,
                databaseClientEnvironment()
            );
            if (!is_resource($process)) {
                throw new RuntimeException('mysqldump tidak dapat dijalankan.');
            }
            fclose($pipes[0]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[2]);
            $exitCode = proc_close($process);
            if ($exitCode !== 0 || !is_file($temporaryPath) || filesize($temporaryPath) === 0) {
                throw new RuntimeException('Ekspor mysqldump gagal: ' . trim((string) $stderr));
            }

            $output = fopen($finalPath, 'xb');
            $input = fopen($temporaryPath, 'rb');
            if (!$output || !$input) {
                if (is_resource($output)) {
                    fclose($output);
                }
                if (is_resource($input)) {
                    fclose($input);
                }
                throw new RuntimeException('File hasil backup tidak dapat dibuka.');
            }
            writeBackupHeader($output, $kind);
            if (stream_copy_to_stream($input, $output) === false) {
                throw new RuntimeException('Gagal menyalin hasil mysqldump ke file backup.');
            }
            fclose($input);
            fclose($output);
        } else {
            $output = fopen($finalPath, 'xb');
            if (!$output) {
                throw new RuntimeException('File hasil backup tidak dapat dibuat.');
            }
            $ownsTransaction = !$pdo->inTransaction();
            try {
                if ($ownsTransaction) {
                    $pdo->beginTransaction();
                }
                writeBackupHeader($output, $kind);
                exportDatabaseWithPdo($pdo, $output);
                if ($ownsTransaction && $pdo->inTransaction()) {
                    $pdo->commit();
                }
            } catch (Throwable $e) {
                if ($ownsTransaction && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            } finally {
                fclose($output);
            }
        }
        @chmod($finalPath, 0600);
        return $filename;
    } catch (Throwable $e) {
        if (is_file($finalPath)) {
            unlink($finalPath);
        }
        throw $e;
    } finally {
        if (is_file($temporaryPath)) {
            unlink($temporaryPath);
        }
    }
}

function exportDatabaseWithPdo(PDO $pdo, $output): void
{
    $write = static function (string $sql) use ($output): void {
        if (fwrite($output, $sql . "\n") === false) {
            throw new RuntimeException('Gagal menulis SQL backup.');
        }
    };
    $quoteIdentifier = static fn(string $name): string => '`' . str_replace('`', '``', $name) . '`';

    $write('SET FOREIGN_KEY_CHECKS=0;');
    $tables = $pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);
    $baseTables = [];
    $views = [];
    foreach ($tables as [$name, $type]) {
        if ($type === 'BASE TABLE') {
            $baseTables[] = (string) $name;
        } elseif ($type === 'VIEW') {
            $views[] = (string) $name;
        }
    }
    $foreignKeys = $pdo->query(
        'SELECT TABLE_NAME, REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL'
    )->fetchAll();
    $dependencies = [];
    foreach ($foreignKeys as $key) {
        $dependencies[(string) $key['TABLE_NAME']][] = (string) $key['REFERENCED_TABLE_NAME'];
    }
    $remaining = array_fill_keys($baseTables, true);
    $creationOrder = [];
    while ($remaining) {
        $ready = [];
        foreach (array_keys($remaining) as $table) {
            $unresolved = array_filter(
                $dependencies[$table] ?? [],
                static fn(string $referenced): bool => isset($remaining[$referenced])
            );
            if (!$unresolved) {
                $ready[] = $table;
            }
        }
        if (!$ready) {
            $ready = array_keys($remaining);
        }
        foreach ($ready as $table) {
            $creationOrder[] = $table;
            unset($remaining[$table]);
        }
    }

    foreach ($views as $view) {
        $write('DROP VIEW IF EXISTS ' . $quoteIdentifier($view) . ';');
    }

    $routines = $pdo->query(
        'SELECT ROUTINE_NAME, ROUTINE_TYPE FROM information_schema.ROUTINES
         WHERE ROUTINE_SCHEMA = DATABASE() ORDER BY ROUTINE_TYPE, ROUTINE_NAME'
    )->fetchAll();
    foreach ($routines as $routine) {
        $name = $quoteIdentifier((string) $routine['ROUTINE_NAME']);
        $type = strtoupper((string) $routine['ROUTINE_TYPE']);
        $write('DROP ' . $type . ' IF EXISTS ' . $name . ';');
    }
    $events = $pdo->query(
        'SELECT EVENT_NAME FROM information_schema.EVENTS
         WHERE EVENT_SCHEMA = DATABASE() ORDER BY EVENT_NAME'
    )->fetchAll(PDO::FETCH_COLUMN);
    foreach ($events as $event) {
        $write('DROP EVENT IF EXISTS ' . $quoteIdentifier((string) $event) . ';');
    }

    foreach (array_reverse($creationOrder) as $table) {
        $write('DROP TABLE IF EXISTS ' . $quoteIdentifier($table) . ';');
    }
    foreach ($creationOrder as $table) {
        $quoted = $quoteIdentifier($table);
        $create = $pdo->query('SHOW CREATE TABLE ' . $quoted)->fetch(PDO::FETCH_NUM);
        $write((string) ($create[1] ?? '') . ';');
    }

    foreach ($creationOrder as $table) {
        $quoted = $quoteIdentifier($table);
        $columns = $pdo->query('SHOW FULL COLUMNS FROM ' . $quoted)->fetchAll();
        $columnNames = array_map(static fn(array $column): string => (string) $column['Field'], $columns);
        if (!$columnNames) {
            continue;
        }
        $quotedColumns = implode(', ', array_map($quoteIdentifier, $columnNames));
        $rows = $pdo->query('SELECT * FROM ' . $quoted);
        while ($row = $rows->fetch(PDO::FETCH_NUM)) {
            $values = [];
            foreach ($row as $value) {
                if ($value === null) {
                    $values[] = 'NULL';
                } else {
                    $literal = $pdo->quote((string) $value);
                    if ($literal === false) {
                        throw new RuntimeException('Nilai database tidak dapat diubah menjadi literal SQL.');
                    }
                    $values[] = $literal;
                }
            }
            $write('INSERT INTO ' . $quoted . ' (' . $quotedColumns . ') VALUES (' . implode(', ', $values) . ');');
        }
    }

    foreach ($views as $view) {
        $create = $pdo->query('SHOW CREATE VIEW ' . $quoteIdentifier($view))->fetch(PDO::FETCH_NUM);
        $write((string) ($create[1] ?? '') . ';');
    }

    foreach ($routines as $routine) {
        $type = strtoupper((string) $routine['ROUTINE_TYPE']);
        $name = $quoteIdentifier((string) $routine['ROUTINE_NAME']);
        $create = $pdo->query('SHOW CREATE ' . $type . ' ' . $name)->fetch(PDO::FETCH_NUM);
        $definition = (string) ($create[2] ?? '');
        if ($definition === '') {
            throw new RuntimeException('Definisi routine ' . $routine['ROUTINE_NAME'] . ' tidak dapat dibaca.');
        }
        $write('DELIMITER $$');
        $write($definition . '$$');
        $write('DELIMITER ;');
    }

    $triggers = $pdo->query(
        'SELECT TRIGGER_NAME FROM information_schema.TRIGGERS
         WHERE TRIGGER_SCHEMA = DATABASE() ORDER BY ACTION_ORDER, TRIGGER_NAME'
    )->fetchAll(PDO::FETCH_COLUMN);
    foreach ($triggers as $trigger) {
        $name = $quoteIdentifier((string) $trigger);
        $create = $pdo->query('SHOW CREATE TRIGGER ' . $name)->fetch(PDO::FETCH_NUM);
        $definition = (string) ($create[2] ?? '');
        if ($definition === '') {
            throw new RuntimeException('Definisi trigger ' . $trigger . ' tidak dapat dibaca.');
        }
        $write('DELIMITER $$');
        $write($definition . '$$');
        $write('DELIMITER ;');
    }

    foreach ($events as $event) {
        $name = $quoteIdentifier((string) $event);
        $create = $pdo->query('SHOW CREATE EVENT ' . $name)->fetch(PDO::FETCH_NUM);
        $definition = (string) ($create[3] ?? '');
        if ($definition === '') {
            throw new RuntimeException('Definisi event ' . $event . ' tidak dapat dibaca.');
        }
        $write('DELIMITER $$');
        $write($definition . '$$');
        $write('DELIMITER ;');
    }
    $write('SET FOREIGN_KEY_CHECKS=1;');
}

function validateDatabaseRestoreFile(string $path): void
{
    if (!is_file($path) || is_link($path)) {
        throw new RuntimeException('File SQL restore tidak valid.');
    }
    $size = filesize($path);
    if ($size === false || $size < 20 || $size > DATABASE_BACKUP_MAX_BYTES) {
        throw new RuntimeException('Ukuran file SQL harus lebih besar dari 0 dan tidak melebihi 64 MB.');
    }
    $sql = file_get_contents($path);
    if ($sql === false || str_contains($sql, "\0")) {
        throw new RuntimeException('Isi file SQL tidak dapat dibaca atau bukan file teks SQL.');
    }
    $normalizedSql = expandDatabaseExecutableComments($sql);
    $statements = splitDatabaseRestoreStatements($normalizedSql);
    $hasDatabaseObjects = false;
    foreach ($statements as $statement) {
        $command = stripLeadingDatabaseComments($statement);
        if ($command === '') {
            continue;
        }
        if (preg_match('/^(?:DROP\s+DATABASE|CREATE\s+DATABASE|ALTER\s+DATABASE|USE\b|CREATE\s+USER|DROP\s+USER|GRANT\b|REVOKE\b|SET\s+GLOBAL|LOAD\s+DATA\b|INSTALL\s+PLUGIN|UNINSTALL\s+PLUGIN|CREATE\s+SERVER|DROP\s+SERVER|SOURCE\b|\\\\(?:!|\.))/i', $command)
            || preg_match('/\b(?:INTO\s+(?:OUTFILE|DUMPFILE)|LOAD_FILE\s*\(|SONAME\b|SLEEP\s*\(|BENCHMARK\s*\()/i', $command)
            || preg_match('/\b(?:mysql|information_schema|performance_schema|sys)\s*\./i', $command)) {
            throw new RuntimeException('File SQL berisi perintah di luar ruang lingkup restore database aplikasi.');
        }
        if (preg_match('/^(?:CREATE\s+(?:(?:OR\s+REPLACE\s+)?(?:DEFINER\s*=\s*[^ ]+\s+)?(?:TABLE|VIEW|FUNCTION|PROCEDURE|TRIGGER|EVENT))|INSERT\s+INTO|REPLACE\s+INTO)\b/i', $command)) {
            $hasDatabaseObjects = true;
        }
    }
    if (!$hasDatabaseObjects) {
        throw new RuntimeException('File tidak terlihat seperti dump database yang dapat dipulihkan.');
    }
}

function expandDatabaseExecutableComments(string $sql): string
{
    return preg_replace_callback(
        '/\/\*!\d*\s*(.*?)\*\//s',
        static fn(array $match): string => $match[1],
        $sql
    ) ?? $sql;
}

function stripLeadingDatabaseComments(string $statement): string
{
    $statement = ltrim($statement);
    while ($statement !== '') {
        if (str_starts_with($statement, '--')) {
            $newline = strpos($statement, "\n");
            $statement = $newline === false ? '' : ltrim(substr($statement, $newline + 1));
            continue;
        }
        if ($statement[0] === '#') {
            $newline = strpos($statement, "\n");
            $statement = $newline === false ? '' : ltrim(substr($statement, $newline + 1));
            continue;
        }
        if (str_starts_with($statement, '/*')) {
            $end = strpos($statement, '*/');
            if ($end === false) {
                return '';
            }
            $statement = ltrim(substr($statement, $end + 2));
            continue;
        }
        break;
    }
    return $statement;
}

function executeDatabaseRestore(PDO $pdo, string $path): void
{
    validateDatabaseRestoreFile($path);
    $mysql = databaseClientAvailable('mysql') ? findDatabaseClient('mysql') : null;
    if ($mysql !== null) {
        $process = proc_open(
            databaseClientArguments($mysql, false),
            [0 => ['pipe', 'r'], 1 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            databaseClientEnvironment()
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Client mysql tidak dapat dijalankan.');
        }
        $input = fopen($path, 'rb');
        if (!$input || stream_copy_to_stream($input, $pipes[0]) === false) {
            if (is_resource($input)) {
                fclose($input);
            }
            fclose($pipes[0]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[2]);
            proc_close($process);
            throw new RuntimeException('File SQL tidak dapat diteruskan ke client mysql: ' . trim((string) $stderr));
        }
        fclose($input);
        fclose($pipes[0]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        if ($exitCode !== 0) {
            throw new RuntimeException('Restore mysql gagal. Snapshot sebelum restore tetap tersimpan. ' . trim((string) $stderr));
        }
        return;
    }

    $sql = file_get_contents($path);
    if ($sql === false) {
        throw new RuntimeException('File SQL tidak dapat dibaca.');
    }
    $sql = expandDatabaseExecutableComments($sql);
    $statements = splitDatabaseRestoreStatements($sql);
    $pdo->beginTransaction();
    try {
        foreach ($statements as $statement) {
            $pdo->exec($statement);
        }
        if ($pdo->inTransaction()) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw new RuntimeException('Restore SQL gagal pada koneksi PDO. Snapshot sebelum restore tetap tersimpan. ' . $e->getMessage(), 0, $e);
    }
}

function splitDatabaseRestoreStatements(string $sql): array
{
    $statements = [];
    $buffer = '';
    $delimiter = ';';
    $state = 'normal';
    $lines = preg_split('/(?<=\n)/', $sql) ?: [];

    foreach ($lines as $line) {
        if ($state === 'normal' && preg_match('/^\s*DELIMITER\s+(\S+)\s*$/i', trim($line), $match)) {
            $delimiter = $match[1];
            continue;
        }
        $length = strlen($line);
        for ($i = 0; $i < $length;) {
            $char = $line[$i];
            $next = $line[$i + 1] ?? '';

            if ($state === 'line-comment') {
                $buffer .= $char;
                if ($char === "\n") {
                    $state = 'normal';
                }
                $i++;
                continue;
            }
            if ($state === 'block-comment') {
                $buffer .= $char;
                if ($char === '*' && $next === '/') {
                    $buffer .= '/';
                    $i += 2;
                    $state = 'normal';
                } else {
                    $i++;
                }
                continue;
            }
            if ($state !== 'normal') {
                $buffer .= $char;
                if ($char === '\\' && $state !== 'backtick' && isset($line[$i + 1])) {
                    $buffer .= $line[$i + 1];
                    $i += 2;
                    continue;
                }
                $close = $state === 'single' ? "'" : ($state === 'double' ? '"' : '`');
                if ($char === $close) {
                    if ($next === $close) {
                        $buffer .= $next;
                        $i += 2;
                        continue;
                    }
                    $state = 'normal';
                }
                $i++;
                continue;
            }

            if (substr($line, $i, strlen($delimiter)) === $delimiter) {
                $statement = trim($buffer);
                if ($statement !== '') {
                    $statements[] = $statement;
                }
                $buffer = '';
                $i += strlen($delimiter);
                continue;
            }
            if ($char === "'" || $char === '"' || $char === '`') {
                $state = $char === "'" ? 'single' : ($char === '"' ? 'double' : 'backtick');
            } elseif ($char === '#' || ($char === '-' && $next === '-' && (($line[$i + 2] ?? ' ') <= ' '))) {
                $state = 'line-comment';
            } elseif ($char === '/' && $next === '*') {
                $state = 'block-comment';
            }
            $buffer .= $char;
            $i++;
        }
    }

    $statement = trim($buffer);
    if ($statement !== '') {
        $statements[] = $statement;
    }
    return $statements;
}

function inspectDatabaseStatus(PDO $pdo): array
{
    $tables = $pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);
    $baseTableCount = 0;
    $viewCount = 0;
    foreach ($tables as [$name, $type]) {
        if ($type === 'BASE TABLE') {
            $baseTableCount++;
        } elseif ($type === 'VIEW') {
            $viewCount++;
        }
    }

    $routineCount = (int) $pdo->query(
        'SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()'
    )->fetchColumn();
    $triggerCount = (int) $pdo->query(
        'SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()'
    )->fetchColumn();
    $eventCount = (int) $pdo->query(
        'SELECT COUNT(*) FROM information_schema.EVENTS WHERE EVENT_SCHEMA = DATABASE()'
    )->fetchColumn();
    $hasFnHitungDenda = (int) $pdo->query(
        "SELECT COUNT(*) FROM information_schema.ROUTINES
         WHERE ROUTINE_SCHEMA = DATABASE()
           AND ROUTINE_TYPE = 'FUNCTION'
           AND ROUTINE_NAME = 'fn_hitung_denda'"
    )->fetchColumn() > 0;

    return [
        'tables'              => $baseTableCount,
        'views'               => $viewCount,
        'routines'            => $routineCount,
        'triggers'            => $triggerCount,
        'events'              => $eventCount,
        'has_fn_hitung_denda' => $hasFnHitungDenda,
        'is_empty'            => ($baseTableCount + $viewCount + $routineCount + $triggerCount + $eventCount) === 0,
    ];
}

function databaseHasObjects(PDO $pdo): bool
{
    return !inspectDatabaseStatus($pdo)['is_empty'];
}

function purgeDatabaseObjects(PDO $pdo): array
{
    $quoteIdentifier = static fn(string $name): string => '`' . str_replace('`', '``', $name) . '`';

    $dropped = [
        'tables'   => 0,
        'views'    => 0,
        'routines' => 0,
        'triggers' => 0,
        'events'   => 0,
    ];

    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    try {
        $triggers = $pdo->query(
            'SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()'
        )->fetchAll(PDO::FETCH_COLUMN);
        foreach ($triggers as $trigger) {
            $pdo->exec('DROP TRIGGER IF EXISTS ' . $quoteIdentifier((string) $trigger));
            $dropped['triggers']++;
        }

        $events = $pdo->query(
            'SELECT EVENT_NAME FROM information_schema.EVENTS WHERE EVENT_SCHEMA = DATABASE()'
        )->fetchAll(PDO::FETCH_COLUMN);
        foreach ($events as $event) {
            $pdo->exec('DROP EVENT IF EXISTS ' . $quoteIdentifier((string) $event));
            $dropped['events']++;
        }

        $routines = $pdo->query(
            'SELECT ROUTINE_NAME, ROUTINE_TYPE FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()'
        )->fetchAll();
        foreach ($routines as $routine) {
            $type = strtoupper((string) $routine['ROUTINE_TYPE']) === 'PROCEDURE' ? 'PROCEDURE' : 'FUNCTION';
            $pdo->exec('DROP ' . $type . ' IF EXISTS ' . $quoteIdentifier((string) $routine['ROUTINE_NAME']));
            $dropped['routines']++;
        }

        $tables = $pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);
        $views = [];
        $baseTables = [];
        foreach ($tables as [$name, $type]) {
            if ($type === 'VIEW') {
                $views[] = (string) $name;
            } elseif ($type === 'BASE TABLE') {
                $baseTables[] = (string) $name;
            }
        }

        foreach ($views as $view) {
            $pdo->exec('DROP VIEW IF EXISTS ' . $quoteIdentifier($view));
            $dropped['views']++;
        }
        foreach ($baseTables as $table) {
            $pdo->exec('DROP TABLE IF EXISTS ' . $quoteIdentifier($table));
            $dropped['tables']++;
        }
    } finally {
        try {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        } catch (Throwable) {
            // Abaikan error saat mengembalikan FOREIGN_KEY_CHECKS
        }
    }

    return $dropped;
}

function restoreDatabaseBackup(PDO $pdo, string $sourcePath): string
{
    validateDatabaseRestoreFile($sourcePath);
    $hasObjects = databaseHasObjects($pdo);
    $safetyFilename = $hasObjects ? createDatabaseBackup($pdo, 'pre_restore') : '';
    $safetyPath = $safetyFilename !== '' ? databaseBackupPath($safetyFilename) : '';
    try {
        executeDatabaseRestore($pdo, $sourcePath);
        return $safetyFilename;
    } catch (Throwable $restoreError) {
        if ($safetyPath === '') {
            throw new RuntimeException(
                'Restore gagal dari kondisi database kosong. Detail: ' . $restoreError->getMessage(),
                0,
                $restoreError
            );
        }
        try {
            executeDatabaseRestore($pdo, $safetyPath);
        } catch (Throwable $recoveryError) {
            error_log('Restore database gagal dan pemulihan snapshot juga gagal: ' . $recoveryError->getMessage());
            throw new RuntimeException(
                'Restore gagal dan pemulihan otomatis tidak berhasil. Jangan hapus snapshot ' . $safetyFilename . '; minta administrator memulihkannya.',
                0,
                $restoreError
            );
        }
        throw new RuntimeException(
            'Restore gagal; database sebelumnya telah dipulihkan. Detail: ' . $restoreError->getMessage(),
            0,
            $restoreError
        );
    }
}
