# Privacy and data

This page explains exactly what AI Lens stores and sends. It is a technical description, not legal advice.

## What AI Lens stores

All data is stored in your own WordPress database. Nothing is stored anywhere else.

| Data | Where | Contains | Kept for |
| --- | --- | --- | --- |
| Visit counters | table `wp_ai_lens_stats` | day, kind (bot, blocked, fake, referral, other bot), bot or AI app name, page path, count | 30–365 days (default 90), then deleted automatically |
| Settings | option `ai_lens_settings` | your choices | until you reset or delete the plugin |
| API key (optional) | option `ai_lens_api_key` | your AI provider key | until you remove it or delete the plugin |
| IP lists (optional) | option `ai_lens_ip_ranges` | public crawler IP ranges published by OpenAI, Anthropic and Perplexity | refreshed daily |
| Scan results | option `ai_lens_site_scan`, transients | scores and findings for your own pages | until you delete them or the next scan |
| Per-page choices | post meta `_ai_lens_block`, `_ai_lens_ai_label` | whether a page is blocked or labelled | until you change them |

**AI Lens never stores:**

- IP addresses,
- cookies or visitor IDs,
- user agents,
- referrer URLs,
- anything that identifies a person.

For a referral, only the name of the AI app (for example "ChatGPT") is counted. For fake bot detection, the visitor's IP address is compared with the published lists in memory, then forgotten.

AI Lens sets **no cookies** and adds **no tracking scripts** to your pages.

## What AI Lens sends to outside services

| When | To | What is sent |
| --- | --- | --- |
| Fake bot detection is on (off by default): once a day, or when you click "Download IP lists now" | openai.com, claude.com, perplexity.com | A plain download request. No information about your site or visitors. |
| An administrator clicks "Ask the AI" | The AI service chosen in Settings: WordPress AI Connectors, Anthropic, OpenAI or Mistral | The scanned page's public text (reading view), its address and title. |

Nothing else is sent. There is no telemetry, analytics or "phone home".

Scans, the robots.txt status check and the weekly email also make requests to **your own site** (loopback requests). These never leave your site's domain.

Terms and privacy policies of the outside services:

- **OpenAI:** [terms](https://openai.com/policies/business-terms), [privacy](https://openai.com/policies/privacy-policy)
- **Anthropic:** [terms](https://www.anthropic.com/legal/commercial-terms), [privacy](https://www.anthropic.com/legal/privacy)
- **Perplexity:** [terms](https://www.perplexity.ai/hub/legal/terms-of-service), [privacy](https://www.perplexity.ai/hub/legal/privacy-policy)
- **Mistral AI:** [terms](https://mistral.ai/terms), [privacy](https://mistral.ai/terms#privacy-policy)

## GDPR notes

Under the GDPR, an IP address can be personal data. AI Lens was designed to avoid storing personal data at all: it keeps aggregated daily counts of bot names and page paths only. Counts of bots (which are software, not people) and anonymous referral totals generally aren't personal data.

Whether you need to mention AI Lens in your own privacy policy depends on your situation. A short sentence like *"We count, in aggregate and without personal data, how often AI crawlers visit our pages"* is a transparent option. This is not legal advice. If you need certainty, consult a qualified adviser.

## Deleting data

- **AI Lens → Tools → Delete all visit statistics** empties the counters.
- **Delete scan results** removes scan reports.
- **Settings → Ask an AI → Remove the saved key** deletes the API key.
- **Deleting the plugin** on the Plugins page removes its table, options, scheduled tasks, transients and per-page choices.
