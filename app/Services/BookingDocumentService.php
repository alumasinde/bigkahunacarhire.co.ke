<?php
declare(strict_types=1);

/**
 * Customer ID and driving licence uploads for a booking.
 *
 * Files live outside the web root in storage/private/booking-documents under
 * random names, so they can never be opened by URL. Staff download them
 * through an authenticated admin route. Only JPEG, PNG, WebP and PDF files up
 * to 5 MB are accepted, checked from the file contents.
 */
final class BookingDocumentService
{
    public const TYPES = ['id_document' => 'ID or passport', 'driving_licence' => 'Driving licence'];
    private const MAX_BYTES = 5 * 1024 * 1024;
    private const MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];

    public function __construct(private PDO $db) {}

    public static function make(): self
    {
        return new self(Database::connection());
    }

    public static function enabled(): bool
    {
        return setting('booking', 'documents_upload_enabled', '0') === '1';
    }

    public static function required(): bool
    {
        return self::enabled() && setting('booking', 'documents_required', '0') === '1';
    }

    private static function dir(): string
    {
        return APP_ROOT . '/storage/private/booking-documents';
    }

    /**
     * Checks the uploads in $files (keyed by document type) without saving
     * anything. Returns [type => error] for files that are present but not
     * acceptable. Missing files are not errors here.
     */
    public function validate(array $files): array
    {
        $errors = [];
        foreach (self::TYPES as $type => $label) {
            $file = $files[$type] ?? null;
            if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
            if (($file['error'] ?? -1) === UPLOAD_ERR_INI_SIZE || ($file['error'] ?? -1) === UPLOAD_ERR_FORM_SIZE || (int) ($file['size'] ?? 0) > self::MAX_BYTES) {
                $errors[$type] = $label . ' is larger than 5 MB. Please upload a smaller photo or PDF.';
                continue;
            }
            if (($file['error'] ?? -1) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
                $errors[$type] = $label . ' could not be uploaded. Please try again.';
                continue;
            }
            if ($this->mimeOf($file['tmp_name']) === null) {
                $errors[$type] = $label . ' must be a photo (JPG, PNG, WebP) or a PDF.';
            }
        }
        return $errors;
    }

    /** True when an upload for $type is present in $files. */
    public static function hasFile(array $files, string $type): bool
    {
        return isset($files[$type]) && ($files[$type]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    }

    /** Saves validated uploads for a booking. Returns the number saved. */
    public function storeForBooking(int $bookingId, array $files): int
    {
        $dir = self::dir();
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Document storage is not writable.');
        }
        $saved = 0;
        foreach (array_keys(self::TYPES) as $type) {
            $file = $files[$type] ?? null;
            if (!$file || ($file['error'] ?? -1) !== UPLOAD_ERR_OK) continue;
            $mime = $this->mimeOf($file['tmp_name']);
            if ($mime === null || (int) $file['size'] > self::MAX_BYTES) continue;
            $name = 'b' . $bookingId . '_' . $type . '_' . bin2hex(random_bytes(12)) . '.' . self::MIMES[$mime];
            if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) continue;
            @chmod($dir . '/' . $name, 0640);
            $this->db->prepare(
                'INSERT INTO booking_documents (booking_id, doc_type, file_path, original_name, mime_type, file_size)
                 VALUES (:b, :t, :p, :o, :m, :s)'
            )->execute([
                ':b' => $bookingId, ':t' => $type, ':p' => 'private://booking-documents/' . $name,
                ':o' => mb_substr(basename((string) $file['name']), 0, 190), ':m' => $mime, ':s' => (int) $file['size'],
            ]);
            $saved++;
        }
        return $saved;
    }

    public function forBooking(int $bookingId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM booking_documents WHERE booking_id = :b ORDER BY doc_type, created_at DESC');
        $stmt->execute([':b' => $bookingId]);
        return $stmt->fetchAll();
    }

    /** @return array<string,bool> which document types this booking already has */
    public function typesFor(int $bookingId): array
    {
        $have = array_fill_keys(array_keys(self::TYPES), false);
        foreach ($this->forBooking($bookingId) as $doc) $have[$doc['doc_type']] = true;
        return $have;
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM booking_documents WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->fetch() ?: null;
    }

    /** Absolute path of a stored document, or null if it is missing or unsafe. */
    public function pathFor(array $doc): ?string
    {
        $prefix = 'private://booking-documents/';
        $stored = (string) $doc['file_path'];
        if (!str_starts_with($stored, $prefix)) return null;
        $name = substr($stored, strlen($prefix));
        if ($name === '' || $name !== basename($name)) return null;
        $path = self::dir() . '/' . $name;
        return is_file($path) ? $path : null;
    }

    public function delete(int $id): void
    {
        if ($doc = $this->find($id)) {
            if ($path = $this->pathFor($doc)) @unlink($path);
            $this->db->prepare('DELETE FROM booking_documents WHERE id = :id')->execute([':id' => $id]);
        }
    }

    /** Removes files whose booking no longer exists (after a data purge). */
    public function removeOrphanFiles(): int
    {
        $dir = self::dir();
        if (!is_dir($dir)) return 0;
        $known = array_flip(array_map(
            static fn($p) => substr((string) $p, strlen('private://booking-documents/')),
            $this->db->query('SELECT file_path FROM booking_documents')->fetchAll(PDO::FETCH_COLUMN)
        ));
        $removed = 0;
        foreach (glob($dir . '/*') ?: [] as $file) {
            if (is_file($file) && !isset($known[basename($file)]) && @unlink($file)) $removed++;
        }
        return $removed;
    }

    private function mimeOf(string $tmpPath): ?string
    {
        if (!function_exists('finfo_open')) return null;
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? (string) finfo_file($finfo, $tmpPath) : '';
        if ($finfo) finfo_close($finfo);
        return isset(self::MIMES[$mime]) ? $mime : null;
    }
}
