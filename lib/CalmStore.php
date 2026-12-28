<?php
declare(strict_types=1);

final class CalmStore extends Minz_ModelPdo {
	public const DONE = 1000;
	private const NEARLY_DONE = 970;
	private const POST_COLUMNS = 'e.id, e.id_feed, e.title, e.author, e.date, e.is_read, e.is_favorite, e.tags';

	public function createSchema(): bool {
		$sql = <<<'SQL'
			CREATE TABLE IF NOT EXISTS `_calm_entry` (
				`id_entry` BIGINT NOT NULL,
				`words` INT,
				`pos_block` INT,
				`pos_total` INT,
				`pos_offset` INT,
				`progress` INT,
				`updated` BIGINT,
				PRIMARY KEY (`id_entry`)
			)
			SQL;
		return $this->pdo->exec($sql) !== false;
	}

	public function latestPerFeed(int $perFeed): array {
		$columns = self::POST_COLUMNS;
		$perFeed = max(1, $perFeed);
		$sql = <<<SQL
			SELECT {$columns}, c.words, c.progress
			FROM (
				SELECT id, id_feed, title, author, date, is_read, is_favorite, tags,
					ROW_NUMBER() OVER (PARTITION BY id_feed ORDER BY date DESC, id DESC) AS rn
				FROM `_entry`
			) e
			LEFT JOIN `_calm_entry` c ON c.id_entry = e.id
			WHERE e.rn <= {$perFeed}
			ORDER BY e.id_feed, e.rn
			SQL;
		$byFeed = [];
		foreach ($this->fetchAssoc($sql) ?? [] as $row) {
			$post = self::toPost($row);
			$byFeed[$post['feed']][] = $post;
		}
		return $byFeed;
	}

	public function feedPosts(int $feedId, int $limit, int $offset = 0): array {
		$columns = self::POST_COLUMNS;
		$limit = max(1, $limit);
		$offset = max(0, $offset);
		$sql = <<<SQL
			SELECT {$columns}, c.words, c.progress
			FROM `_entry` e
			LEFT JOIN `_calm_entry` c ON c.id_entry = e.id
			WHERE e.id_feed = :feed
			ORDER BY e.date DESC, e.id DESC
			LIMIT {$limit} OFFSET {$offset}
			SQL;
		return array_map([self::class, 'toPost'], $this->fetchAssoc($sql, [':feed' => $feedId]) ?? []);
	}

	public function lastPublished(): array {
		$latest = [];
		foreach ($this->fetchAssoc('SELECT id_feed, MAX(date) AS latest FROM `_entry` GROUP BY id_feed') ?? [] as $row) {
			$latest[(int)$row['id_feed']] = min((int)$row['latest'], time());
		}
		return $latest;
	}

	public function countFeedPosts(int $feedId): int {
		return $this->fetchInt('SELECT COUNT(*) FROM `_entry` WHERE id_feed = :feed', [':feed' => $feedId]) ?? 0;
	}

	public function fillWords(array $posts): array {
		$missing = [];
		foreach ($posts as $post) {
			if ($post['words'] === null) {
				$missing[] = $post['id'];
			}
		}
		if ($missing === []) {
			return $posts;
		}
		$counted = [];
		foreach (FreshRSS_Factory::createEntryDao()->listByIds($missing) as $entry) {
			$counted[$entry->id()] = self::countWords($entry->content(false));
		}
		$this->pdo->beginTransaction();
		foreach ($counted as $id => $words) {
			$this->touch((string)$id);
			$stm = $this->pdo->prepare('UPDATE `_calm_entry` SET words = :words WHERE id_entry = :id');
			if ($stm !== false) {
				$stm->execute([':words' => $words, ':id' => $id]);
			}
		}
		$this->pdo->commit();
		foreach ($posts as $i => $post) {
			if ($post['words'] === null && isset($counted[$post['id']])) {
				$posts[$i]['words'] = $counted[$post['id']];
			}
		}
		return $posts;
	}

