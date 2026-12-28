# Calm for FreshRSS

A calmer front page for [FreshRSS](https://freshrss.org), built from the ideas in Dynomight's essay [Why people don't use RSS readers](https://dynomight.net/feed-readers/): show what is new without unread counts, without one endless list, and without losing your place.

![Front page](docs/front-page.jpg)

## What it does

- **Front page.** Every blog, most recently published first, with its last few posts underneath. Read posts fade but stay where they were, or switch on **Hide read** to drop them and tuck fully-read blogs into a short "Caught up" list.
- **Levels.** Each blog is Front row, Batch, Shelf or Muted. One screen shows them all, and you drag a blog to change how loudly it speaks. Demote instead of unsubscribing.
- **Filters you can see.** Each blog's page lists every post, including the hidden ones and the reason each was hidden. A new filter shows what it would hide before you save it.
- **Resume reading.** Posts open on a page with nothing to collapse. Leave halfway and you come back to the same paragraph. The same works in FreshRSS's normal view after an accidental collapse.
- **Fullscreen video.** While a video is fullscreen, `F` leaves fullscreen instead of starring the article.

![Filters on one blog](docs/filters.jpg)

## Install

Run this in FreshRSS's `extensions` directory:

```bash
mkdir -p xExtension-Calm && php -r 'readfile("https://github.com/synchrone/freshrss-calm/archive/refs/heads/main.tar.gz");' | tar -xz --strip-components=1 -C xExtension-Calm
```

It needs only `php` and `tar`, which every FreshRSS install has.

Then, in FreshRSS:

1. Open **Configuration → Extensions** and switch on **Calm**.
2. Open **Configuration → Reading** and set **Default view** to **Calm**. This step is optional: the 🌳 button in the toolbar opens Calm from the normal view.

To update, run the same command again.

| Setup | Where the `extensions` directory is |
|---|---|
| Cloudron | `/app/data/extensions`, from the app's Terminal in the Cloudron dashboard |
| Official Docker image | `/var/www/FreshRSS/extensions` |
| Manual install | `extensions/` inside the FreshRSS folder |

## Settings

**Configuration → Extensions → Calm** has four options: posts per blog on the front page, resume in the normal views, the fullscreen key fix, and hiding unread counts in the normal sidebar.

## Remove

Switch Calm off in **Configuration → Extensions** and delete the `xExtension-Calm` folder. Nothing in FreshRSS itself is changed by Calm. It leaves behind one table of reading positions (`calm_entry`, with your usual table prefix) and two attributes on feeds (`calm_level`, `calm_rules`).

## Compatibility

Built and tested on FreshRSS 1.31.1 with MySQL 8. The front page uses SQL window functions, so it needs MySQL 8, MariaDB 10.2, SQLite 3.25, PostgreSQL, or newer. Only MySQL has been tried.

## Develop

```bash
docker compose -f dev/compose.yml up
```

This starts a throwaway FreshRSS at http://localhost:8089 with login switched off and this folder mounted as the extension. To load some sample feeds:

```bash
docker compose -f dev/compose.yml exec -u www-data freshrss php cli/import-for-user.php --user admin --filename /dev-data/feeds.opml
docker compose -f dev/compose.yml exec -u www-data freshrss php cli/actualize-user.php --user admin
```
