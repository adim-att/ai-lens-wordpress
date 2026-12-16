=== AI Lens ===
Contributors: adim
Tags: ai, crawlers, robots.txt, seo, gptbot
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.0
License: MIT
License URI: https://opensource.org/licenses/MIT

See your site the way AI sees it, watch which AI bots visit, catch fake bots, and decide what AI may read.

== Description ==

> **Beta.** AI Lens has so far been tested on test sites only, not yet on real, busy websites. It is provided as is, without warranty. Keep backups and try it on a staging copy of your site first. See "Disclaimer" below.

Most AI crawlers don't run JavaScript. They read the raw HTML your server sends, and if your content isn't in it, AI doesn't know it exists.

AI Lens shows you what AI bots get from your pages, explains how to fix what is missing, counts which AI bots visit and which AI assistants send you visitors, catches bots pretending to be someone else, and lets you decide what AI may read.

**See what AI sees**

* Scan a page as an AI crawler and as a normal visitor: score, findings and fixes, and the exact text AI gets.
* Blocker detective: names the tool that turns bots away (Cloudflare, Imunify360, ModSecurity, Wordfence, hosting robot checks and more).
* Site scan: every page ranked from weakest to strongest.
* Ask an AI about a page, through WordPress's own AI connectors or your own Claude, OpenAI or Mistral key; only when you click.

**Watch who is reading**

* Activity dashboard: AI bot visits per bot, page and day.
* Optional fake bot detection against the IP lists OpenAI, Anthropic and Perplexity publish.
* Visitors sent by ChatGPT, Perplexity, Claude, Gemini, Copilot and others.
* Optional weekly email summary.

**Decide what AI may read**

* 19 AI bots: allow, ask not to crawl (robots.txt) or block (robots.txt + 403), with presets.
* Hide blocks or text from AI bots; block whole pages.
* Quick fixes (description, Open Graph, structured data) for sites without an SEO plugin.
* AI content label for posts written with or by AI.

**Privacy and safety**

* Stores daily totals only. No IP addresses, cookies or visitor identifiers.
* Activating changes nothing until you change a setting.
* Errors inside AI Lens never break a page; safe mode switches everything off at once.
* One table and its own options only, with repair and reset buttons. Deleting the plugin removes everything.

== External services ==

AI Lens works on your own server. It only contacts outside services in these cases.

= Crawler IP lists (optional, off by default) =

When you switch on fake bot detection in AI Lens > Settings, AI Lens downloads public lists of crawler IP addresses once a day (and when you click "Download IP lists now" on the Tools page) from:

* OpenAI: https://openai.com/gptbot.json, https://openai.com/searchbot.json and https://openai.com/chatgpt-user.json ([terms](https://openai.com/policies/terms-of-use), [privacy policy](https://openai.com/policies/privacy-policy))
* Anthropic: https://claude.com/crawling/bots.json ([terms](https://www.anthropic.com/legal/consumer-terms), [privacy policy](https://www.anthropic.com/legal/privacy))
* Perplexity: https://www.perplexity.com/perplexitybot.json and https://www.perplexity.com/perplexity-user.json ([terms](https://www.perplexity.ai/hub/legal/terms-of-service), [privacy policy](https://www.perplexity.ai/hub/legal/privacy-policy))

These are plain downloads. No information about your site or your visitors is sent.

= Ask an AI (only when an administrator clicks "Ask the AI") =

The public text of the scanned page (its reading-view text, address and title) is sent to the AI service the administrator chose in AI Lens > Settings:

* WordPress AI: the provider connected in Settings > Connectors (WordPress 7.0 and newer), under that provider's terms.
* Anthropic API, with the site owner's API key: https://api.anthropic.com ([terms](https://www.anthropic.com/legal/commercial-terms), [privacy policy](https://www.anthropic.com/legal/privacy))
* OpenAI API, with the site owner's API key: https://api.openai.com ([terms](https://openai.com/policies/business-terms), [privacy policy](https://openai.com/policies/privacy-policy))
* Mistral AI API, with the site owner's API key: https://api.mistral.ai ([terms](https://mistral.ai/terms), [privacy policy](https://mistral.ai/terms#privacy-policy))

Nothing is sent automatically, and nothing about visitors is ever sent.

= Your own site =

Scans, the robots.txt status check and the weekly email request pages of your own site. These requests never leave your site's domain.

== Disclaimer ==

