<?php
declare(strict_types=1);

final class CalmRules {
	public const ATTRIBUTE = 'calm_rules';

	public const FIELDS = [
		'title' => ['contains'],
		'tag' => ['is'],
		'author' => ['is'],
		'words' => ['lt', 'gt'],
	];

	public static function of(FreshRSS_Feed $feed): array {
		$rules = [];
		foreach ($feed->attributeArray(self::ATTRIBUTE) ?? [] as $raw) {
			$rule = self::normalize($raw);
			if ($rule !== null) {
				$rules[] = $rule;
			}
		}
		return $rules;
	}

	public static function normalize(mixed $raw): ?array {
		if (!is_array($raw)) {
			return null;
		}
		$field = $raw['field'] ?? '';
		$op = $raw['op'] ?? '';
		$value = $raw['value'] ?? '';
		if (!is_string($field) || !is_string($op) || !in_array($op, self::FIELDS[$field] ?? [], true)) {
			return null;
		}
		if ($field === 'words') {
			$number = is_numeric($value) ? (int)$value : 0;
			return $number > 0 ? ['field' => $field, 'op' => $op, 'value' => $number] : null;
		}
		$text = is_scalar($value) ? mb_substr(trim((string)$value), 0, 200) : '';
		if ($field === 'tag') {
			$text = ltrim($text, '#');
		}
		return $text === '' ? null : ['field' => $field, 'op' => $op, 'value' => $text];
	}

	public static function describe(array $rule): string {
		return match ($rule['field'] . ':' . $rule['op']) {
			'title:contains' => 'title contains “' . $rule['value'] . '”',
			'tag:is' => 'tag is ' . $rule['value'],
			'author:is' => 'author is ' . $rule['value'],
			'words:lt' => 'shorter than ' . $rule['value'] . ' words',
			'words:gt' => 'longer than ' . $rule['value'] . ' words',
			default => '',
		};
	}

	public static function reasons(array $rules, array $post): array {
		$reasons = [];
		foreach ($rules as $index => $rule) {
			$text = self::reason($rule, $post);
			if ($text !== null) {
				$reasons[] = ['rule' => $index, 'text' => $text];
			}
		}
		return $reasons;
	}

	private static function reason(array $rule, array $post): ?string {
		$value = $rule['value'];
		switch ($rule['field']) {
			case 'title':
				return self::contains($post['plainTitle'], (string)$value) ? '“' . $value . '” ∈ title' : null;
			case 'tag':
				foreach ($post['tags'] as $tag) {
					if (mb_strtolower($tag) === mb_strtolower((string)$value)) {
						return $tag . ' ∈ tags';
					}
				}
				return null;
			case 'author':
				foreach ($post['authors'] as $author) {
					if (self::contains($author, (string)$value)) {
						return 'author = ' . $author;
					}
				}
				return null;
			case 'words':
				$words = $post['words'];
				if ($words === null) {
					return null;
				}
				if ($rule['op'] === 'lt' && $words < $value) {
					return 'words = ' . $words . ' < ' . $value;
				}
				if ($rule['op'] === 'gt' && $words > $value) {
					return 'words = ' . $words . ' > ' . $value;
				}
				return null;
		}
		return null;
	}

	private static function contains(string $haystack, string $needle): bool {
		return $needle !== '' && mb_stripos($haystack, $needle) !== false;
	}
}
