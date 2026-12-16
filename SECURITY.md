# Security policy

## Reporting a vulnerability

Please **do not** report security problems in public issues, discussions or pull requests.

Report them privately in one of these ways:

- **Email:** security@adim.cc
- **GitHub:** go to this repository's **Security** tab and click **Report a vulnerability**.

Please include:

- the AI Lens version, and your WordPress and PHP versions,
- what the problem is and what an attacker could do with it,
- steps to reproduce, or a proof of concept,
- whether you would like to be credited.

## What to expect

- An acknowledgement within a few days.
- A fix released as soon as reasonably possible, depending on severity.
- Credit in the [changelog](CHANGELOG.md) once the fix is released, unless you prefer not to be named.

Please give a reasonable amount of time to fix the problem before you disclose it publicly. AI Lens is a free, volunteer-run project, so response times are best effort.

## Supported versions

Only the latest release receives security fixes.

## Scope

In scope: the code in this repository.

Out of scope: WordPress core, other plugins and themes, hosting configuration, and third-party services that AI Lens can connect to (please report those to their owners).

## How AI Lens is built to stay safe

- Every admin action checks the user's permission (`manage_options`) and a WordPress nonce.
- All database queries use `$wpdb->prepare()` with placeholders; all output is escaped.
- The scanner only requests pages on the site's own host and port.
- No IP addresses, cookies or visitor identifiers are stored. Visit counters are capped per day, so made-up requests cannot fill the database.
- Public-side features are wrapped so an error inside AI Lens cannot break a page, and safe mode switches them all off.
- No files are written, no remote code is loaded, and nothing is sent to outside services unless the site owner switches on fake bot detection or clicks "Ask the AI".
- Checked with the WordPress Coding Standards security rules and WordPress's official Plugin Check.