* AI Lens is a free, non-commercial, open-source project, provided "as is" under the MIT License, without warranty of any kind. The author is not liable for any damage, data loss, downtime, loss of traffic or search visibility, costs of third-party services, or other consequences of using it.
* It is beta software, so far tested on test sites only. Test it on a staging copy of your site and keep backups.
* robots.txt rules are requests that well-behaved crawlers follow; they are not a guarantee. AI Lens is not a security product and does not protect your site against attacks.
* Fake bot detection depends on IP lists published by third parties, which may be incomplete or out of date.
* Answers from "Ask an AI" are generated by AI services and can be wrong. Use of those services is subject to their own terms and billed to your own account.
* Nothing in AI Lens or its documentation is legal advice, including about GDPR, the EU AI Act or copyright.
* OpenAI, ChatGPT, GPTBot, Anthropic, Claude, ClaudeBot, Perplexity, Google, Gemini, Microsoft, Copilot, Mistral, Cloudflare, Imunify360, Wordfence and other names are trademarks of their respective owners. WordPress is a trademark of the WordPress Foundation. AI Lens is an independent project and is not affiliated with or endorsed by any of them.

Report security problems privately to security@adim.cc. See SECURITY.md in the GitHub repository.

== Installation ==

1. Upload the plugin through Plugins > Add New > Upload Plugin, or place the `ai-lens` folder in `wp-content/plugins`.
2. Activate it.
3. Open AI Lens in the admin menu.

Activating changes nothing on your site until you change a setting.

== Frequently Asked Questions ==

= Is the visit counting GDPR-friendly? =

AI Lens stores only daily totals (bot or AI app name, page path, count). It never stores IP addresses, cookies or anything that identifies a visitor. This is not legal advice; check with your own adviser if you are unsure.

= Something looks wrong on my site. =

Go to AI Lens > Tools and switch on safe mode, or add define( 'AI_LENS_SAFE_MODE', true ); to wp-config.php.


= Will this hurt my Google rankings? =

No. Googlebot and Bingbot are never blocked or shown different content.

= Does robots.txt really stop AI bots? =

It is a request. The major AI companies say they respect it. The "Block" option also refuses requests from bots that identify themselves. Bots that pretend to be browsers cannot be recognised by any plugin.

= Does AI Lens change my robots.txt file? =

Never. AI Lens does not create, edit or delete any file. It adds rules to the robots.txt WordPress builds on the fly, and they disappear when you deactivate it. If your site has a physical robots.txt file, the server sends that file unchanged and AI Lens shows the rules you can copy into it. Bot Access tells you whether the rules are live.

= The scan fails. =

Your host may block your site from connecting to itself. Check Tools > Site Health for "loopback request" problems.

== Changelog ==

= 1.2.0 =
* Renamed to "AI Lens" (WordPress.org does not allow "WordPress" in plugin names).
* New: "Ask an AI" can use WordPress's own AI connectors (WordPress 7.0+), no API key needed in AI Lens.
* Change: fake bot detection is now opt-in, so AI Lens contacts no outside service unless you switch it on.
* New: "External services" section in this readme.
* Passes the official Plugin Check tool.

= 1.1.2 =
* Fix: when a page was blocked, general robots.txt rules from WordPress, SEO plugins or the site owner (like Disallow: /checkout/) stopped applying to allowed AI bots. They are now copied into AI Lens's section.
* Fix: scans read the robots.txt at the top of the domain, which is the one crawlers use, also when WordPress lives in a subfolder.
* New: Bot Access shows whether AI Lens's robots.txt rules are live, and explains why not (subfolder install, physical file, another plugin, caching).

= 1.1.1 =
* Security: visit counters now have a daily limit and only real pages get their own row, so made-up requests cannot fill the database.
* Security: "Another proxy" IP setting now uses the address added by your own proxy, which visitors cannot fake.
* Security: the scanner also checks the port, so it can only request the site itself.
* Code: database queries use WordPress's identifier placeholders (requires WordPress 6.2+).

= 1.1.0 =
* New: Activity dashboard with AI bot visits, AI referrals and other bots.
* New: Fake bot detection using published IP lists, with optional blocking.
* New: Blocker detective names the tool that turns bots away.
* New: Site scan, Ask an AI, quick fixes, AI content label, weekly email.
* New: Tools page with safe mode, status, repair and reset.
* Safety: every public-side feature is isolated so errors cannot break pages.

= 1.0.1 =
* Fix: Bot Access and Content Controls settings did not save on a fresh install.

= 1.0.0 =
* First release.
