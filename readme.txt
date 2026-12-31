=== Clear Consent ===
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.4.3
License: GPL-2.0-or-later

Lightweight cookie consent for WordPress, built with GDPR and POPIA in mind.

== Use at your own risk ==

This plugin is provided as is, without warranty of any kind. Installing it
does not by itself make a site compliant with GDPR, POPIA or any other law,
and nothing here is legal advice. Test it on your own site and check your own
obligations.

== Not for sites that show Google ads ==

Google requires a certified consent management platform for ads served
through AdSense, Ad Manager or AdMob to visitors in the EEA, the UK or
Switzerland. Clear Consent is not certified, and its Google Consent Mode
support does not change that.

== What it does ==

* Opt-in banner with Accept all, Reject all and Customise given equal weight.
* Preferences dialog with Preferences, Statistics and Marketing categories.
* Holds back matching scripts, embeds and image tracking pixels until the
  visitor allows them.
* Cookie list for visitors, in the dialog and as a table for a privacy policy.
* Google Consent Mode v2 (basic by default, advanced optional).
* Passes choices to the WP Consent API when that plugin is installed.
* Consent log with random ID, choices, policy version, page path and time.
  No IP stored.
* "Raise policy version" button to ask every visitor again.
* Works with page caching: the HTML is the same for every visitor.

== Setup on each site ==

1. Install and activate. The banner is on straight away with safe defaults.
2. Settings > Clear Consent: untick categories the site does not use, set
   colours and wording. Unticking a category only hides it from visitors:
   anything matching its patterns stays blocked for everyone. To let a
   script run without consent, remove its pattern instead.
3. Fill in the cookie list (see below).
4. Open the site in a private window. Before choosing, check the browser's
   cookie list and network tab: no analytics or marketing requests should
   appear. Accept, and check that they now do.
5. If something still loads before consent, add part of its script address
   to the matching pattern list.
6. Clear any page cache or CDN after changing settings.

== Cookie list ==

Settings > Clear Consent > Cookie list holds the cookies the site uses: name,
category, who sets it, purpose and how long it lasts. Visitors see it under
each category in the preferences dialog, and the shortcode
`[clear_consent_cookies]` shows it as a table in a privacy policy. The list is
information only. Blocking is controlled by the patterns.

== Copying settings to another site ==

Settings > Clear Consent > Export & import downloads the settings as a file
and loads one on another site. The privacy policy URL, the policy version and
the consent log are not included; they belong to each site.

== Updates ==

New versions appear on the Plugins and Updates screens and install with one
click. WordPress asks GitHub for the latest release about twice a day; the
request does not include the site's address. The answer is kept for up to six
hours; "Check again" on the Updates screen asks straight away. The page cache
is cleared on the first admin visit after an update.

To publish a version: raise the version number, commit, and wait for the tests
to pass. Then tag it (for example v1.3.0) and attach clear-consent.zip to a
GitHub release. Build the zip with:

git archive --prefix=clear-consent/ -o clear-consent.zip HEAD

== How blocking works ==

Scripts whose src or inline code contains a listed pattern are output as
`<script type="text/plain" data-consent="CATEGORY">` and re-created in the
browser after consent. Matching iframes lose their src and show a placeholder.
Images whose address matches a pattern, or a built-in list of tracking pixels,
lose their src until consent.

Manual gating:  `<script type="text/plain" data-consent="statistics">...</script>`
Exempt a script: add the attribute `data-cc-ignore`.

== Google Tag Manager ==

GTM is listed under Marketing by default, because a container can load
anything. Inside GTM, use each tag's consent settings, or the custom event
`clrc_consent_update` with the dataLayer variables `clrc_statistics`,
`clrc_marketing` and `clrc_preferences`.

== Shortcodes ==

`[clear_consent_settings label="Cookie settings"]`  link that reopens the dialog
`[clear_consent_id]`                                the visitor's consent ID
`[clear_consent_cookies]`                           the cookie list as a table

Any link to `#cookie-settings` also opens the dialog.

== JavaScript ==

`ClearConsent.has('statistics')`  true or false
`ClearConsent.get()`              { id, version, choices } or null
`ClearConsent.open()`             open the dialog
`document.addEventListener('clrc:consent', e => e.detail.choices)`

== PHP filters ==

`clrc_block_patterns`       array of category => patterns
`clrc_config`               banner configuration sent to the browser
`clrc_is_frontend_request`  return false to skip the banner on a request
`clrc_log_rate_limit`       consent records accepted per minute (default 240)

