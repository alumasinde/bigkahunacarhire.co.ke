<?php
declare(strict_types=1);

/**
 * bin/backup.php — database + uploaded media backup with retention.
 *
 *   php bin/backup.php
 *   php bin/backup.php --out=/path/to/backups --keep=14
 *   php bin/backup.php --no-uploads
 *
 * Produces, in the output directory:
 *   db-YYYYmmdd-HHMMSS.sql.gz      schema + data, gzipped
 *   uploads-YYYYmmdd-HHMMSS.zip    public_html/assets/images (unless skipped)
 *
 * Keeps the newest --keep files of each kind (default 7) and deletes older
 * ones. Credentials are read from .env and never printed.
 *
 * Restore:
 *   gunzip -c db-YYYYmmdd-HHMMSS.sql.gz | mysql -u USER -p DB_NAME
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require dirname(__DIR__) . '/config/config.php';

$options = [];
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--')) {
        [$key, $value] = array_pad(explode('=', substr($arg, 2), 2), 2, '1');
        $options[$key] = $value;
    }
}

$outDir = rtrim((string) ($options['out'] ?? APP_ROOT . '/storage/backups'), '/\\');
$keep = max(1, (int) ($options['keep'] ?? 7));
$doUploads = !isset($options['no-uploads']);
$uploadsDir = (string) ($options['uploads'] ?? APP_ROOT . '/public_html/assets/images');

if (!is_dir($outDir) && !mkdir($outDir, 0775, true) && !is_dir($outDir)) {
    fwrite(STDERR, "Could not create backup directory: {$outDir}\n");
    exit(1);
}

$pdo = Database::connection();
$pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);

$stamp = date('Ymd-His');
$dbFile = $outDir . '/db-' . $stamp . '.sql.gz';

$gz = gzopen($dbFile, 'wb6');
if ($gz === false) {
    fwrite(STDERR, "Could not open {$dbFile} for writing.\n");
    exit(1);
}

$write = static function (string $line) use ($gz): void {
    gzwrite($gz, $line . "\n");
};

$write('-- Big Kahuna Car Hire database backup');
$write('-- Created: ' . date('c'));
$write('-- Database: ' . DB_NAME);
$write('SET NAMES utf8mb4;');
$write('SET FOREIGN_KEY_CHECKS=0;');
$write('');

$tables = $pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);
$rowCount = 0;

foreach ($tables as [$table, $type]) {
    if (strtoupper((string) $type) !== 'BASE TABLE') {
        continue;
    }

    $quoted = '`' . str_replace('`', '``', (string) $table) . '`';
    $create = $pdo->query('SHOW CREATE TABLE ' . $quoted)->fetch(PDO::FETCH_NUM);
    $write('-- Table ' . $table);
    $write('DROP TABLE IF EXISTS ' . $quoted . ';');
    $write((string) ($create[1] ?? '') . ';');
    $write('');

    $rows = $pdo->query('SELECT * FROM ' . $quoted);
    $columns = null;

    while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
        if ($columns === null) {
            $columns = array_keys($row);
        }
        $values = array_map(
            static fn($value): string => $value === null ? 'NULL' : $pdo->quote((string) $value),
            array_values($row)
        );
        $write('INSERT INTO ' . $quoted . ' (`' . implode('`,`', $columns) . '`) VALUES (' . implode(',', $values) . ');');
        $rowCount++;
    }
    $rows->closeCursor();
    $write('');
}

$write('SET FOREIGN_KEY_CHECKS=1;');
gzclose($gz);

printf("Database backup: %s (%.1f KB, %d rows)\n", $dbFile, filesize($dbFile) / 1024, $rowCount);

$files = [$dbFile];

if ($doUploads) {
    if (!is_dir($uploadsDir)) {
        echo "Uploads backup skipped: {$uploadsDir} does not exist.\n";
    } elseif (!class_exists('ZipArchive')) {
        echo "Uploads backup skipped: the PHP zip extension is not enabled.\n";
    } else {
        $zipFile = $outDir . '/uploads-' . $stamp . '.zip';
        $zip = new ZipArchive();
        if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            fwrite(STDERR, "Could not create {$zipFile}.\n");
            exit(1);
        }

        $count = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($uploadsDir, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $relative = substr($file->getPathname(), strlen($uploadsDir) + 1);
            $zip->addFile($file->getPathname(), str_replace('\\', '/', $relative));
            $count++;
        }
        $zip->close();

        printf("Uploads backup: %s (%.1f KB, %d files)\n", $zipFile, filesize($zipFile) / 1024, $count);
        $files[] = $zipFile;
    }
}

foreach (['db-*.sql.gz', 'uploads-*.zip'] as $pattern) {
    $matches = glob($outDir . '/' . $pattern) ?: [];
    sort($matches);
    foreach (array_slice($matches, 0, max(0, count($matches) - $keep)) as $old) {
        if (@unlink($old)) {
            echo 'Removed old backup: ' . $old . "\n";
        }
    }
}

echo "Retention: keeping the newest {$keep} of each backup type.\n";
echo "Done.\n";
