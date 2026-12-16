# AI Lens user guide

This guide walks through every AI Lens page. After activating the plugin, open **AI Lens** in the WordPress admin menu. All pages are visible to administrators only.

> AI Lens is beta software, tested on test sites only so far. Keep backups and try new settings on a staging site first. See the [disclaimer](../DISCLAIMER.md).

**Contents:** [Scan a page](#scan-a-page) · [Site Scan](#site-scan) · [Activity](#activity) · [Bot Access](#bot-access) · [Content Controls](#content-controls) · [Settings](#settings) · [Tools](#tools) · [In the post editor](#in-the-post-editor)

---

## Scan a page

Shows what an AI crawler gets from one page of your site.

1. Choose a page from the list, or paste any address on your site.
2. Choose which bot to look through (GPTBot, ClaudeBot, PerplexityBot, OAI-SearchBot or CCBot).
3. Click **Scan page**. It takes a few seconds.

AI Lens requests the page twice: once as the bot and once as a normal visitor. It also reads your robots.txt.

![Scan summary](images/scan-summary.png)

**The summary** shows a score from 0 to 100, the HTTP status, how fast the page answered, and how many words the bot reads compared with a normal visitor. A big difference means something serves bots a different page, such as content hidden with AI Lens, a security plugin or a cache.

**Findings and fixes** lists everything AI Lens noticed, most important first:

- **Critical:** the bot can't read the page at all. For example it gets an error, a robot check, or almost no text because the page is built with JavaScript.
- **Improve:** things that make the page harder for AI to understand, such as a missing description, several H1 headings, no structured data, or images without alt text.
- **Note:** useful information, for example "blocked by AI Lens, as you set".
- **Good:** what's already right.

Each finding comes with a concrete fix.

![Findings](images/scan-findings.png)

**The blocker detective.** When a bot gets an error or a robot check instead of your page, AI Lens reads the error page and names the tool behind it, such as Cloudflare, Imunify360, ModSecurity, Wordfence, Sucuri, SiteGround or a hosting JavaScript check. It tells you where to change it. It also says whether a normal visitor gets the page, which shows the block targets bots specifically.

**Page details and heading outline** show the title, description, canonical URL, language, robots tags, structured data types, and the page's heading structure.

**Reading view** is your page with all design, scripts and images removed: exactly the text the bot gets. If something important is missing here, AI doesn't know about it.

![Reading view](images/reading-view.png)

### Ask an AI about this page

At the bottom of a scan report, click **Ask the AI** to see how an AI assistant would understand the page: a short summary, a clarity score, questions the page answers, questions readers may ask that it doesn't answer, and suggestions.

![Ask an AI](images/ask-ai.png)

- Only the reading-view text, the page address and its title are sent, and only when you click.
- On WordPress 7.0 and newer, AI Lens can use the provider you connected in **Settings → Connectors**, so no key is needed in AI Lens.
- You can also use your own API key from Anthropic (Claude), OpenAI or Mistral (AI Lens → Settings). Costs go to your own account and are usually a fraction of a cent per question.
- AI answers can be wrong. Treat them as a second opinion.

---

## Site Scan

Scans your home page and up to 299 of your most recently updated posts and pages, and ranks them from weakest to strongest.

1. Choose the bot to look through.
2. Click **Start site scan**.

Pages are scanned two at a time while the page is open, and more slowly in the background if you leave. Click **Stop scan** at any time. Click **Details** next to a page to open its full scan.

![Site Scan](images/site-scan.png)

---

## Activity

Shows which AI bots visit, what they read, and who AI sends to your site. Choose the last 7, 30 or 90 days.

![Activity](images/activity.png)

- **AI bot page visits:** pages read by known AI bots.
- **Blocked by AI Lens:** requests AI Lens refused because of your Bot Access settings.
- **Fake AI bots:** requests that claimed to be an AI bot but didn't come from that company's published addresses. Fake bot detection must be switched on in Settings.
- **Visitors sent by AI:** people who clicked a link to your site in ChatGPT, Perplexity, Claude, Gemini, Copilot, Le Chat, DeepSeek, Grok or Meta AI.
- **Which AI bots read your site:** each bot's visits, blocks, fakes and most-read pages.
- **Other bots seen:** bots that named themselves but aren't in AI Lens's list. Many are SEO tools; some may be new AI crawlers.

AI Lens stores daily totals only. No IP addresses or visitor details are kept. Visits served straight from a page cache can't be counted, so the numbers are a minimum.

---

## Bot Access

Decide which AI bots may read your site.

![Bot Access](images/bot-access.png)

For each of the 19 bots, choose:

- **Allow:** the bot reads your site as normal.
- **Ask not to crawl (robots.txt):** adds a rule to robots.txt. The major AI companies say they respect it, but it's a request, not a lock.
- **Block (robots.txt + 403):** the robots.txt rule, plus your server refuses the bot with "403 Forbidden". Not available for Google-Extended and Applebot-Extended, which are robots.txt switches, not separate bots.

Each bot is labelled by purpose:

- **AI training:** collects content to train AI models.
- **AI search:** indexes pages so they can be cited in AI search answers.
- **AI assistant:** opens a page when a user asks an AI about it.

**Quick presets:**

- **Allow everything**
- **Block training, allow AI search:** blocks the training bots but keeps you visible in AI answers. This is a popular choice.
- **Block all AI**

Optionally, add `noai, noimageai` to every page's robots meta tag. This is an unofficial signal that some tools respect.

Search engines (Googlebot, Bingbot and others) are never affected.

### robots.txt status

The bottom of the page shows whether AI Lens's rules are **live** in the robots.txt crawlers read. If they're not, it explains why:

- **WordPress lives in a subfolder:** crawlers only read robots.txt at the top of the domain.
- **A physical robots.txt file exists:** the server sends that file instead. AI Lens never changes it.
- **Another plugin replaces robots.txt**, or a **cache** serves an old copy.

In every case, the **Block** option still works, because it doesn't depend on robots.txt. You can also copy the rules shown into your own robots.txt file.

---

## Content Controls

Keep parts of a page visible to people but invisible to AI bots.

![Content Controls](images/content-controls.png)

- **Hide a block:** in the block editor, select the block, open **Advanced** in the sidebar, and add `ailens-hide` to **Additional CSS class(es)**.
- **Hide part of the text:** wrap it in `[ailens_hide]...[/ailens_hide]`. This also works in the classic editor and page builders.
- **Block a whole page:** tick **Block AI bots from this page** in the AI Lens box of the editor. AI bots get "403 Forbidden", the page is added to robots.txt, and it gets noai tags.

Scan the page afterwards: the reading view shows exactly what's left for AI.

Only recognised AI bots are affected. Search engines always see the full page.

---

## Settings

![Settings](images/settings.png)

- **Activity counting:** count AI bot visits, AI referrals and other bots, and choose how long to keep the totals (30 to 365 days).
- **Fake bot detection** (off by default): downloads the public crawler IP lists of OpenAI, Anthropic and Perplexity once a day and compares visits against them. **Block fake AI bots** refuses impostors. Set **Visitor IP address comes from** to Cloudflare only if every visitor reaches your site through Cloudflare.
- **Quick fixes** (off by default): adds a meta description, Open Graph tags and schema.org data for sites without an SEO plugin. It switches itself off when an SEO plugin is active.
- **AI content label:** the text and position of the note shown on posts marked as written with or by AI.
- **Weekly email** (off by default): a summary of AI bot visits, fakes, AI referrals, new bots, robots.txt changes and weak pages. **Send a test summary email now** checks that your site can send mail.
- **Ask an AI:** choose the service (WordPress AI, Anthropic, OpenAI or Mistral), an optional model name, and your API key. For extra safety, put the key in `wp-config.php` instead: `define( 'AI_LENS_API_KEY', 'your-key' );`

---

## Tools

![Tools](images/tools.png)

- **Safe mode:** switches off every public-side feature at once (blocking, hiding, counting, quick fixes, labels, robots.txt rules). Settings and data are kept. If you can't reach the admin, add `define( 'AI_LENS_SAFE_MODE', true );` to `wp-config.php`, or rename the `wp-content/plugins/ai-lens` folder.
- **Status:** version, statistics table, IP lists, scheduled tasks, and the last error AI Lens caught (it caught it, so your site kept running).
- **Repair and reset:**
  - **Download IP lists now**
  - **Repair database table**
  - **Delete all visit statistics**
  - **Delete scan results**
  - **Reset all settings:** back to the defaults; your API key, statistics and per-page choices are kept.

To remove AI Lens completely, deactivate and delete it on the Plugins page. Its table, settings, scheduled tasks and per-page choices are all deleted with it.

---

## In the post editor

Every post and page gets an **AI Lens** box in the sidebar:

- **Block AI bots from this page.**
- **AI content label:** None, Written with AI help, or Generated by AI. Marked posts show a short note to readers (text and position are set in Settings). Unmarked posts are never changed.
