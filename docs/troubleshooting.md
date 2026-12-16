# Troubleshooting

## Something on my site looks wrong

1. Go to **AI Lens → Tools** and click **Switch safe mode on**. Every public-side feature stops immediately; settings and data are kept.
2. If you can't reach the admin, add this line to `wp-config.php`:
   ```php
   define( 'AI_LENS_SAFE_MODE', true );
   ```
   or rename the folder `wp-content/plugins/ai-lens`.
3. Check **AI Lens → Tools → Last error**. AI Lens records errors it caught.
4. Please [open an issue](https://github.com/adim-att/ai-lens-wordpress/issues) with what you saw, your WordPress and PHP versions, and the last error text.

## The scan fails: "Your site could not request its own page"

AI Lens scans by requesting your page from your own server (a "loopback request"). Some hosts block this.

- Check **Tools → Site Health**. If it reports problems with loopback requests, ask your host to allow them.
- Security plugins or firewalls sometimes block requests from the server itself.

## The scan shows "turned away (HTTP 403) by …"

Something other than AI Lens refuses that bot. The blocker detective names the tool when it can:

- **Cloudflare:** Security → Bots, and AI Crawl Control in the Cloudflare dashboard.
- **Imunify360, ModSecurity:** usually managed by your host. Ask them to allow verified AI crawlers. They can limit the exception to the bots you want and keep the rest of their protection on.
- **Wordfence, Solid Security, All-In-One Security, Sucuri:** check their blocking and rate-limiting rules.
- **Hosting robot check (JavaScript cookie test):** common on some free and budget hosts, and usually can't be switched off by you. AI bots can't pass it.

If you want to keep that protection and stay hidden from AI, that's fine: the finding just tells you why AI can't see your site.

## Bot Access says "Not live: crawlers do not see AI Lens's rules"

- **WordPress lives in a subfolder** (for example `example.com/wp/`): crawlers only read `example.com/robots.txt`. Copy the rules into a robots.txt file at the top of the domain, or use **Block**.
- **A physical robots.txt file exists:** the server sends it instead of WordPress's version. Copy the rules into it, or delete the file.
- **Another plugin replaces robots.txt**, or a **cache/CDN** serves an old copy: clear your caches and reload the page.

**Block** (403) works in every case, because it doesn't depend on robots.txt.

## Real AI bots show up as "fake"

- If your site is behind **Cloudflare** or another proxy, set **Settings → Visitor IP address comes from** to match. Otherwise every visit appears to come from the proxy's address.
- The AI companies call their lists "best effort", and they occasionally add new addresses. Click **Tools → Download IP lists now**. Keep **Block fake AI bots** off if you'd rather not risk refusing a real bot.

## The Activity page stays empty

- Counting needs real AI bot visits; a new site may get few.
- Pages served straight from a **page cache or CDN** never start WordPress, so those visits can't be counted.
- Check **Settings → Activity counting** is on, and **Tools → Status** shows the statistics table as OK. If it's missing, click **Repair database table**.

## Hidden content is still visible to bots, or hidden from people

- A **server or CDN cache** (Varnish, LiteSpeed, Cloudflare APO and similar) may store one version and serve it to everyone. Exclude pages with hidden content from that cache, or skip content hiding on those pages.
- Scan the page as a bot and compare the reading view.

## "Ask an AI" fails

- **WordPress AI:** connect a provider in **Settings → Connectors** (WordPress 7.0+).
- **Own key:** check the key and the model name. If a provider renamed its models, type a current model name in Settings.
- Your host must allow outgoing connections to the provider.

## The weekly email doesn't arrive

Click **Settings → Send a test summary email now**. Many hosts need an SMTP plugin before WordPress can send mail reliably. Also check your spam folder.
