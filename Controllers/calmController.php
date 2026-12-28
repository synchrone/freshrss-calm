<?php
declare(strict_types=1);

final class FreshExtension_calm_Controller extends FreshRSS_ActionController {
	private const CANDIDATE_MARGIN = 12;
	private const BATCH_POSTS = 10;
	private const PAGE_SIZE = 60;
	private const WEEK = 7 * 86400;

	private CalmExtension $extension;
	private CalmStore $store;

	public function __construct() {
		parent::__construct(CalmView::class);
	}

	#[\Override]
	public function firstAction(): void {
		$extension = Minz_ExtensionManager::findExtension('Calm');
		if (!FreshRSS_Auth::hasAccess() || !($extension instanceof CalmExtension)) {
			Minz_Error::error(403);
			return;
		}
		$this->extension = $extension;
		$this->store = $extension->store();
		$this->_csp([
			'default-src' => "'self'",
			'frame-src' => '*',
			'img-src' => '* data: blob:',
			'frame-ancestors' => FreshRSS_Context::systemConf()->attributeString('csp.frame-ancestors') ?? "'none'",
			'media-src' => '*',
		]);
	}

	public function indexAction(): void {
		$perFeed = $this->extension->postsPerFeed();
		$candidates = $this->store->latestPerFeed(max($perFeed, self::BATCH_POSTS) + self::CANDIDATE_MARGIN);
		$sections = array_fill_keys(CalmLevels::ALL, []);
		$now = time();

		foreach ($this->feeds() as $feed) {
			$level = CalmLevels::of($feed);
			$shown = $this->split($feed, $candidates[$feed->id()] ?? [])['shown'];
			$limit = $level === CalmLevels::BATCH ? self::BATCH_POSTS : $perFeed;
			$sections[$level][] = [
				'feed' => $feed,
				'level' => $level,
				'latest' => $shown[0]['date'] ?? 0,
				'recent' => count(array_filter($shown, static fn(array $post): bool => $post['date'] > $now - self::WEEK)),
				'posts' => $level === CalmLevels::FRONT || $level === CalmLevels::BATCH ? $this->store->fillWords(array_slice($shown, 0, $limit)) : [],
			];
		}

		usort($sections[CalmLevels::FRONT], static fn(array $a, array $b): int =>
			[$b['latest'], self::sortName($a['feed'])] <=> [$a['latest'], self::sortName($b['feed'])]);
		foreach ([CalmLevels::BATCH, CalmLevels::SHELF, CalmLevels::MUTED] as $level) {
			usort($sections[$level], static fn(array $a, array $b): int => self::sortName($a['feed']) <=> self::sortName($b['feed']));
		}

		$feeds = $this->feeds();
		$continue = [];
		foreach ($this->store->inProgress(6) as $item) {
			if (isset($feeds[$item['feed']])) {
				$continue[] = $item + ['feedName' => $feeds[$item['feed']]->name()];
			}
		}

		FreshRSS_View::prependTitle('Calm · ');
		$this->view->calm = ['sections' => $sections, 'continue' => $continue];
	}

	public function feedAction(): void {
		$feed = $this->feeds()[Minz_Request::paramInt('id')] ?? null;
		if ($feed === null) {
			Minz_Error::error(404);
			return;
		}
		if (Minz_Request::isPost()) {
			$this->saveRules($feed);
			Minz_Request::forward(['c' => 'calm', 'a' => 'feed', 'params' => ['id' => $feed->id()]], true);
			return;
		}

		$pages = max(1, Minz_Request::paramInt('pages'));
		$posts = $this->store->fillWords($this->store->feedPosts($feed->id(), $pages * self::PAGE_SIZE));
		$split = $this->split($feed, $posts);

		FreshRSS_View::prependTitle($feed->name() . ' · ');
		$this->view->calm = [
			'feed' => $feed,
			'level' => CalmLevels::of($feed),
			'rules' => CalmRules::of($feed),
			'shown' => $split['shown'],
			'filtered' => $split['filtered'],
			'loaded' => count($posts),
			'total' => $this->store->countFeedPosts($feed->id()),
			'pages' => $pages,
		];
	}

