(function () {
	'use strict';

	const BLOCKS = 'p, li, h1, h2, h3, h4, h5, h6, pre, blockquote, figure, img, tr, dt, dd, hr';
	const DONE = 1000;
	const NEARLY_DONE = 970;
	const TOP_ZONE = 150;
	const PILL_HTML = '<span>Picked up where you left off, <b></b>.</span><button type="button">Start from the top</button>';

	const settings = () => (window.context && window.context.extensions && window.context.extensions.calm) || {};
	const clamp = (value, low, high) => Math.min(high, Math.max(low, value));

	function send(url, data, beacon) {
		const body = new URLSearchParams(Object.assign({ _csrf: window.context.csrf }, data));
		if (beacon && navigator.sendBeacon) {
			navigator.sendBeacon(url, body);
			return Promise.resolve(null);
		}
		return fetch(url, { method: 'POST', credentials: 'same-origin', body });
	}

	function createTracker({ root, id, url, topOffset, saved, onChange }) {
		let last = saved ? saved.progress : 0;
		let quietUntil = 0;
		let timer = 0;
		let userMoved = false;

		function measure() {
			const rect = root.getBoundingClientRect();
			if (rect.height === 0) {
				return null;
			}
			const top = topOffset();
			const scrolled = top - rect.top;
			if (scrolled < TOP_ZONE) {
				return { block: 0, total: 0, offset: 0, progress: 0 };
			}
			const range = rect.height - (window.innerHeight - top);
			const progress = range <= 0 ? DONE : clamp(Math.round(scrolled / range * DONE), 1, DONE);
			const list = root.querySelectorAll(BLOCKS);
			let block = 0;
			let offset = 0;
			for (let i = 0; i < list.length; i++) {
				const r = list[i].getBoundingClientRect();
				if (r.height > 0 && r.bottom > top + 1) {
					block = i;
					offset = clamp(Math.round((top - r.top) / r.height * 1000), 0, 1000);
					break;
				}
			}
			return { block, total: list.length, offset, progress: progress >= NEARLY_DONE ? DONE : progress };
		}

		function save(beacon) {
			if (Date.now() < quietUntil) {
				return;
			}
			const now = measure();
			if (!now || now.progress === last) {
				return;
			}
			last = now.progress;
			if (onChange) {
				onChange(now);
			}
			send(url, Object.assign({ id }, now), beacon);
		}

		function place(position) {
			const top = topOffset();
			const list = root.querySelectorAll(BLOCKS);
			const anchor = list.length === position.total ? list[position.block] : null;
			const anchorRect = anchor ? anchor.getBoundingClientRect() : null;
			let y;
			if (anchorRect && anchorRect.height > 0) {
				y = anchorRect.top + anchorRect.height * position.offset / 1000;
			} else {
				const rect = root.getBoundingClientRect();
				y = rect.top + Math.max(0, rect.height - (window.innerHeight - top)) * position.progress / DONE;
			}
			window.scrollBy(0, y - top);
		}

		return {
			schedule() {
				clearTimeout(timer);
				timer = setTimeout(save, 700);
			},
			flush() {
				clearTimeout(timer);
				save(true);
			},
			restore(position) {
				userMoved = false;
				quietUntil = Date.now() + 1500;
				place(position);
				[250, 700, 1400].forEach(delay => setTimeout(() => {
					if (!userMoved) {
						place(position);
					}
				}, delay));
			},
			touch() {
				userMoved = true;
			},
			forget() {
				clearTimeout(timer);
				quietUntil = 0;
				last = 0;
				const cleared = { block: 0, total: 0, offset: 0, progress: 0 };
				if (onChange) {
					onChange(cleared);
				}
				send(url, Object.assign({ id }, cleared));
			},
		};
	}

	function watch(getTracker) {
		window.addEventListener('scroll', () => {
			const tracker = getTracker();
			if (tracker) {
				tracker.schedule();
			}
		}, { passive: true });
		['wheel', 'touchmove', 'keydown', 'mousedown'].forEach(type => window.addEventListener(type, () => {
			const tracker = getTracker();
			if (tracker) {
				tracker.touch();
			}
		}, { passive: true, capture: true }));
		const flush = () => {
			const tracker = getTracker();
			if (tracker) {
				tracker.flush();
			}
		};
		window.addEventListener('pagehide', flush);
		document.addEventListener('visibilitychange', () => {
			if (document.visibilityState === 'hidden') {
				flush();
			}
		});
	}

	function showPill(pill, position, restart) {
		pill.querySelector('b').textContent = Math.round(position.progress / 10) + '% in';
		pill.hidden = false;
		const hide = () => {
			pill.hidden = true;
		};
		const timer = setTimeout(hide, 8000);
		pill.querySelector('button').onclick = () => {
			clearTimeout(timer);
			hide();
			restart();
		};
	}

	function quietStockShortcuts(onKey) {
		window.addEventListener('keydown', ev => {
			if (document.fullscreenElement || ev.ctrlKey || ev.metaKey || ev.altKey) {
				return;
			}
			if (ev.target.closest && ev.target.closest('input, select, textarea, [contenteditable]')) {
				return;
			}
			ev.stopPropagation();
			if (onKey) {
				onKey(ev);
			}
		}, true);
	}

	function initReader(main) {
		const root = main.querySelector('.text');
		const saved = JSON.parse(main.dataset.position || 'null');
		const tracker = createTracker({
			root,
			id: main.dataset.entry,
			url: main.dataset.positionUrl,
			topOffset: () => 0,
			saved,
		});
		watch(() => tracker);
		quietStockShortcuts();

		const bar = main.querySelector('.calm-progressbar span');
		const paint = () => {
			const range = document.documentElement.scrollHeight - window.innerHeight;
			bar.style.width = (range <= 0 ? 100 : clamp(window.scrollY / range * 100, 0, 100)) + '%';
		};
		window.addEventListener('scroll', paint, { passive: true });
		paint();

		if (saved) {
			tracker.restore(saved);
			showPill(main.querySelector('.calm-pill'), saved, () => {
				window.scrollTo(0, 0);
				tracker.forget();
			});
		}

		root.querySelectorAll('a[href]').forEach(a => {
			if (!a.getAttribute('href').startsWith('#')) {
				a.target = '_blank';
				a.rel = 'noreferrer';
			}
		});

		main.querySelectorAll('a.calm-back').forEach(a => a.addEventListener('click', () => {
			sessionStorage.setItem('calm-restore', '1');
		}));

		const toggle = (button, url, param, valueWhenOn) => button.addEventListener('click', () => {
			const on = !button.classList.contains('is-on');
			button.classList.toggle('is-on', on);
			button.setAttribute('aria-pressed', String(on));
			send(url + '&' + param + '=' + (on ? valueWhenOn : 1 - valueWhenOn), {});
		});
		toggle(main.querySelector('.calm-star'), main.dataset.bookmarkUrl, 'is_favorite', 1);
		toggle(main.querySelector('.calm-unread'), main.dataset.readUrl, 'is_read', 0);
	}

	function initScrollMemory(kind) {
		const key = 'calm-scroll:' + kind;
		const navigation = performance.getEntriesByType('navigation')[0];
		const returning = (navigation && (navigation.type === 'back_forward' || navigation.type === 'reload'))
			|| sessionStorage.getItem('calm-restore') === '1';
		sessionStorage.removeItem('calm-restore');
		const saved = Number(sessionStorage.getItem(key));
		if (returning && saved > 0) {
			window.scrollTo(0, saved);
			setTimeout(() => window.scrollTo(0, saved), 150);
		}
		window.addEventListener('pagehide', () => sessionStorage.setItem(key, String(window.scrollY)));
	}

	function initFind(main) {
		const input = document.getElementById('calm-find');
		if (!input) {
			return null;
		}
		const feeds = Array.from(main.querySelectorAll('.calm-feed[data-name]'));
		const apply = () => {
			const query = input.value.trim().toLowerCase();
			let visible = 0;
			feeds.forEach(feed => {
				const match = query === '' || feed.dataset.name.includes(query);
				feed.hidden = !match;
				visible += match ? 1 : 0;
			});
			main.querySelectorAll('.calm-section').forEach(section => {
				if (section.querySelector('.calm-feed[data-name]') === null) {
					section.hidden = query !== '';
					return;
				}
				const any = section.querySelector('.calm-feed[data-name]:not([hidden])') !== null;
				section.hidden = !any || (query === '' && section.hasAttribute('data-only-when-finding'));
			});
			main.querySelectorAll('.calm-footnote').forEach(note => {
				note.hidden = query !== '';
			});
			main.querySelector('.calm-nomatch').hidden = query === '' || visible > 0;
		};
		input.addEventListener('input', apply);
		input.addEventListener('keydown', ev => {
			if (ev.key === 'Escape') {
				input.value = '';
				apply();
				input.blur();
			} else if (ev.key === 'Enter') {
				const matches = feeds.filter(feed => !feed.hidden);
				const link = matches.length === 1 ? matches[0].querySelector('a[href]') : null;
				if (link) {
					location.href = link.href;
				}
			}
		});
		return input;
	}

	function initLevels(main) {
		const refreshCounts = () => main.querySelectorAll('.calm-column').forEach(column => {
			column.querySelector('.calm-count').textContent = column.querySelectorAll('.calm-feed').length;
		});
		const moveRow = (row, level) => {
			const list = main.querySelector('.calm-column[data-level="' + level + '"] .calm-names');
			const after = Array.from(list.children).find(other => other.dataset.name > row.dataset.name);
			list.insertBefore(row, after || null);
			refreshCounts();
		};

		main.addEventListener('change', ev => {
			const select = ev.target.closest('select.calm-level');
			if (!select) {
				return;
			}
			send(main.dataset.levelUrl, { id: select.dataset.feed, level: select.value })
				.then(response => response.json())
				.then(result => {
					if (!result.ok) {
						return;
					}
					if (main.classList.contains('calm-home')) {
						location.reload();
					} else if (main.classList.contains('calm-levels')) {
						moveRow(select.closest('.calm-feed'), select.value);
					}
				});
		});

		let dragged = null;
		main.addEventListener('dragstart', ev => {
			dragged = ev.target.closest('.calm-column .calm-feed');
			if (!dragged) {
				return;
			}
			dragged.classList.add('is-dragging');
			ev.dataTransfer.effectAllowed = 'move';
			ev.dataTransfer.setData('text/plain', dragged.dataset.feed);
		});
		main.addEventListener('dragend', () => {
			if (dragged) {
				dragged.classList.remove('is-dragging');
			}
			dragged = null;
			main.querySelectorAll('.calm-column.is-over').forEach(column => column.classList.remove('is-over'));
		});
		main.querySelectorAll('.calm-column').forEach(column => {
			column.addEventListener('dragover', ev => {
				if (dragged) {
					ev.preventDefault();
					column.classList.add('is-over');
				}
			});
			column.addEventListener('dragleave', ev => {
				if (!column.contains(ev.relatedTarget)) {
					column.classList.remove('is-over');
				}
			});
			column.addEventListener('drop', ev => {
				if (!dragged) {
					return;
				}
				ev.preventDefault();
				const select = dragged.querySelector('select.calm-level');
				if (select.value !== column.dataset.level) {
					select.value = column.dataset.level;
					select.dispatchEvent(new Event('change', { bubbles: true }));
				}
			});
		});
	}

	function initDismiss(main) {
		main.addEventListener('click', ev => {
			const button = ev.target.closest('.calm-dismiss');
			if (!button) {
				return;
			}
			send(main.dataset.positionUrl, { id: button.dataset.entry, block: 0, total: 0, offset: 0, progress: 0 });
			const section = button.closest('.calm-section');
			button.closest('.calm-post').remove();
			if (section.querySelector('.calm-post') === null) {
				section.remove();
			}
		});
	}

	function initRulePreview(main) {
		const form = main.querySelector('.calm-addrule');
		if (!form) {
			return;
		}
		const kind = form.querySelector('select[name="kind"]');
		const value = form.querySelector('input[name="value"]');
		const out = form.querySelector('.calm-preview');
		const posts = Array.from(main.querySelectorAll('#calm-shown .calm-post'));
		const placeholders = { title: 'Open Thread', tag: 'a tag', author: 'a name', words: '1000' };

		const matches = (post, field, op, needle) => {
			if (field === 'title') {
				return post.dataset.title.includes(needle);
			}
			if (field === 'tag') {
				return post.dataset.tags.split('\n').includes(needle.replace(/^#/, ''));
			}
			if (field === 'author') {
				return post.dataset.authors.split('\n').some(author => author.includes(needle));
			}
			const words = Number(post.dataset.words);
			const limit = Number(needle);
			if (post.dataset.words === '' || !(limit > 0)) {
				return false;
			}
			return op === 'lt' ? words < limit : words > limit;
		};

		const apply = () => {
			const [field, op] = kind.value.split(':');
			const needle = value.value.trim().toLowerCase();
			value.inputMode = field === 'words' ? 'numeric' : 'text';
			value.placeholder = placeholders[field];
			if (field === 'tag') {
				value.setAttribute('list', 'calm-tags');
			} else {
				value.removeAttribute('list');
			}
			let hidden = 0;
			posts.forEach(post => {
				const hit = needle !== '' && matches(post, field, op, needle);
				post.classList.toggle('would-hide', hit);
				hidden += hit ? 1 : 0;
			});
			out.textContent = needle === '' ? '' : 'Would hide ' + hidden + ' of the ' + posts.length + ' posts shown here.';
		};
		kind.addEventListener('change', apply);
		value.addEventListener('input', apply);
		apply();
	}

	function initLists(main) {
		const kind = main.classList.contains('calm-home') ? 'home'
			: main.classList.contains('calm-levels') ? 'levels' : 'feed:' + main.dataset.feed;
		initScrollMemory(kind);
		const find = initFind(main);
		quietStockShortcuts(ev => {
			if (ev.key === '/' && find) {
				ev.preventDefault();
				find.focus();
			}
		});
		initLevels(main);
		initDismiss(main);
		initRulePreview(main);
	}

	function initStock() {
		const config = settings();
		if (config.hideCounts) {
			document.documentElement.classList.add('calm-nocounts');
		}
		const view = window.context.current_view;
		if (!config.resumeStock || (view !== 'normal' && view !== 'reader') || !document.getElementById('stream')) {
			return;
		}
		const positions = config.positions || {};
		const pill = document.createElement('div');
		pill.className = 'calm-pill';
		pill.hidden = true;
		pill.innerHTML = PILL_HTML;
		document.body.appendChild(pill);

		let tracker = null;
		let tracked = null;
		const topOffset = () => {
			const nav = document.querySelector('.nav_menu');
			const position = nav ? getComputedStyle(nav).position : '';
			return position === 'fixed' || position === 'sticky' ? nav.offsetHeight : 0;
		};
		const active = () => tracked && tracked.classList.contains('active') && tracked.isConnected ? tracker : null;

		const attach = flux => {
			const root = flux.querySelector('.flux_content .text');
			if (!root) {
				return;
			}
			const id = flux.id.replace('flux_', '');
			const saved = positions[id] || null;
			tracked = flux;
			tracker = createTracker({
				root,
				id,
				url: config.positionUrl,
				topOffset,
				saved,
				onChange: position => {
					if (position.progress > 0 && position.progress < NEARLY_DONE) {
						positions[id] = position;
					} else {
						delete positions[id];
					}
				},
			});
			pill.hidden = true;
			if (saved) {
				const current = tracker;
				current.restore(saved);
				showPill(pill, saved, () => {
					flux.scrollIntoView({ block: 'start' });
					window.scrollBy(0, -topOffset());
					current.forget();
				});
			}
		};

		document.addEventListener('freshrss:openArticle', ev => {
			const flux = ev.target.closest ? ev.target.closest('.flux') : null;
			if (flux) {
				setTimeout(() => attach(flux), 0);
			}
		});
		watch(active);
	}

	function initFullscreen() {
		if (settings().fullscreenKeys === false) {
			return;
		}
		const handBack = () => {
			const element = document.fullscreenElement;
			if (element && element.tagName === 'IFRAME') {
				element.focus();
			}
		};
		document.addEventListener('fullscreenchange', () => setTimeout(handBack, 0));
		window.addEventListener('keydown', ev => {
			if (!document.fullscreenElement || ev.key === 'Escape') {
				return;
			}
			ev.stopImmediatePropagation();
			if ((ev.key === 'f' || ev.key === 'F') && !ev.ctrlKey && !ev.metaKey && !ev.altKey) {
				ev.preventDefault();
				document.exitFullscreen();
				return;
			}
			handBack();
		}, true);
	}

	function boot() {
		initFullscreen();
		const main = document.getElementById('calm');
		if (!main) {
			initStock();
		} else if (main.classList.contains('calm-read')) {
			initReader(main);
		} else {
			initLists(main);
		}
	}

	function start() {
		const whenParsed = () => {
			if (document.readyState === 'loading') {
				document.addEventListener('DOMContentLoaded', () => setTimeout(boot, 0), { once: true });
			} else {
				setTimeout(boot, 0);
			}
		};
		if (window.context && window.context.extensions) {
			whenParsed();
		} else {
			document.addEventListener('freshrss:globalContextLoaded', whenParsed, { once: true });
		}
	}

	start();
}());
