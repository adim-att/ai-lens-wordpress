# Frequently asked questions

### Will AI Lens hurt my Google rankings?
No. Googlebot, Bingbot and other search engines are never blocked, never shown different content and never counted. Note that Google's own AI features use the normal Googlebot, so blocking "Google-Extended" only affects Gemini training, not Google Search or AI Overviews.

### Does robots.txt really stop AI bots?
It's a request. The major AI companies say their bots respect it. The **Block** option also refuses requests from bots that identify themselves. Bots that pretend to be normal browsers can't be recognised by any plugin.

### Does AI Lens change my robots.txt file?
Never. It doesn't create, edit or delete any file. It adds rules to the robots.txt that WordPress builds on the fly, and they disappear when you deactivate it. If your site has a physical robots.txt file, the server sends that file unchanged, and Bot Access shows the rules you can copy into it.

### Should I block AI bots or allow them?
It depends on what you want:

- **Blocking AI training bots** keeps your content out of future AI models.
- **Blocking AI search and assistant bots** also means AI answers can't cite or link to your site.

Many site owners choose **"Block training, allow AI search"**: they stay visible in AI answers without contributing training data.

### Is the visit counting GDPR-friendly?
AI Lens stores only daily totals (a bot or AI app name, a page path and a count). It never stores IP addresses, cookies or anything that identifies a visitor. See [privacy.md](privacy.md). This is not legal advice.

### Does AI Lens slow down my site?
Normal visitors cost a few string comparisons. AI bots, other self-declared bots and visitors arriving from an AI assistant cost one small database write each, after the page has been sent. Scans, site scans and IP list downloads run only in the admin or in the background.

### Does it work with caching plugins and CDNs?
Mostly. Pages that hide content tell caching plugins not to store them, using the standard `DONOTCACHEPAGE` flag. Pages served straight from a server cache or CDN never start WordPress, so those visits aren't counted, and server/CDN caches may need their own rules for blocking and hiding. Run a scan to check what bots really get.

### I use Cloudflare. Anything special?
Set **Settings → Visitor IP address comes from → Cloudflare**, so fake bot detection sees the real visitor address. Also check Cloudflare's own bot settings (Security → Bots, AI Crawl Control): they may block AI bots before AI Lens sees them, and the scan's blocker detective will tell you if they do.

### Does "Ask an AI" cost money?
On WordPress 7.0+ it can use the provider you connected in Settings → Connectors, under that provider's terms. With your own Anthropic, OpenAI or Mistral key, each question is billed to your account, usually a fraction of a cent. Nothing is sent until you click.

### Where is my API key stored?
In your WordPress database, like other plugin settings, and never shown again in the form. For extra safety, define it in `wp-config.php` with `define( 'AI_LENS_API_KEY', 'your-key' );`, or use WordPress's Connectors instead.

### Can I use AI Lens on a multisite network?
Each site in a network has its own AI Lens settings and statistics. It hasn't been tested on multisite yet. On subdirectory networks, only the main site's robots.txt is read by crawlers.

### Something on my site looks wrong after installing. What do I do?
Go to **AI Lens → Tools** and switch on **safe mode**. If you can't reach the admin, add `define( 'AI_LENS_SAFE_MODE', true );` to `wp-config.php`, or rename the `wp-content/plugins/ai-lens` folder. Then please [open an issue](https://github.com/adim-att/ai-lens-wordpress/issues).

### Is AI Lens on WordPress.org?
Not yet. For now, install it from [GitHub Releases](https://github.com/adim-att/ai-lens-wordpress/releases).

### Is there a paid version or paid support?
No. AI Lens is a free, non-commercial, open-source project. Support is community-based through GitHub Issues.
