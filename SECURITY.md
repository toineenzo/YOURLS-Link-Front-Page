# Security Policy

## Supported versions

Only the latest release gets security fixes. Please update before reporting.

| Version | Supported |
| ------- | --------- |
| 3.x     | ✅ |
| < 3.0   | ❌ |

## Reporting a vulnerability

**Please don't open a public issue for security problems.**

Report it privately through GitHub instead: go to the [Security tab](https://github.com/toineenzo/YOURLS-Link-Front-Page/security) and click **Report a vulnerability**, or open the [advisory form](https://github.com/toineenzo/YOURLS-Link-Front-Page/security/advisories/new) directly.

Please include:

- the plugin version, YOURLS version and PHP version;
- what an attacker can do, and what they need for it (a logged-in admin, a visitor, …);
- steps to reproduce, or a proof of concept.

## What happens next

- You get a reply within 7 days.
- If the report is confirmed, a fix is released as soon as possible, usually as a patch release (3.0.x). You'll be asked to check the fix before it goes out.
- Once the fix is released, the advisory is published and you're credited, unless you'd rather stay anonymous.
- If the report is declined, you'll hear why.

## Scope

In scope: the code in this repository (the plugin, its admin screen and the public link pages it serves).

Out of scope: YOURLS itself and other plugins (report those to their own projects), and problems that need an attacker who is already a YOURLS admin, since admins can already change everything the plugin does.
