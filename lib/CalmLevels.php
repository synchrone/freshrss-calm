<?php
declare(strict_types=1);

final class CalmLevels {
	public const FRONT = 'front';
	public const BATCH = 'batch';
	public const SHELF = 'shelf';
	public const MUTED = 'muted';

	public const ALL = [self::FRONT, self::BATCH, self::SHELF, self::MUTED];

	public const LABELS = [
		self::FRONT => 'Front row',
		self::BATCH => 'Batch',
		self::SHELF => 'Shelf',
		self::MUTED => 'Muted',
	];

	public const HINTS = [
		self::FRONT => 'Latest posts on the front page, most recently published blog first.',
		self::BATCH => 'One quiet line per blog. Open it when you feel like catching up.',
		self::SHELF => 'Just the name and when it last published.',
		self::MUTED => 'Still fetched and searchable, never on the front page.',
	];

	public const ATTRIBUTE = 'calm_level';

	public static function of(FreshRSS_Feed $feed): string {
		$level = $feed->attributeString(self::ATTRIBUTE);
		if (in_array($level, self::ALL, true)) {
			return $level;
		}
		$priority = $feed->priority();
		if ($priority >= FreshRSS_Feed::PRIORITY_MAIN_STREAM) {
			return self::FRONT;
		}
		if ($priority >= FreshRSS_Feed::PRIORITY_CATEGORY) {
			return self::BATCH;
		}
		if ($priority >= FreshRSS_Feed::PRIORITY_FEED) {
			return self::SHELF;
		}
		return self::MUTED;
	}
}
