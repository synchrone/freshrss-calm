<?php
declare(strict_types=1);

final class CalmFormat {
	private const WORDS_PER_MINUTE = 230;

	public static function age(int $timestamp): string {
		if ($timestamp <= 0) {
			return '';
		}
		$seconds = max(0, time() - $timestamp);
		return match (true) {
			$seconds < 3600 => max(1, intdiv($seconds, 60)) . 'min',
			$seconds < 86400 => intdiv($seconds, 3600) . 'h',
			$seconds < 14 * 86400 => intdiv($seconds, 86400) . 'd',
			$seconds < 9 * 7 * 86400 => intdiv($seconds, 7 * 86400) . 'w',
			$seconds < 730 * 86400 => intdiv($seconds, 30 * 86400) . 'mo',
			default => intdiv($seconds, 365 * 86400) . 'y',
		};
	}

	public static function minutes(?int $words): string {
		if ($words === null || $words < 2 * self::WORDS_PER_MINUTE) {
			return '';
		}
		return (int)round($words / self::WORDS_PER_MINUTE) . ' min';
	}

	public static function percent(int $progress): string {
		return (int)round($progress / 10) . '%';
	}

	public static function url(string $action, array $params = []): string {
		return Minz_Url::display(['c' => 'calm', 'a' => $action, 'params' => $params]);
	}

	public static function text(string $value): string {
		return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
	}
}
