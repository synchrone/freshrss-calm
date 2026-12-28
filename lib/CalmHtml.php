<?php
declare(strict_types=1);

final class CalmHtml {
	public static function post(array $post, array $params = [], bool $matchable = false): string {
		$classes = 'calm-post' . ($post['read'] ? ' is-read' : '');
		$title = trim($post['title']) === '' ? '(untitled)' : $post['title'];
		$url = CalmFormat::url('read', ['id' => $post['id']] + $params);
		$data = '';
		if ($matchable) {
			$data = ' data-title="' . CalmFormat::text(mb_strtolower($post['plainTitle'])) . '"'
				. ' data-words="' . ($post['words'] ?? '') . '"'
				. ' data-tags="' . CalmFormat::text(mb_strtolower(implode("\n", $post['tags']))) . '"'
				. ' data-authors="' . CalmFormat::text(mb_strtolower(implode("\n", $post['authors']))) . '"';
		}

		$meta = '';
		if ($post['progress'] > 0) {
			$meta .= '<span class="calm-progress" title="You stopped here">' . CalmFormat::percent($post['progress']) . '</span>';
		}
		$minutes = CalmFormat::minutes($post['words']);
		if ($minutes !== '') {
			$meta .= '<span class="calm-min">' . $minutes . '</span>';
		}
		$meta .= self::age($post['date']);
		foreach ($post['reasons'] ?? [] as $reason) {
			$meta .= '<span class="calm-chip calm-reason">' . CalmFormat::text($reason['text']) . '</span>';
		}

		return '<li class="' . $classes . '"' . $data . '><a href="' . $url . '">' . $title . '</a>'
			. '<span class="calm-meta">' . $meta . '</span></li>';
	}

	public static function age(int $timestamp): string {
		$age = CalmFormat::age($timestamp);
		return $age === '' ? '' : '<span class="calm-age">[' . $age . ']</span>';
	}

	public static function favicon(FreshRSS_Feed $feed): string {
		return '<img class="calm-favicon" src="' . $feed->favicon() . '" alt="" loading="lazy" />';
	}

	public static function feedLink(FreshRSS_Feed $feed): string {
		return '<a href="' . CalmFormat::url('feed', ['id' => $feed->id()]) . '">' . $feed->name() . '</a>';
	}

	public static function trouble(FreshRSS_Feed $feed): string {
		return $feed->inError() ? '<span class="calm-trouble" title="The last fetch of this feed failed">⚠</span>' : '';
	}

	public static function levelSelect(FreshRSS_Feed $feed, string $current): string {
		$options = '';
		foreach (CalmLevels::LABELS as $level => $label) {
			$options .= '<option value="' . $level . '"' . ($level === $current ? ' selected' : '') . '>' . $label . '</option>';
		}
		return '<select class="calm-level" data-feed="' . $feed->id() . '" aria-label="Level for ' . $feed->name() . '">' . $options . '</select>';
	}

	public static function csrf(): string {
		return '<input type="hidden" name="_csrf" value="' . FreshRSS_Auth::csrfToken() . '" />';
	}
}