== Order of events ==

When a choice is applied: (1) Google Consent Mode and the WP Consent API get
the new state, (2) the dataLayer event `clrc_consent_update` is pushed,
(3) allowed embeds, pixels and scripts are released, scripts in page order,
(4) the DOM event
`clrc:consent` fires.

== The consent log ==

Records are what the visitor's browser reported: consent ID, choices, the
policy version shown, the page path and the time. The endpoint is open to
anonymous visitors, so a record shows a choice was submitted, not who submitted it.
Administrators can delete every record for one consent ID from the log
screen, for example to honour an erasure request; this cannot be undone.
No IP address is written to the log. For flood protection a salted hash of
the address is held for about two minutes. Limits: 20 records a minute per
client and 240 a minute per site (filters `clrc_log_rate_limit_per_client`,
`clrc_log_rate_limit`, `clrc_client_ip`). Logging is best effort; add a
firewall rate limit on /wp-json/clear-consent/ for busy sites.

== Changelog ==

= 1.4.3 =
* The plugin has its own icon on the Updates screen.

= 1.4.2 =
* The privacy policy URL can be a path on the site, such as /privacy/.
* Text fields no longer stick out of the settings card on narrower screens.

= 1.4.1 =
* "Check again" on the Updates screen now finds a new version straight away.

= 1.4.0 =
* Tracking pixels placed in the page as images are held back until consent.
  Common pixel addresses (Meta, LinkedIn, X, Pinterest, Reddit and others)
  are built in, including inside <noscript>.
* New cookie list, shown to visitors under each category and as a table with
  the [clear_consent_cookies] shortcode.
* The Close, Consent ID and cookie table labels can be changed.

= 1.3.0 =
* Settings can be exported to a file and imported on another site.
* New versions install from the Plugins screen, from GitHub releases.
* The page cache is cleared once after each update.

= 1.2.2 =
* The "Cookie settings" button is now a small cookie icon that shows its
  label on hover and keyboard focus. Settings > Appearance > Button style
  switches back to text.

= 1.2.1 =
* Blocker reads the page tag by tag: very large inline scripts no longer
  switch blocking off, and holding back embed code stored inside a script
  or attribute no longer breaks its quotes.
* Older JavaScript types such as application/x-javascript are now blocked.
* Trackers hidden by an unclosed script in a comment, or by a line break in
  the address, are now blocked.
* Log: malformed requests are refused and no longer raise the "could not be
  saved" warning.
* WordPress.org can no longer offer an unrelated plugin as an update.

= 1.2.0 =
* Settings screen redesigned: sections, switches, a live banner preview and a
  help tooltip beside every option.
* Consent log: pagination above and below the table, clearer search.

= 1.1.1 =
* Consent log: delete every record for one consent ID, for erasure requests.

= 1.1.0 =
* Blocking no longer switches off for a category that is unticked.
* Blocker handles ">" inside attribute values and checks exact attribute names.
* A live script or iframe carrying data-consent is now gated, not exempted.
* Consent signals are sent before scripts are released; scripts replay in page order.
* An embed loaded with "Load content" is blocked again when the visitor rejects.
* Withdrawal cancels scripts still waiting to run.
* Log: strict validation, records the policy version shown, relabels
  contradictory entries, drops exact repeats, per-client flood limit,
  reports failed writes.
* Builder exemption limited to users who can edit posts.
* All settings are sanitised on every save. Consent cookie is read strictly.
* Network installs: clean-up job scheduled per site; uninstall covers all sites.

= 1.0.1 =
* Builder URL parameters no longer disable the banner for logged-out visitors.

== Known limits ==

* Image tracking pixels are blocked by address. One from a service that is
  not listed needs its address added to a pattern list. Pixels loaded from
  CSS, or by a lazy-load plugin that uses data-src, are not blocked.
* Scripts that other scripts inject at run time are only blocked if the
  script that injects them is blocked.
* Optimisation plugins that combine or delay JavaScript can hide a tracker
  inside a merged file. Exclude tracking scripts from combining.
* Lazy-load plugins that move an iframe's src to data-src bypass embed
  blocking; exclude those embeds from lazy loading.
* Withdrawing consent removes common first-party tracking cookies and
  reloads the page. Third-party cookies cannot be removed by any site.
* Inline module scripts are released in order but may finish out of order,
  as modules always run asynchronously.
* Multisite is handled per site but has not been tested on a network.
* The plugin does not scan the site for cookies or write your policy. Fill in
  the cookie list yourself and keep it up to date.
