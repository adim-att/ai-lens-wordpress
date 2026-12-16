# Contributing to AI Lens

Thank you for helping! AI Lens is a free, volunteer-run project, and every bit of help counts.

## Ways to help

- **Test it on a real site** (after taking a backup) and report what works and what doesn't. This is the most useful help right now, because AI Lens has only been tested on test sites so far.
- **Report bugs** with the bug report template in [Issues](https://github.com/adim-att/ai-lens-wordpress/issues).
- **Keep the bot list current.** New AI crawlers appear often. Bots live in `includes/class-ai-lens-bots.php`.
- **Translate.** All text uses the `ai-lens` text domain.
- **Improve the documentation** in the `docs/` folder.
- **Send code** through pull requests.

Security problems: please don't open an issue. Follow [SECURITY.md](SECURITY.md).

## Code guidelines

- Follow the [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/php/).
- Keep PHP 7.4 compatibility and WordPress 6.2 compatibility.
- Prefix everything: classes `AI_Lens_`, functions and options `ai_lens_`, hooks `ai_lens_`.
- **Safety first:**
  - Wrap anything that runs on the public site in `AI_Lens::safely()`.
  - Respect safe mode.
  - New features that change public pages must start switched off.
  - Never write files, and never contact outside services without the site owner's opt-in.
  - Store no personal data (no IP addresses, cookies or user agents).
- Escape all output, sanitize all input, check capabilities and nonces, and use `$wpdb->prepare()` for every query.
- Before sending a pull request, run WordPress's [Plugin Check](https://wordpress.org/plugins/plugin-check/) and fix any errors.

## Pull requests

1. Fork the repository and create a branch from `main`.
2. Make your change, with a clear description of what and why.
3. Test on a WordPress test site. Describe how you tested in the pull request.
4. Update `CHANGELOG.md` and the docs if behaviour changes.

By contributing, you agree that your contribution is licensed under the [MIT License](LICENSE).