	public function levelsAction(): void {
		$latest = $this->store->lastPublished();
		$columns = array_fill_keys(CalmLevels::ALL, []);
		foreach ($this->feeds() as $feed) {
			$columns[CalmLevels::of($feed)][] = ['feed' => $feed, 'latest' => $latest[$feed->id()] ?? 0];
		}
		foreach ($columns as $level => $items) {
			usort($columns[$level], static fn(array $a, array $b): int => self::sortName($a['feed']) <=> self::sortName($b['feed']));
		}
		FreshRSS_View::prependTitle('Levels · ');
		$this->view->calm = ['columns' => $columns];
	}

	public function levelAction(): void {
		$feed = $this->feeds()[Minz_Request::paramInt('id')] ?? null;
		$level = Minz_Request::paramString('level');
		$ok = Minz_Request::isPost() && $feed !== null && in_array($level, CalmLevels::ALL, true)
			&& FreshRSS_Factory::createFeedDao()->updateFeedAttribute($feed, CalmLevels::ATTRIBUTE, $level);
		$this->json(['ok' => $ok]);
	}

	public function readAction(): void {
		$id = Minz_Request::paramString('id');
		$entry = ctype_digit($id) ? FreshRSS_Factory::createEntryDao()->searchById($id) : null;
		$feed = $entry === null ? null : ($this->feeds()[$entry->feedId()] ?? null);
		if ($entry === null || $feed === null) {
			Minz_Error::error(404);
			return;
		}
		if (!$entry->isRead()) {
			FreshRSS_Factory::createEntryDao()->markRead($entry->id(), true);
			$entry->_isRead(true);
		}
		$entry->_feed($feed);
		$words = CalmStore::countWords($entry->content(false));
		$displayed = Minz_ExtensionManager::callHook(Minz_HookType::EntryBeforeDisplay, $entry);

		FreshRSS_View::prependTitle(html_entity_decode($entry->title(), ENT_QUOTES | ENT_HTML5, 'UTF-8') . ' · ');
		$this->view->calm = [
			'entry' => $displayed instanceof FreshRSS_Entry ? $displayed : $entry,
			'feed' => $feed,
			'words' => $words,
			'position' => $this->store->position($entry->id()),
			'backToFeed' => Minz_Request::paramString('from') === 'feed',
		];
	}

	public function positionAction(): void {
		$id = Minz_Request::paramString('id');
		$ok = Minz_Request::isPost() && ctype_digit($id) && $this->store->savePosition(
			$id,
			Minz_Request::paramInt('block'),
			Minz_Request::paramInt('total'),
			Minz_Request::paramInt('offset'),
			Minz_Request::paramInt('progress')
		);
		$this->json(['ok' => $ok]);
	}

	private function feeds(): array {
		static $feeds = null;
		if ($feeds === null) {
			$feeds = [];
			foreach (FreshRSS_Context::categories() as $category) {
				foreach ($category->feeds() as $feed) {
					$feeds[$feed->id()] = $feed;
				}
			}
		}
		return $feeds;
	}

	private function split(FreshRSS_Feed $feed, array $posts): array {
		$rules = CalmRules::of($feed);
		foreach ($rules as $rule) {
			if ($rule['field'] === 'words') {
				$posts = $this->store->fillWords($posts);
				break;
			}
		}
		$shown = [];
		$filtered = [];
		foreach ($posts as $post) {
			$reasons = CalmRules::reasons($rules, $post);
			if ($reasons === []) {
				$shown[] = $post;
			} else {
				$filtered[] = $post + ['reasons' => $reasons];
			}
		}
		return ['shown' => $shown, 'filtered' => $filtered];
	}

	private function saveRules(FreshRSS_Feed $feed): void {
		$rules = CalmRules::of($feed);
		if (Minz_Request::paramString('do') === 'remove') {
			unset($rules[Minz_Request::paramInt('rule')]);
		} else {
			[$field, $op] = array_pad(explode(':', Minz_Request::paramString('kind'), 2), 2, '');
			$rule = CalmRules::normalize(['field' => $field, 'op' => $op, 'value' => Minz_Request::paramString('value', plaintext: true)]);
			if ($rule !== null && !in_array($rule, $rules, false)) {
				$rules[] = $rule;
			}
		}
		FreshRSS_Factory::createFeedDao()->updateFeedAttribute($feed, CalmRules::ATTRIBUTE, array_values($rules));
	}

	private function json(array $payload): void {
		$this->view->_layout(null);
		$this->view->_path('calm/json.phtml');
		$this->view->calm = $payload;
		header('Content-Type: application/json; charset=UTF-8');
	}

	private static function sortName(FreshRSS_Feed $feed): string {
		return mb_strtolower($feed->name(true));
	}
}
