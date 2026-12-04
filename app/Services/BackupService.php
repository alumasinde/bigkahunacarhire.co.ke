<?php
declare(strict_types=1);

/**
 * Backup building blocks used by bin/backup.php:
 *   - database dump (consistent InnoDB snapshot, gzipped)
 *   - zip archives of folders
 *   - integrity checks
 *   - file encryption (libsodium secretstream, XChaCha20-Poly1305)
 *   - upload to S3-compatible storage (AWS S3, Backblaze B2, Cloudflare R2,
 *     Wasabi...) with AWS Signature V4, no SDK needed.
 */
final class BackupService
{
    private const MAGIC = "BKENC1\n";
    private const CHUNK = 1048576;

    // ----- Database --------------------------------------------------------

    /** Writes a gzipped SQL dump and returns the number of rows written. */
    public function dumpDatabase(PDO $pdo, string $file): int
    {
        $gz = gzopen($file, 'wb6');
        if ($gz === false) throw new RuntimeException("Could not open {$file} for writing.");
        $write = static function (string $line) use ($gz): void {
            if (gzwrite($gz, $line . "\n") === false) throw new RuntimeException('Writing the database backup failed (disk full?).');
        };

        // One consistent point-in-time view of every InnoDB table.
        $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');

        $write('-- Big Kahuna Car Hire database backup');
        $write('-- Created: ' . date('c'));
        $write('-- Database: ' . DB_NAME);
        $write('SET NAMES utf8mb4;');
        $write('SET FOREIGN_KEY_CHECKS=0;');
        $write('');

        $rowCount = 0;
        foreach ($pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as [$table, $type]) {
            if (strtoupper((string) $type) !== 'BASE TABLE') continue;
            $quoted = '`' . str_replace('`', '``', (string) $table) . '`';
            $createStmt = $pdo->query('SHOW CREATE TABLE ' . $quoted);
            $create = $createStmt->fetch(PDO::FETCH_NUM);
            $createStmt->closeCursor();
            $write('-- Table ' . $table);
            $write('DROP TABLE IF EXISTS ' . $quoted . ';');
            $write((string) ($create[1] ?? '') . ';');
            $write('');
            $rows = $pdo->query('SELECT * FROM ' . $quoted);
            $columns = null;
            while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
                $columns ??= '(`' . implode('`,`', array_map(static fn($c) => str_replace('`', '``', $c), array_keys($row))) . '`)';
                $values = array_map(static fn($v): string => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values($row));
                $write('INSERT INTO ' . $quoted . ' ' . $columns . ' VALUES (' . implode(',', $values) . ');');
                $rowCount++;
            }
            $rows->closeCursor();
            $write('');
        }
        $pdo->exec('COMMIT');
        $write('SET FOREIGN_KEY_CHECKS=1;');
        $write('-- End of backup');
        if (!gzclose($gz)) throw new RuntimeException('Closing the database backup failed.');
        return $rowCount;
    }

    // ----- Archives ----------------------------------------------------------

    /**
     * Zips $dir into $zipFile, skipping any path that starts with one of
     * $exclude (absolute paths). Returns the number of files added.
     */
    public function zipFolder(string $dir, string $zipFile, array $exclude = []): int
    {
        if (!class_exists('ZipArchive')) throw new RuntimeException('The PHP zip extension is not enabled.');
        $zip = new ZipArchive();
        if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Could not create {$zipFile}.");
        }
        $dir = rtrim(str_replace('\\', '/', $dir), '/');
        $exclude = array_map(static fn($p) => rtrim(str_replace('\\', '/', $p), '/') . '/', $exclude);
        $count = 0;
        if (is_dir($dir)) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if (!$file->isFile()) continue;
                $path = str_replace('\\', '/', $file->getPathname());
                foreach ($exclude as $ex) {
                    if (str_starts_with($path, $ex)) continue 2;
                }
                $zip->addFile($file->getPathname(), substr($path, strlen($dir) + 1));
                $count++;
            }
        }
        if ($count === 0) $zip->addFromString('EMPTY.txt', "No files at backup time.\n");
        if (!$zip->close()) throw new RuntimeException("Writing {$zipFile} failed (disk full?).");
        return $count;
    }

    // ----- Verification ------------------------------------------------------

    /** Reads a .sql.gz to the end and checks it is complete. Throws if damaged. */
    public function verifyDump(string $file): void
    {
        $gz = gzopen($file, 'rb');
        if ($gz === false) throw new RuntimeException("Cannot open {$file}.");
        $tail = '';
        $tables = 0;
        while (!gzeof($gz)) {
            $line = gzgets($gz, 1 << 20);
            if ($line === false) break;
            if (str_starts_with($line, 'CREATE TABLE')) $tables++;
            $tail = $line;
        }
        gzclose($gz);
        if (trim($tail) !== '-- End of backup') throw new RuntimeException('The database backup is incomplete or damaged.');
        if ($tables === 0) throw new RuntimeException('The database backup contains no tables.');
    }

    public function verifyZip(string $file): void
    {
        $zip = new ZipArchive();
        $result = $zip->open($file, ZipArchive::CHECKCONS);
        if ($result !== true) throw new RuntimeException("The archive {$file} is damaged (zip error {$result}).");
        $zip->close();
    }

    // ----- Encryption --------------------------------------------------------

    public static function generateKey(): string
    {
        return base64_encode(random_bytes(SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES));
    }

    public static function parseKey(string $key): string
    {
        $raw = base64_decode(trim($key), true);
        if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new RuntimeException('BACKUP_ENCRYPTION_KEY is not valid. Generate one with: php bin/backup.php --generate-key');
        }
        return $raw;
    }

    /** Encrypts $in to $out in 1 MB authenticated chunks. */
    public function encryptFile(string $in, string $out, string $rawKey): void
    {
        if (!function_exists('sodium_crypto_secretstream_xchacha20poly1305_init_push')) {
            throw new RuntimeException('The PHP sodium extension is required for encrypted backups.');
        }
        $src = fopen($in, 'rb');
        $dst = fopen($out, 'wb');
        if (!$src || !$dst) throw new RuntimeException('Could not open files for encryption.');
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($rawKey);
        fwrite($dst, self::MAGIC . $header);
        $size = filesize($in);
        $read = 0;
        do {
            $chunk = (string) fread($src, self::CHUNK);
            $read += strlen($chunk);
            $last = $read >= $size;
            $tag = $last ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
            $cipher = sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, '', $tag);
            if (fwrite($dst, pack('N', strlen($cipher)) . $cipher) === false) throw new RuntimeException('Writing the encrypted backup failed.');
        } while (!$last);
        fclose($src);
        if (!fclose($dst)) throw new RuntimeException('Writing the encrypted backup failed.');
    }

    /** Decrypts a file made by encryptFile(). Throws if the key is wrong or the file was changed. */
    public function decryptFile(string $in, string $out, string $rawKey): void
    {
        $src = fopen($in, 'rb');
        if (!$src || fread($src, strlen(self::MAGIC)) !== self::MAGIC) throw new RuntimeException("{$in} is not an encrypted backup.");
        $header = (string) fread($src, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
        $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $rawKey);
        $dst = fopen($out, 'wb');
        $final = false;
        while (!$final) {
            $len = fread($src, 4);
            if ($len === false || strlen($len) !== 4) throw new RuntimeException('The encrypted backup is truncated.');
            $cipher = (string) fread($src, unpack('N', $len)[1]);
            $result = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $cipher);
            if ($result === false) throw new RuntimeException('Decryption failed: wrong key or damaged file.');
            [$plain, $tag] = $result;
            fwrite($dst, $plain);
            $final = $tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
        }
        fclose($src);
        fclose($dst);
    }

    // ----- Off-site upload (S3-compatible) ------------------------------------

    public static function offsiteConfig(): ?array
    {
        $cfg = [
            'endpoint' => rtrim((string) env('BACKUP_S3_ENDPOINT', ''), '/'),
            'region' => (string) env('BACKUP_S3_REGION', 'auto'),
            'bucket' => (string) env('BACKUP_S3_BUCKET', ''),
            'key' => (string) env('BACKUP_S3_ACCESS_KEY', ''),
            'secret' => (string) env('BACKUP_S3_SECRET_KEY', ''),
            'prefix' => trim((string) env('BACKUP_S3_PREFIX', 'bigkahuna'), '/'),
        ];
        foreach (['endpoint', 'bucket', 'key', 'secret'] as $required) {
            if ($cfg[$required] === '') return null;
        }
        if (!preg_match('#^https://#i', $cfg['endpoint'])) {
            throw new RuntimeException('BACKUP_S3_ENDPOINT must start with https://');
        }
        return $cfg;
    }

    /** Uploads $file to the bucket as $objectKey (path-style URL, SigV4). */
    public function upload(array $cfg, string $file, string $objectKey): void
    {
        $host = (string) parse_url($cfg['endpoint'], PHP_URL_HOST);
        $hostHeader = $host . (parse_url($cfg['endpoint'], PHP_URL_PORT) ? ':' . parse_url($cfg['endpoint'], PHP_URL_PORT) : '');
        $basePath = rtrim((string) parse_url($cfg['endpoint'], PHP_URL_PATH), '/');
        $path = $basePath . '/' . rawurlencode($cfg['bucket']) . '/' . implode('/', array_map('rawurlencode', explode('/', $objectKey)));
        $payloadHash = hash_file('sha256', $file);
        $amzDate = gmdate('Ymd\THis\Z');
        $date = substr($amzDate, 0, 8);
        $scope = "{$date}/{$cfg['region']}/s3/aws4_request";

        $canonical = "PUT\n{$path}\n\nhost:{$hostHeader}\nx-amz-content-sha256:{$payloadHash}\nx-amz-date:{$amzDate}\n\nhost;x-amz-content-sha256;x-amz-date\n{$payloadHash}";
        $toSign = "AWS4-HMAC-SHA256\n{$amzDate}\n{$scope}\n" . hash('sha256', $canonical);
        $signingKey = hash_hmac('sha256', 'aws4_request', hash_hmac('sha256', 's3', hash_hmac('sha256', $cfg['region'], hash_hmac('sha256', $date, 'AWS4' . $cfg['secret'], true), true), true), true);
        $signature = hash_hmac('sha256', $toSign, $signingKey);

        $fh = fopen($file, 'rb');
        $port = parse_url($cfg['endpoint'], PHP_URL_PORT);
        $ch = curl_init(parse_url($cfg['endpoint'], PHP_URL_SCHEME) . '://' . $host . ($port ? ':' . $port : '') . $path);
        curl_setopt_array($ch, [
            CURLOPT_PUT => true,
            CURLOPT_INFILE => $fh,
            CURLOPT_INFILESIZE => filesize($file),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 1800,
            CURLOPT_HTTPHEADER => [
                'x-amz-content-sha256: ' . $payloadHash,
                'x-amz-date: ' . $amzDate,
                'Authorization: AWS4-HMAC-SHA256 Credential=' . $cfg['key'] . '/' . $scope . ', SignedHeaders=host;x-amz-content-sha256;x-amz-date, Signature=' . $signature,
                'Expect:',
            ],
        ]);
        $response = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        fclose($fh);
        if ($response === false) throw new RuntimeException('Off-site upload failed: ' . $error);
        if ($code < 200 || $code >= 300) {
            $message = preg_match('#<Message>(.*?)</Message>#s', (string) $response, $m) ? $m[1] : substr(strip_tags((string) $response), 0, 200);
            throw new RuntimeException("Off-site upload of " . basename($file) . " failed (HTTP {$code}): {$message}");
        }
    }
}
