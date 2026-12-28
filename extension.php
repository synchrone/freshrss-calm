<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/CalmFormat.php';
require_once __DIR__ . '/lib/CalmHtml.php';
require_once __DIR__ . '/lib/CalmLevels.php';
require_once __DIR__ . '/lib/CalmRules.php';
require_once __DIR__ . '/lib/CalmStore.php';
require_once __DIR__ . '/lib/CalmView.php';

final class CalmExtension extends Minz_Extension {
	private const SCHEMA = 1;
	private const DEFAULT_POSTS_PER_FEED = 3;

	#[\Override]
	public function init(): void {
		parent::init();
		$this->registerController('calm');
		$this->registerViews();
		$this->registerHook(Minz_HookType::ViewModes, [$this, 'viewModes']);
		$this->registerHook(Minz_HookType::NavReadingModes, [$this, 'navReadingModes']);
		$this->registerHook(Minz_HookType::JsVars, [$this, 'jsVars']);
		$this->registerHook(Minz_HookType::FreshrssUserMaintenance, [$this, 'maintenance']);
		Minz_View::appendStyle($this->getFileUrl('calm.css'));
		Minz_View::appendScript($this->getFileUrl('calm.js'));
	}

	#[\Override]
	public function install() {
		return (new CalmStore())->createSchema() ? true : 'Calm could not create its table.';
	}

	#[\Override]
	public function handleConfigureAction(): void {
		if (!Minz_Request::isPost()) {
			return;
		}
		$this->setUserConfiguration([
			'schema' => $this->getUserConfigurationInt('schema') ?? 0,
			'posts_per_feed' => max(1, min(10, Minz_Request::paramInt('posts_per_feed') ?: self::DEFAULT_POSTS_PER_FEED)),
			'hide_counts' => Minz_Request::paramBoolean('hide_counts'),
			'hide_read' => $this->hideRead(),
			'resume_stock' => Minz_Request::paramBoolean('resume_stock'),
			'fullscreen_keys' => Minz_Request::paramBoolean('fullscreen_keys'),
		]);
	}

	public function store(): CalmStore {
		$store = new CalmStore();
		if (($this->getUserConfigurationInt('schema') ?? 0) < self::SCHEMA && $store->createSchema()) {
			$this->setUserConfigurationValue('schema', self::SCHEMA);
		}
		return $store;
	}

	public function postsPerFeed(): int {
		return $this->getUserConfigurationInt('posts_per_feed') ?? self::DEFAULT_POSTS_PER_FEED;
	}

	public function hideRead(): bool {
		return $this->getUserConfigurationBool('hide_read') ?? false;
	}

	public function setHideRead(bool $hide): void {
		$this->setUserConfigurationValue('hide_read', $hide);
	}

	public function hideCounts(): bool {
		return $this->getUserConfigurationBool('hide_counts') ?? false;
	}

	public function resumeInStockViews(): bool {
		return $this->getUserConfigurationBool('resume_stock') ?? true;
	}

	public function fullscreenKeys(): bool {
		return $this->getUserConfigurationBool('fullscreen_keys') ?? true;
	}

	public function viewModes(array $modes): array {
		$modes[] = new FreshRSS_ViewMode('calm', 'Calm', controller: 'calm', action: 'index');
		return $modes;
	}

	public function navReadingModes(array $modes): array {
		$mode = new FreshRSS_ReadingMode(
			'view-calm',
			'Calm front page',
			['c' => 'calm', 'a' => 'index', 'params' => []],
			Minz_Request::controllerName() === 'calm'
		);
		$modes[] = $mode->setName('🌳');
		return $modes;
	}

	public function jsVars(array $vars): array {
		$positions = [];
		if (FreshRSS_Auth::hasAccess() && $this->resumeInStockViews() && Minz_Request::controllerName() === 'index') {
			foreach ($this->store()->inProgress() as $item) {
				$positions[$item['id']] = $item['position'];
			}
		}
		$vars['calm'] = [
			'positions' => $positions,
			'positionUrl' => Minz_Url::display(['c' => 'calm', 'a' => 'position'], 'raw'),
			'hideCounts' => $this->hideCounts(),
			'resumeStock' => $this->resumeInStockViews(),
			'fullscreenKeys' => $this->fullscreenKeys(),
		];
		return $vars;
	}

	public function maintenance(): void {
		$this->store()->prune();
	}
}