	public function savePosition(string $id, int $block, int $total, int $offset, int $progress): bool {
		if (!$this->touch($id)) {
			return false;
		}
		$sql = <<<'SQL'
			UPDATE `_calm_entry`
			SET pos_block = :block, pos_total = :total, pos_offset = :offset, progress = :progress, updated = :updated
			WHERE id_entry = :id
			SQL;
		$stm = $this->pdo->prepare($sql);
		return $stm !== false && $stm->execute([
			':block' => max(0, $block),
			':total' => max(0, $total),
			':offset' => max(0, min(1000, $offset)),
			':progress' => max(0, min(self::DONE, $progress)),
			':updated' => time(),
			':id' => $id,
		]);
	}

	public function position(string $id): ?array {
		$sql = 'SELECT pos_block, pos_total, pos_offset, progress FROM `_calm_entry` WHERE id_entry = :id';
		$row = ($this->fetchAssoc($sql, [':id' => $id]) ?? [])[0] ?? null;
		return self::resumable($row) ? self::toPosition($row) : null;
	}

	public function inProgress(int $limit = 200): array {
		$limit = max(1, $limit);
		$nearlyDone = self::NEARLY_DONE;
		$sql = <<<SQL
			SELECT c.id_entry, c.pos_block, c.pos_total, c.pos_offset, c.progress, c.updated, e.title, e.id_feed
			FROM `_calm_entry` c
			INNER JOIN `_entry` e ON e.id = c.id_entry
			WHERE c.progress > 0 AND c.progress < {$nearlyDone}
			ORDER BY c.updated DESC
			LIMIT {$limit}
			SQL;
		$items = [];
		foreach ($this->fetchAssoc($sql) ?? [] as $row) {
			$items[] = [
				'id' => (string)$row['id_entry'],
				'feed' => (int)$row['id_feed'],
				'title' => (string)$row['title'],
				'updated' => (int)$row['updated'],
				'position' => self::toPosition($row),
			];
		}
		return $items;
	}

	public function prune(): void {
		$this->pdo->exec('DELETE FROM `_calm_entry` WHERE id_entry NOT IN (SELECT id FROM `_entry`)');
	}

	public static function countWords(string $html): int {
		$text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$words = preg_match_all('/[\p{L}\p{N}]+(?:[\'’\-][\p{L}\p{N}]+)*/u', $text) ?: 0;
		$ideographs = preg_match_all('/[\p{Han}\p{Hiragana}\p{Katakana}]/u', $text) ?: 0;
		return (int)($words + $ideographs / 2);
	}

	private function touch(string $id): bool {
		$sql = FreshRSS_Factory::createEntryDao()::sqlIgnoreConflict('INSERT INTO `_calm_entry` (id_entry) VALUES (:id)');
		$stm = $this->pdo->prepare($sql);
		return $stm !== false && $stm->execute([':id' => $id]);
	}

	private static function resumable(?array $row): bool {
		$progress = (int)($row['progress'] ?? 0);
		return $progress > 0 && $progress < self::NEARLY_DONE;
	}

	private static function toPosition(array $row): array {
		return [
			'block' => (int)$row['pos_block'],
			'total' => (int)$row['pos_total'],
			'offset' => (int)$row['pos_offset'],
			'progress' => (int)$row['progress'],
		];
	}

	private static function toPost(array $row): array {
		$title = (string)$row['title'];
		$progress = $row['progress'] === null ? 0 : (int)$row['progress'];
		return [
			'id' => (string)$row['id'],
			'feed' => (int)$row['id_feed'],
			'title' => $title,
			'plainTitle' => html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
			'authors' => self::split((string)$row['author'], '/\s*;\s*/'),
			'tags' => self::split((string)$row['tags'], '/\s*[#,]\s*/'),
			'date' => min((int)$row['date'], time()),
			'read' => (bool)$row['is_read'],
			'favorite' => (bool)$row['is_favorite'],
			'words' => $row['words'] === null ? null : (int)$row['words'],
			'progress' => $progress > 0 && $progress < self::NEARLY_DONE ? $progress : 0,
		];
	}

	private static function split(string $value, string $pattern): array {
		$parts = preg_split($pattern, html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
		return array_values(array_filter(array_map('trim', $parts), static fn(string $part): bool => $part !== ''));
	}
}
