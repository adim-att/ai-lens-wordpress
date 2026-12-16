# How AI Lens works (for developers)

## File structure

```
ai-lens.php                              Plugin header, constants, loader
uninstall.php                            Removes everything on delete
includes/
  class-ai-lens.php                      Core: safety layer, safe mode, install/upgrade, cron
  class-ai-lens-bots.php                 Bot registry, referral sources, bot detection
  class-ai-lens-settings.php             Settings storage and sanitizing
  class-ai-lens-db.php                   Own statistics table and queries
  class-ai-lens-ip.php                   Published IP lists, CIDR matching (fake bots)
  class-ai-lens-robots-parser.php        RFC 9309 robots.txt parser
  class-ai-lens-scanner.php              Page scans, findings, blocker detective
  class-ai-lens-protection.php           robots.txt rules, 403 blocking, content hiding
  class-ai-lens-tracker.php              Counts bot visits and AI referrals
  class-ai-lens-quick-fixes.php          Meta description, Open Graph, schema.org
  class-ai-lens-label.php                AI content label
  class-ai-lens-ask.php                  "Ask an AI" (WordPress AI Client or provider APIs)
  class-ai-lens-site-scan.php            Batched whole-site scans
  class-ai-lens-report.php               Weekly email
  class-ai-lens-admin.php                Menu, Scan, Bot Access, Content Controls, meta box
  class-ai-lens-admin-pages.php          Site Scan, Activity, Settings, Tools
assets/admin.css, assets/admin.js        Admin-only styles and scripts
```

## Safety design

- **`AI_Lens::safely( $callback, $fallback )`** wraps every callback that runs on the public site. Any `Throwable` is caught, recorded in `ai_lens_last_error`, and the fallback value is returned, so the page renders as if AI Lens weren't there.
- **Safe mode** (`AI_LENS_SAFE_MODE` constant or the Tools button) skips registering all public-side hooks. Admin pages keep working.
- **Excluded requests:** admin, AJAX, cron, WP-CLI and `/robots.txt` are never blocked.
- **No output buffering** and no HTML rewriting. Content hiding uses the `render_block` filter and a shortcode.
- Pages whose output depends on the visitor set `DONOTCACHEPAGE`.
- AI Lens's own scan requests carry a secret header (`X-AI-Lens-Scan`, derived from the site's salts). Those requests aren't counted and aren't treated as fake bots.

## Bot detection

`AI_Lens_Bots::detect()` matches known User-Agent tokens case-insensitively. Search engine crawlers are never matched. Tokens marked `'ua' => false` (Google-Extended, Applebot-Extended) are robots.txt-only switches.

**Fake bot detection** (opt-in) downloads each company's published JSON list daily, extracts every IPv4/IPv6 prefix, and compares the visitor IP with `inet_pton` CIDR matching. Results:

- `verified`: the IP is on the company's list.
- `fake`: the bot claims a name with a published list, but the IP isn't on it.
- `unknown`: no list exists for that bot.

With the "another proxy" setting, the right-most `X-Forwarded-For` entry is used, because it is the one added by the site's own proxy.

## Database

One table, `{prefix}ai_lens_stats`:

| Column | Type | Notes |
| --- | --- | --- |
| id | bigint | primary key |
| day | date | UTC day |
| kind | varchar(16) | bot, blocked, fake, ref, other |
| name | varchar(64) | bot or AI app name |
| path | varchar(255) | page path; grouped for 404s, redirects and refused requests |
| path_hash | char(32) | md5 of path, used in the unique key |
| hits | int | counter |

Unique key: `(day, kind, name, path_hash)`. Writes are `INSERT … ON DUPLICATE KEY UPDATE hits = hits + 1` at `shutdown`.

Growth limits:

- About 3,000 new rows per day. Beyond that, new pages and names are grouped into "(other pages)" and "(other)".
- A ceiling of 300,000 rows, enforced by the daily clean-up.
- Retention is set in Settings.

## robots.txt

Rules are added through the `robots_txt` filter at priority 99:

- **Blocked bots** share one group with `Disallow: /`.
- When pages are blocked individually, **allowed bots** get a group that repeats the site's general `User-agent: *` rules and adds the blocked paths. A named group replaces `*` for that bot, so the general rules are copied in to keep applying.
- Crawlers read robots.txt only at the root of the domain. The scanner and Bot Access status always use `scheme://host[:port]/robots.txt`.

## Scheduled tasks

| Hook | Schedule | Does |
| --- | --- | --- |
| `ai_lens_daily` | daily | Deletes old counters; refreshes IP lists if fake bot detection is on |
| `ai_lens_weekly` | weekly | Sends the summary email if switched on |
| `ai_lens_site_scan_batch` | single events | Continues a running site scan |

## Filters

```php
// Add, change or remove bots.
add_filter( 'ai_lens_bots', function ( $bots ) {
	$bots['ExampleBot'] = array(
		'operator' => 'Example Inc.',
		'type'     => 'training',   // training | search | assistant
		'ua'       => true,         // sends this token in its User-Agent
		'desc'     => 'Collects content for Example AI.',
		'ip_list'  => 'https://example.com/bot-ips.json', // optional published IP list
	);
	return $bots;
} );

// Add AI assistants that send visitors (domains or utm_source values).
add_filter( 'ai_lens_referral_sources', function ( $sources ) {
	$sources['Example AI'] = array( 'chat.example.com' );
	return $sources;
} );
```

## Constants

| Constant | Effect |
| --- | --- |
| `AI_LENS_SAFE_MODE` | `true` turns off all public-side features |
| `AI_LENS_API_KEY` | AI provider key, used instead of the one saved in Settings |

## Quality checks used

- `php -l` on all files.
- WordPress Coding Standards security sniffs (escaping, nonces, sanitizing, prepared SQL): 0 issues.
- WordPress Plugin Check: 0 errors.
- Feature tests on WordPress 7.2 / PHP 8.3, including:
  - upgrades and fresh installs,
  - forced errors (crash isolation),
  - safe mode,
  - flooding,
  - spoofed proxy headers,
  - robots.txt merging, physical files and subfolder installs,
  - uninstall.
