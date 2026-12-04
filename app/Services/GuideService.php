<?php
declare(strict_types=1);

/**
 * Travel guides (blog).
 *
 * Guides are written in a small, safe formatting language instead of raw
 * HTML, so nothing an admin types can break the page or inject script:
 *
 *   ## Heading            ### Smaller heading
 *   - bullet item         1. numbered item
 *   **bold**              [link text](https://example.com or /fleet)
 *   > tip / callout       blank line = new paragraph
 */
final class GuideService
{
    public function __construct(private PDO $db) {}

    public static function make(): self
    {
        return new self(Database::connection());
    }

    // ----- Public --------------------------------------------------------

    public function published(int $limit = 50, int $offset = 0): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM guides WHERE status = 'published' AND published_at <= NOW()
             ORDER BY published_at DESC, id DESC LIMIT :limit OFFSET :offset"
        );
        $stmt->bindValue(':limit', max(1, min(100, $limit)), PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function findBySlug(string $slug): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM guides WHERE slug = :slug LIMIT 1');
        $stmt->execute([':slug' => $slug]);
        return $stmt->fetch() ?: null;
    }

    public static function isLive(array $guide): bool
    {
        return $guide['status'] === 'published' && !empty($guide['published_at']) && strtotime($guide['published_at']) <= time();
    }

    /** Cars linked to a guide, public ones only, in the order chosen. */
    public function relatedCars(array $guide): array
    {
        $ids = self::carIds($guide['related_car_ids'] ?? '');
        if (!$ids) return [];
        $in = implode(',', $ids);
        $rows = $this->db->query(
            "SELECT c.*, cat.name AS category_name FROM cars c LEFT JOIN car_categories cat ON cat.id = c.category_id
             WHERE c.id IN ($in) AND c.status NOT IN ('retired','draft')"
        )->fetchAll();
        usort($rows, static fn($a, $b) => array_search((int) $a['id'], $ids, true) <=> array_search((int) $b['id'], $ids, true));
        return $rows;
    }

    public function latestExcept(int $id, int $limit = 3): array
    {
        $stmt = $this->db->prepare(
            "SELECT id, title, slug, excerpt, cover_image, published_at FROM guides
             WHERE status = 'published' AND published_at <= NOW() AND id <> :id
             ORDER BY published_at DESC LIMIT :limit"
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** @return list<int> */
    public static function carIds(string $csv): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $csv)), static fn($id) => $id > 0)));
        return array_slice($ids, 0, 6);
    }

    /** Minutes to read at ~200 words a minute. */
    public static function readingMinutes(string $body): int
    {
        return max(1, (int) round(str_word_count(strip_tags($body)) / 200));
    }

    // ----- Formatting ----------------------------------------------------

    /** Converts the guide formatting language to safe HTML. */
    public static function render(string $body): string
    {
        $lines = preg_split('/\R/', str_replace("\t", '    ', $body)) ?: [];
        $html = [];
        $paragraph = [];
        $list = null; // 'ul' or 'ol'

        $flushParagraph = static function () use (&$paragraph, &$html): void {
            if ($paragraph) {
                $html[] = '<p>' . self::inline(implode(' ', $paragraph)) . '</p>';
                $paragraph = [];
            }
        };
        $closeList = static function () use (&$list, &$html): void {
            if ($list) {
                $html[] = "</$list>";
                $list = null;
            }
        };

        foreach ($lines as $raw) {
            $line = trim($raw);
            if ($line === '') {
                $flushParagraph();
                $closeList();
                continue;
            }
            if (preg_match('/^(#{2,3})\s+(.+)$/', $line, $m)) {
                $flushParagraph();
                $closeList();
                $tag = strlen($m[1]) === 2 ? 'h2' : 'h3';
                $html[] = "<$tag>" . self::inline($m[2]) . "</$tag>";
                continue;
            }
            if (preg_match('/^>\s?(.*)$/', $line, $m)) {
                $flushParagraph();
                $closeList();
                $html[] = '<aside class="guide-tip">' . self::inline($m[1]) . '</aside>';
                continue;
            }
            $isBullet = preg_match('/^[-*]\s+(.+)$/', $line, $mb);
            $isNumber = preg_match('/^\d+[.)]\s+(.+)$/', $line, $mn);
            if ($isBullet || $isNumber) {
                $flushParagraph();
                $type = $isBullet ? 'ul' : 'ol';
                if ($list !== $type) {
                    $closeList();
                    $html[] = "<$type>";
                    $list = $type;
                }
                $html[] = '<li>' . self::inline($isBullet ? $mb[1] : $mn[1]) . '</li>';
                continue;
            }
            $closeList();
            $paragraph[] = $line;
        }
        $flushParagraph();
        $closeList();
        return implode("\n", $html);
    }

    /** Escapes text, then allows **bold** and [links](url) with safe URLs only. */
    private static function inline(string $text): string
    {
        $text = e($text);
        $text = (string) preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $text);
        return (string) preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', static function (array $m): string {
            $url = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
            if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
                return '<a href="' . e(base_url(ltrim($url, '/'))) . '">' . $m[1] . '</a>';
            }
            if (preg_match('#^https?://#i', $url)) {
                $internal = str_starts_with($url, APP_URL);
                return '<a href="' . e($url) . '"' . ($internal ? '' : ' target="_blank" rel="noopener"') . '>' . $m[1] . '</a>';
            }
            if (preg_match('#^(mailto|tel):#i', $url)) {
                return '<a href="' . e($url) . '">' . $m[1] . '</a>';
            }
            return $m[1];
        }, $text);
    }

    // ----- Admin ---------------------------------------------------------

    public function all(): array
    {
        return $this->db->query('SELECT * FROM guides ORDER BY (status = \'draft\') DESC, COALESCE(published_at, created_at) DESC')->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM guides WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->fetch() ?: null;
    }

    /** Validates admin input; returns [cleanData, errors]. */
    public function clean(array $input, ?array $existing = null): array
    {
        $errors = [];
        $title = trim((string) ($input['title'] ?? ''));
        $slug = slugify(trim((string) ($input['slug'] ?? '')) ?: $title);
        $status = ($input['status'] ?? 'draft') === 'published' ? 'published' : 'draft';
        $publishedAt = trim((string) ($input['published_at'] ?? ''));
        $publishedAt = $publishedAt !== '' && strtotime($publishedAt) ? date('Y-m-d H:i:s', strtotime($publishedAt)) : null;
        if ($status === 'published' && $publishedAt === null) {
            $publishedAt = $existing['published_at'] ?? date('Y-m-d H:i:s');
        }
        $data = [
            'title' => mb_substr($title, 0, 190),
            'slug' => mb_substr($slug, 0, 190),
            'excerpt' => mb_substr(trim((string) ($input['excerpt'] ?? '')), 0, 300) ?: null,
            'body' => trim((string) ($input['body'] ?? '')),
            'meta_title' => mb_substr(trim((string) ($input['meta_title'] ?? '')), 0, 190) ?: null,
            'meta_description' => mb_substr(trim((string) ($input['meta_description'] ?? '')), 0, 300) ?: null,
            'related_car_ids' => implode(',', self::carIds(implode(',', (array) ($input['related_car_ids'] ?? [])))) ?: null,
            'status' => $status,
            'published_at' => $publishedAt,
        ];
        if ($data['title'] === '') $errors[] = 'Add a title.';
        if ($data['slug'] === '') $errors[] = 'Add a web address (slug).';
        if (mb_strlen(strip_tags($data['body'])) < 200 && $status === 'published') $errors[] = 'A published guide needs at least a few paragraphs (200+ characters).';
        $dupe = $this->db->prepare('SELECT id FROM guides WHERE slug = :slug AND id <> :id');
        $dupe->execute([':slug' => $data['slug'], ':id' => (int) ($existing['id'] ?? 0)]);
        if ($dupe->fetchColumn()) $errors[] = 'Another guide already uses the address /guides/' . $data['slug'] . '.';
        return [$data, $errors];
    }

    public function save(array $data, ?int $id = null): int
    {
        $fields = ['title', 'slug', 'excerpt', 'body', 'cover_image', 'meta_title', 'meta_description', 'related_car_ids', 'status', 'published_at'];
        $fields = array_values(array_filter($fields, static fn($f) => array_key_exists($f, $data)));
        $params = [];
        foreach ($fields as $f) $params[':' . $f] = $data[$f];
        if ($id) {
            $params[':id'] = $id;
            $this->db->prepare('UPDATE guides SET ' . implode(', ', array_map(static fn($f) => "$f = :$f", $fields)) . ' WHERE id = :id')->execute($params);
            return $id;
        }
        $this->db->prepare('INSERT INTO guides (' . implode(', ', $fields) . ') VALUES (:' . implode(', :', $fields) . ')')->execute($params);
        return (int) $this->db->lastInsertId();
    }

    public function delete(int $id): void
    {
        $this->db->prepare('DELETE FROM guides WHERE id = :id')->execute([':id' => $id]);
    }
}
