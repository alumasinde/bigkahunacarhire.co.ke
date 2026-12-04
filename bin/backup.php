<?php
declare(strict_types=1);

/**
 * bin/backup.php — nightly backup: database, photos and private documents,
 * checked, encrypted and copied off the server.
 *
 * Run nightly, for example in cPanel → Cron Jobs (02:30 every day):
 *   30 2 * * * /usr/local/bin/php /home/USER/path/to/site/bin/backup.php >/dev/null 2>&1
 *
 *   php bin/backup.php                     full backup (+ off-site copy when configured)
 *   php bin/backup.php --keep=14           keep 14 local copies of each kind (default 7)
 *   php bin/backup.php --out=/path         write somewhere other than storage/backups
 *   php bin/backup.php --no-uploads        skip the photo archive
 *   php bin/backup.php --no-offsite        do not upload this run
 *   php bin/backup.php --generate-key      print a new BACKUP_ENCRYPTION_KEY
 *   php bin/backup.php --decrypt=FILE.enc  decrypt a backup (writes FILE without .enc)
 *
 * Produces, in the output directory:
 *   db-STAMP.sql.gz          database (consistent snapshot, gzipped)
 *   uploads-STAMP.zip        public_html/assets/images (car photos, guides...)
 *   private-STAMP.zip.enc    storage/private: customer ID / licence uploads and
 *                            vehicle documents, encrypted with BACKUP_ENCRYPTION_KEY
 *                            (private-STAMP.zip, owner-readable only, if no key is set)
 *
 * Every file is read back and checked before it counts as a backup. When
 * BACKUP_S3_* is set in .env the files are uploaded to S3-compatible storage
 * (Backblaze B2, Cloudflare R2, AWS S3, Wasabi); the database and private
 * files are always encrypted before they leave the server, so off-site upload
 * requires BACKUP_ENCRYPTION_KEY. Keep a copy of that key somewhere other than
 * this server, or the off-site copies cannot be opened. If anything fails the
 * admin notification email is told.
 *
 * Restore:
 *   php bin/backup.php --decrypt=db-STAMP.sql.gz.enc        (off-site copies only)
 *   gunzip -c db-STAMP.sql.gz | mysql -u USER -p DB_NAME
 *   unzip uploads-STAMP.zip -d public_html/assets/images
 *   php bin/backup.php --decrypt=private-STAMP.zip.enc && unzip private-STAMP.zip -d storage/private
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once dirname(__DIR__) . '/config/config.php';
spl_autoload_register(static function (string $class): void {
    $file = APP_ROOT . '/app/Services/' . $class . '.php';
    if (is_file($file)) require_once $file;
});

$options = [];
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--')) {
        [$key, $value] = array_pad(explode('=', substr($arg, 2), 2), 2, '1');
        $options[$key] = $value;
    }
}

$service = new BackupService();

if (isset($options['generate-key'])) {
    echo BackupService::generateKey() . "\n";
    echo "Add it to .env as BACKUP_ENCRYPTION_KEY=... and keep a copy in your password manager.\n";
    exit(0);
}

if (isset($options['decrypt'])) {
    try {
        $in = (string) $options['decrypt'];
        if (!is_file($in) || !str_ends_with($in, '.enc')) throw new RuntimeException('Give an existing .enc file: --decrypt=FILE.enc');
        $out = substr($in, 0, -4);
        if (file_exists($out)) throw new RuntimeException("{$out} already exists; move it first.");
        $service->decryptFile($in, $out, BackupService::parseKey((string) env('BACKUP_ENCRYPTION_KEY', '')));
        echo "Decrypted to {$out}\n";
        exit(0);
    } catch (Throwable $e) {
        if (isset($out) && is_file($out)) @unlink($out);
        fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
        exit(1);
    }
}

$outDir = rtrim((string) ($options['out'] ?? APP_ROOT . '/storage/backups'), '/\\');
$keep = max(1, (int) ($options['keep'] ?? 7));
$stamp = date('Ymd-His');
$log = [];
$say = static function (string $line) use (&$log): void {
    $log[] = $line;
    echo $line . "\n";
};
$warnings = [];

try {
    if (!is_dir($outDir) && !mkdir($outDir, 0750, true) && !is_dir($outDir)) {
        throw new RuntimeException("Could not create backup directory: {$outDir}");
    }
    $rawKey = trim((string) env('BACKUP_ENCRYPTION_KEY', '')) !== '' ? BackupService::parseKey((string) env('BACKUP_ENCRYPTION_KEY')) : null;
    $offsite = isset($options['no-offsite']) ? null : BackupService::offsiteConfig();
    if ($offsite && $rawKey === null) {
        throw new RuntimeException('Off-site backup is configured but BACKUP_ENCRYPTION_KEY is missing. Customer data is never uploaded unencrypted. Run: php bin/backup.php --generate-key');
    }

    // 1. Database
    $pdo = Database::connection();
    $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
    $dbFile = $outDir . '/db-' . $stamp . '.sql.gz';
    $rows = $service->dumpDatabase($pdo, $dbFile);
    $service->verifyDump($dbFile);
    @chmod($dbFile, 0600);
    $say(sprintf('Database: %s (%.1f KB, %d rows) - checked', basename($dbFile), filesize($dbFile) / 1024, $rows));

    // 2. Public photos
    $uploadsFile = null;
    if (!isset($options['no-uploads'])) {
        $uploadsFile = $outDir . '/uploads-' . $stamp . '.zip';
        $count = $service->zipFolder(APP_ROOT . '/public_html/assets/images', $uploadsFile);
        $service->verifyZip($uploadsFile);
        $say(sprintf('Photos: %s (%.1f KB, %d files) - checked', basename($uploadsFile), filesize($uploadsFile) / 1024, $count));
    }

    // 3. Private documents (IDs, licences, vehicle papers)
    $privateZip = $outDir . '/private-' . $stamp . '.zip';
    $count = $service->zipFolder(APP_ROOT . '/storage/private', $privateZip);
    $service->verifyZip($privateZip);
    if ($rawKey !== null) {
        $privateFile = $privateZip . '.enc';
        $service->encryptFile($privateZip, $privateFile, $rawKey);
        // Prove the encrypted copy opens before deleting the plain one.
        $check = $privateZip . '.check';
        $service->decryptFile($privateFile, $check, $rawKey);
        $same = hash_file('sha256', $check) === hash_file('sha256', $privateZip);
        @unlink($check);
        if (!$same) throw new RuntimeException('The encrypted private-files backup did not decrypt correctly.');
        @unlink($privateZip);
    } else {
        $privateFile = $privateZip;
        $warnings[] = 'BACKUP_ENCRYPTION_KEY is not set, so private documents are stored unencrypted on this server and not uploaded off-site.';
    }
    @chmod($privateFile, 0600);
    $say(sprintf('Private documents: %s (%.1f KB, %d files) - checked', basename($privateFile), filesize($privateFile) / 1024, $count));

    // 4. Off-site copy
    if ($offsite) {
        $folder = $offsite['prefix'] !== '' ? $offsite['prefix'] . '/' : '';
        $folder .= date('Y/m/');
        $dbEnc = $dbFile . '.enc';
        $service->encryptFile($dbFile, $dbEnc, $rawKey);
        try {
            foreach (array_filter([$dbEnc, $uploadsFile, $privateFile]) as $file) {
                $service->upload($offsite, $file, $folder . basename($file));
                $say('Uploaded off-site: ' . $folder . basename($file));
            }
        } finally {
            @unlink($dbEnc);
        }
    } elseif (!isset($options['no-offsite'])) {
        $warnings[] = 'Off-site backup is not configured (BACKUP_S3_* in .env), so backups only exist on this server.';
    }

    // 5. Local retention (off-site retention is set with a lifecycle rule on the bucket)
    foreach (['db-*.sql.gz', 'uploads-*.zip', 'private-*.zip.enc', 'private-*.zip'] as $pattern) {
        $matches = glob($outDir . '/' . $pattern) ?: [];
        sort($matches);
        foreach (array_slice($matches, 0, max(0, count($matches) - $keep)) as $old) {
            if (@unlink($old)) $say('Removed old backup: ' . basename($old));
        }
    }
    foreach ($warnings as $warning) $say('Warning: ' . $warning);
    $say("Done. Keeping the newest {$keep} local copies of each kind.");
    exit(0);
} catch (Throwable $e) {
    $message = $e->getMessage();
    fwrite(STDERR, 'Backup FAILED: ' . $message . "\n");
    error_log('[BACKUP] ' . $message);
    try {
        $to = setting('notifications', 'admin_notification_email', '');
        if ($to !== '' && filter_var($to, FILTER_VALIDATE_EMAIL)) {
            (new MailService())->send(
                $to,
                'Backup failed - Big Kahuna Car Hire',
                '<p>The nightly backup on ' . e((string) gethostname()) . ' failed at ' . e(date('Y-m-d H:i')) . '.</p>'
                . '<p><strong>Error:</strong> ' . e($message) . '</p>'
                . ($log ? '<p>Completed before the error:</p><pre>' . e(implode("\n", $log)) . '</pre>' : '')
                . '<p>Run <code>php bin/backup.php</code> on the server to see the full output.</p>'
            );
        }
    } catch (Throwable $mailError) {
        error_log('[BACKUP] Could not send failure email: ' . $mailError->getMessage());
    }
    exit(1);
}
