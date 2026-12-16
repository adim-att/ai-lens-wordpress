# Changelog

All notable changes to AI Lens are listed here. AI Lens is in beta; see the [disclaimer](DISCLAIMER.md).

## 1.2.0 (beta), 2026-12-17

First public release on GitHub.

- Renamed to **AI Lens** (WordPress.org does not allow "WordPress" in plugin names).
- New: "Ask an AI" can use WordPress's own AI connectors (WordPress 7.0+), so no API key is needed in AI Lens.
- Change: fake bot detection is now opt-in, so AI Lens contacts no outside service unless you switch it on.
- New: "External services" section in `readme.txt`, beta notice and disclaimer in the plugin and documentation.
- Passes WordPress's official Plugin Check with 0 errors.

## 1.1.2

- Fix: when a page was blocked, general robots.txt rules (from WordPress, SEO plugins or the site owner) stopped applying to allowed AI bots. They are now copied into AI Lens's section.
- Fix: scans read the robots.txt at the top of the domain, also when WordPress lives in a subfolder.
- New: Bot Access shows whether AI Lens's robots.txt rules are live, and why not.

## 1.1.1

- Security: daily limit on visit counters, and only real pages get their own row, so made-up requests cannot fill the database.
- Security: the "another proxy" IP setting uses the address added by your own proxy, which visitors cannot fake.
- Security: the scanner also checks the port, so it can only request the site itself.
- Database queries use WordPress's identifier placeholders (requires WordPress 6.2+).

## 1.1.0

- New: Activity dashboard (AI bot visits, AI referrals, other bots).
- New: fake bot detection using published IP lists, with optional blocking.
- New: blocker detective names the tool that turns bots away.
- New: site scan, "Ask an AI", quick fixes, AI content label, weekly email.
- New: Tools page with safe mode, status, repair and reset.
- Safety: every public-side feature is isolated so errors cannot break pages.

## 1.0.1

- Fix: Bot Access and Content Controls settings did not save on a fresh install.

## 1.0.0

- First version: page scan, reading view, bot access controls, content hiding, per-page blocking.
