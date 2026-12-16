# Disclaimer

Please read this before installing AI Lens.

## Beta software, tested on test sites only

AI Lens is in **beta**. So far it has been tested on test sites only:

- a local WordPress 7.2 test installation (PHP 8.3, SQLite database), with automated tests of every feature,
- a temporary hosted test site.

It has **not yet been tested on real, busy production websites**, on every hosting setup, with every theme and plugin combination, or on PHP 7.4 specifically. Unexpected behaviour is possible.

**Before using it on a site that matters:**

1. Make a full backup of your site and database.
2. Try AI Lens on a staging copy of your site first.
3. Change one setting at a time and check your site afterwards.
4. If anything looks wrong, switch on **safe mode** (AI Lens → Tools), or add `define( 'AI_LENS_SAFE_MODE', true );` to `wp-config.php`, or deactivate the plugin.

## No warranty, no liability

AI Lens is provided **"as is", without warranty of any kind**, express or implied, as stated in the [MIT License](LICENSE). To the fullest extent permitted by law, the author is not liable for any damage or loss arising from its use, including but not limited to:

- website errors, downtime or data loss,
- loss of traffic, search rankings or visibility in AI services,
- crawlers, bots or visitors being blocked or allowed against your intention,
- costs charged by third-party services (such as AI providers) to your own account,
- legal, regulatory or contractual consequences of how you configure and use it.

You are responsible for how you configure AI Lens and for checking that its behaviour suits your site.

## What AI Lens does not guarantee

- **robots.txt is a request, not a lock.** Well-behaved crawlers follow it; others may not.
- **Blocking only works on bots that identify themselves.** Bots disguised as normal browsers cannot be recognised by any plugin.
- **Fake bot detection** relies on IP lists published by third parties. These may be incomplete or out of date.
- **AI Lens is not a security product.** It does not protect your site against hacking, malware or attacks.
- **Answers from "Ask an AI"** are written by AI services and can be wrong or incomplete.
- **Statistics are a minimum.** Visits served from a page cache, and visits from bots that hide their identity, cannot be counted.

## Not legal advice

Nothing in AI Lens, its interface or its documentation is legal advice. That includes anything about the GDPR, the EU AI Act, copyright or the terms of AI companies. If you need legal certainty for your situation, ask a qualified lawyer.

## Third-party services

If you switch on fake bot detection or use "Ask an AI", AI Lens contacts third-party services (see [docs/privacy.md](docs/privacy.md)). Their own terms, privacy policies and prices apply, and you are responsible for your use of them.

## Trademarks and independence

OpenAI, ChatGPT, GPTBot, Anthropic, Claude, ClaudeBot, Perplexity, Google, Gemini, Apple, Microsoft, Copilot, Meta, Amazon, Mistral, DuckDuckGo, Cloudflare, Imunify360, Wordfence, Sucuri, SiteGround, Yoast, Rank Math and other names are trademarks of their respective owners. WordPress is a trademark of the WordPress Foundation. They are mentioned only to describe compatibility and behaviour.

AI Lens is an **independent, free, non-commercial, open-source project**. It is not affiliated with, sponsored or endorsed by any of these companies or organisations. No paid version, paid support or paid features are offered.

## Support

Support is community-based through [GitHub Issues](https://github.com/adim-att/ai-lens-wordpress/issues) and given on a best-effort basis, without any guaranteed response time.
