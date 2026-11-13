=== Clear Consent ===
Requires at least: 6.3
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later

Lightweight cookie consent for GDPR and POPIA. Not suitable for sites that
serve Google ads to EU/UK visitors (those need a Google-certified CMP).

== What it does ==

* Opt-in banner with Accept all, Reject all and Customise given equal weight.
* Preferences dialog with Preferences, Statistics and Marketing categories.
* Holds back matching scripts and embeds until the visitor allows them.
* Google Consent Mode v2 (basic by default, advanced optional).
* Passes choices to the WP Consent API when that plugin is installed.
* Consent log with random ID, choices, policy version and time. No IP stored.
* "Raise policy version" button to ask every visitor again.
* Works with page caching: the HTML is the same for every visitor.

== Setup on each site ==

1. Install and activate. The banner is on straight away with safe defaults.
2. Settings > Clear Consent: untick categories the site does not use, set
   colours and wording.
3. Open the site in a private window. Before choosing, check the browser's
   cookie list and network tab: no analytics or marketing requests should
   appear. Accept, and check that they now do.
4. If something still loads before consent, add part of its script address
   to the matching pattern list.
5. Clear any page cache or CDN after changing settings.

== How blocking works ==

Scripts whose src or inline code contains a listed pattern are output as
`<script type="text/plain" data-consent="CATEGORY">` and re-created in the
browser after consent. Matching iframes lose their src and show a placeholder.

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

== Known limits ==

* Scripts that other scripts inject at run time are only blocked if the
  script that injects them is blocked.
* Optimisation plugins that combine or delay JavaScript can hide a tracker
  inside a merged file. Exclude tracking scripts from combining.
* Lazy-load plugins that move an iframe's src to data-src bypass embed
  blocking; exclude those embeds from lazy loading.
* Withdrawing consent removes common first-party tracking cookies and
  reloads the page. Third-party cookies cannot be removed by any site.
* The plugin does not write your cookie policy. List the cookies each
  category sets in your privacy policy.
