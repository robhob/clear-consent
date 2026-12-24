# Clear Consent

Lightweight cookie consent for WordPress, built with GDPR and POPIA in mind. No account needed, and it loads nothing from third parties on your pages. The only outside request is an update check to GitHub from your server.

> [!WARNING]
> **Use at your own risk.** This plugin is provided as is, without warranty of any kind. Installing it does not by itself make a site compliant with GDPR, POPIA or any other law, and nothing here is legal advice. Test it on your own site and check your own obligations.

> [!IMPORTANT]
> **Not for sites that show Google ads to visitors in the EEA, the UK or Switzerland.** Google requires a [certified consent management platform](https://support.google.com/adsense/answer/13554116) for ads served there through AdSense, Ad Manager or AdMob. Clear Consent is not certified. Its Google Consent Mode support does not change that.

## What it does

- Opt-in banner where Accept all and Reject all carry equal weight
- Holds back matching scripts, embeds and tracking pixels until the visitor allows them
- Tells visitors which cookies each category uses, in the dialog and as a table for your privacy policy
- Preferences, Statistics and Marketing categories, changeable at any time
- Google Consent Mode v2 and WP Consent API support
- Consent log with a random ID, the choices, the policy version, the page path and the time; no IP addresses
- Settings export and import, for setting up several sites
- Works with page caching

## Install

1. Download `clear-consent.zip` from the [latest release](https://github.com/robhob/clear-consent/releases/latest).
2. In WordPress, go to Plugins > Add New > Upload Plugin and choose the zip.
3. Go to Settings > Clear Consent, untick any categories the site does not use, and set the colours and wording.
4. Under Cookie list, add the cookies the site uses. There are buttons for Google Analytics and Meta Pixel.
5. In a private window, check that no analytics or marketing requests are made before you choose. Add anything that slips through to the matching pattern list.

Needs WordPress 6.3 and PHP 7.4 or later. New versions then appear on the Plugins screen like any other update. A new release can take a few hours to show; Dashboard > Updates > Check again looks straight away.

Use the zip from the release, not GitHub's "Download ZIP" button: its folder name is different and updates would not work properly.

## Known limits

- Image tracking pixels are blocked by address, so an uncommon one needs adding to a pattern list.
- The cookie list is filled in by hand; the plugin does not scan the site.
- Trackers merged into a combined file by an optimisation plugin can be missed.
- Multisite has not been tested.

The full list, along with shortcodes, filters and the changelog, is in [readme.txt](readme.txt).

## Development

Run the tests with PHP; nothing else is needed:

```
php tests/run.php
```

GitHub runs them on every push, from PHP 7.4 to the newest version. They cover script, embed and pixel blocking, settings, the cookie list, the consent log and the update check. They do not run a real WordPress site or test the banner in a browser.

## Licence

[GPL-2.0-or-later](LICENSE).
