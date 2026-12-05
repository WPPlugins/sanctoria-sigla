=== Sanctoria Sigla – Local Fonts & Privacy ===
Contributors: sanctoria
Tags: google fonts, local fonts, gdpr, privacy, performance
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Host the Google Fonts your site uses on your own server, add new ones from the full catalog, and see outside services. Settings > Sanctoria Sigla.

== Description ==

Sigla keeps your site's type on your site. It finds the web fonts your theme and plugins load from Google Fonts, Bunny Fonts and the WordPress.com font CDN, downloads them to your own server, and serves them from there. Visitors' browsers stop sending their IP address to a font CDN, and the page has fewer outside connections to make.

Sigla does nothing when you activate it. It waits until you click "Scan & host fonts", then shows the result to administrators only (test mode) until you click Publish.

= Find =

* Google Fonts `css` and `css2` APIs, including variable fonts and italics
* Bunny Fonts (`fonts.bunny.net`) and the WordPress.com / Jetpack font CDN (`fonts-api.wp.com`). They serve the same public fonts, but they are still outside requests, so Sigla hosts them too
* Fonts loaded as enqueued stylesheets, `<link>` tags, `@import` and `@font-face` rules in the page, and loose font files
* Leftover `preconnect`, `dns-prefetch` and `preload` hints that point at a font host
* Adobe Fonts are detected and reported, never downloaded: their license does not allow self-hosting
* Fonts that Porta Pro or Veila Pro already serve from your site are recognized as local and left alone

= Host =

* WOFF2 files, fetched with a modern browser profile so Google returns the current, split-by-language files
* Saved in `wp-content/uploads/sigla/`, so upload CDNs and URL filters keep working
* Every download is checked before it goes live. If a download fails, the font keeps loading from its original host and the previous good copy stays in place. Sigla never publishes an empty stylesheet
* Common page caches and page-builder CSS caches are cleared after hosting (WP Rocket, LiteSpeed, W3 Total Cache, WP Super Cache, WP Fastest Cache, WP-Optimize, FlyingPress, SiteGround, Kinsta, Elementor, Divi, Beaver Builder, Bricks, Oxygen, Avada)

= Control =

* `font-display` for the hosted fonts (swap by default)
* Automatic preload of the first regular text face, plus any family you tick
* Unload families, weights and styles you do not use, and drop language subsets you do not need. Nothing is dropped unless you choose it
* An inventory of what was found, what is now local, and a "Check pages" button that confirms no font requests remain
* A warning in Settings and, optionally, in the admin bar when a theme or plugin update adds a font that is not hosted yet

= Font library: add new Google Fonts =

* Browse the full Google Fonts catalog (about 1,960 open-source families) on the new Font library tab: search, filter by category and character set, sort by popularity or name
* Previews are cut on your server and cached there, so even the admin screen never loads anything from Google in your browser
* Pick weights, italics and character sets, click "Add to site", and Sigla downloads the WOFF2 files to `wp-content/uploads/sigla/library/`. Each family is added all-or-nothing: if one file fails, nothing changes
* "Your fonts" lists everything you added, with its size and the CSS to use it, and a Remove button
* Added fonts appear in the block editor and Site Editor font list, in Elementor's font list (in their own group, replacing Elementor's Google entry of the same name so Elementor stops calling Google for it), and in the Astra and GeneratePress Customizer font lists. The stylesheet loads on the front end and inside the editors
* No API key, no account, and no third-party helper: the catalog ships with the plugin and the files come straight from Google to your server

= Privacy scan =

One click lists every outside service your front end contacts, not only fonts: Gravatar, the emoji script, YouTube, Vimeo and Google Maps embeds, reCAPTCHA, Font Awesome and other CDN files, analytics and advertising tags, chat widgets and more, with a plain-language note for each. The font items are fixed by Sigla. Everything else is listed for your information only; Sigla does not block other services.

= Safe by design =

* Scan first, test mode, Publish, and one-click Revert (optionally deleting the downloaded files)
* Emergency off switch in `wp-config.php`: `define( 'SIGLA_DISABLE', true );`
* Conflict notices when another local-fonts feature is on (OMGF, Local Google Fonts, WP Rocket, Perfmatters, Autoptimize, LiteSpeed, Elementor, Divi, Astra, Kadence), telling you which toggle to turn off
* No ads, no account, no tracking, nothing phoning home. The only outbound requests are your server fetching font CSS and files from the official font hosts when you click Scan, add a font, or open a preview in the font browser

A separate Pro add-on (sold independently, not required) adds weekly re-scans with email alerts and automatic hosting, a compliance report (PDF and printable page), deep detection inside theme and plugin stylesheets, page-builder caches, JavaScript font loaders, Material Icons and the Font Library, subsetting by site language, WOFF2 conversion, unused-weight cleanup, metric-matched fallback fonts to reduce layout shift, measured before/after speed numbers, multisite and settings import/export, uploading your own font files (WOFF2, WOFF, TTF, OTF) into the font library, and white-label. Paid licenses are a one-time purchase: Sigla Pro ($20, one site, three years of updates), Sigla Pro Trinity ($50, three sites, lifetime updates), or Sigla Pro Infinity ($99, unlimited sites, lifetime updates). The free plugin does not lock any of its own features behind a license.

== Installation ==

1. Upload the `sanctoria-sigla` folder to the `/wp-content/plugins/` directory, or install the plugin through the Plugins screen.
2. Activate Sigla. Nothing on the site changes yet.
3. Go to Settings > Sanctoria Sigla and click "Scan & host fonts". Sigla downloads the fonts and switches to test mode: only administrators see the local fonts.
4. Browse a few pages while logged in, click "Check pages", then click Publish.

== Frequently Asked Questions ==

= Does Sigla make my site GDPR compliant? =

No plugin can promise that. Sigla stops visitors' browsers from requesting font files from Google, Bunny and WordPress.com, which is the issue the Munich Regional Court ruled on in January 2022. Your site may use other services that need consent or a privacy notice; the privacy scan lists the ones it can see. Please confirm your obligations with your own legal adviser.

= Why do I still see requests to Google inside a YouTube video or a map? =

Embedded iframes (YouTube, Vimeo, Google Maps, reCAPTCHA) load their own fonts from inside the embed. Sigla cannot change another website's page without breaking it. The privacy scan lists these embeds so you can decide about consent or a click-to-load placeholder.

= Can Sigla host Adobe Fonts (Typekit)? =

No. Adobe's license does not allow redistributing the files. Sigla detects Adobe Fonts and tells you, but leaves them in place.

= Some fonts are still loaded from Google. Why? =

Free Sigla sees fonts in the page HTML and enqueued stylesheets. Fonts that are imported from inside a theme or plugin CSS file, injected by JavaScript (Web Font Loader), or used as icon fonts (Material Icons) are listed by "Check pages" but need Sigla Pro, or a setting in the theme or plugin that loads them. Sigla never removes a stylesheet it cannot replace.

= Something looks wrong. How do I turn Sigla off? =

Click Revert on the Overview tab, or add `define( 'SIGLA_DISABLE', true );` to `wp-config.php`. Either way, the original font requests come back on the next page load. If you use a page cache or CDN that Sigla cannot clear, purge it after reverting.

= Where are the font files stored? =

In `wp-content/uploads/sigla/` (`fonts/` for the font files, `css/` for the generated stylesheets, `library/` for fonts you added on the Font library tab, `previews/` for the browser's small preview files). On multisite, each site uses its own uploads folder. Revert can delete the hosted theme fonts and never touches your font library; uninstalling the plugin always deletes everything.

= Is self-hosting Google Fonts allowed? =

Yes. Almost all Google Fonts are under the SIL Open Font License or the Apache License, which allow hosting them on your own site for personal and commercial use. Sigla keeps the original family names. This is not legal advice.

= Does Sigla slow down my site? =

No. Sigla serves the stored local stylesheets. It does not re-scan pages on each visit; the narrow front-end filter only replaces known font URLs.

= Can I add a Google Font my theme does not use yet? =

Yes. Open Settings > Sanctoria Sigla > Font library, search for the family, choose the weights and character sets, and click "Add to site". The files are stored on your server and the family shows up in the block editor, Elementor, and supported theme font lists. Visitors' browsers never contact Google for it.

= Does the font browser load fonts from Google in my browser? =

No. The catalog ships with the plugin, and each preview is a tiny file your server cuts from Google once (only the letters of the sample line) and caches in `wp-content/uploads/sigla/previews/`. Your browser only loads files from your own site.

= Can I upload my own font files? =

Uploading WOFF2, WOFF, TTF and OTF files is part of the optional Pro add-on. Fonts you upload with Pro stay in your library and keep working if Pro is later removed.

= Is there a Pro version? =

Yes. The optional add-on is sold separately as a one-time purchase: Sigla Pro ($20, one site, three years of updates), Sigla Pro Trinity ($50, three sites, lifetime updates), or Sigla Pro Infinity ($99, unlimited sites, lifetime updates). The free Sigla plugin stays complete and does not need a license key.

= How do I remove all traces of the plugin? =

Deactivate and delete the plugin. Uninstall removes its settings and the `wp-content/uploads/sigla/` folder.

== External services ==

Sigla does not send visitor data to third parties. The front end serves font files from your own server. Outbound requests happen only from your WordPress server, and only when an administrator runs a scan, hosts or adds fonts, or opens a preview in Settings > Sanctoria Sigla.

= Google Fonts =

When you click "Scan & host fonts", add a family on the Font library tab, or open a font preview, Sigla requests stylesheets and font files from fonts.googleapis.com and fonts.gstatic.com (the Google Fonts CSS API). Those requests include the font family and variant (weight, style, and character set) in the URL, along with your server's IP address and a browser-like user agent so Google returns WOFF2 files. Visitors' browsers never contact Google for fonts Sigla has hosted or added; those files are served locally.

Google's terms of service: https://policies.google.com/terms
Google's privacy policy: https://policies.google.com/privacy
Google Fonts API terms: https://developers.google.com/fonts/terms

= Bunny Fonts and WordPress.com fonts =

If a scan finds fonts already loaded from Bunny Fonts (fonts.bunny.net) or the WordPress.com font CDN (fonts.wp.com, fonts-api.wp.com), "Scan & host fonts" downloads those stylesheets and files the same way, so they can be served locally. This also happens only when an administrator clicks that button. Your server's IP address and user agent are sent with those requests.

Bunny.net terms of service: https://bunny.net/tos/
Bunny.net privacy policy: https://bunny.net/privacy/
WordPress.com terms of service: https://wordpress.com/tos/
Automattic privacy policy: https://automattic.com/privacy/

= Privacy scan domain list =

The privacy scan looks at HTML from your own pages and compares script, stylesheet, and embed URLs against a built-in list of known third-party hosts (Google tags, Meta, Stripe, chat and CRM widgets, and others listed in the plugin). That list is only used to detect and label services already present on the site. Sigla never connects to those services.

Scan, "Check pages", and the privacy scan also fetch sample URLs on this same WordPress site. Those requests stay on your site.

== Screenshots ==

1. Overview: scan, test mode, publish, and the font inventory.
2. Fonts tab: font-display, preload, unload and subsets.
3. Privacy tab: every outside service the front end contacts.
4. Font library: browse Google Fonts with local previews and add them to your site.

== Changelog ==

= 1.0.2 =
* The settings location is now consistently Settings > Sanctoria Sigla in the readme, matching the admin menu label.
* Documented external services in the readme: Google Fonts, and Bunny Fonts or WordPress.com fonts when those are already in use. Clarified that the privacy-scan domain list is detection-only and is never contacted.
* On WordPress 6.9 or later, font rewriting uses the core template enhancement output buffer. On older versions the plugin still starts its own buffer and now closes that buffer on shutdown.
* "Check pages" no longer clears the leftover-font warning when page fetches fail. If pages cannot be checked, the warning stays and the settings screen says so.

= 1.0.1 =
* Renamed to Sanctoria Sigla – Local Fonts & Privacy. The plugin folder and text domain are now `sanctoria-sigla`. The plugin header name and readme title match.
* The admin menu title is “Sanctoria Sigla.” The menu slug stays `sigla` (Settings → Sanctoria Sigla, URL `options-general.php?page=sigla`) so existing settings links keep working.
* Internal prefixes, option names and the `uploads/sigla` font folder are unchanged.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.2 =
Fixes review items: consistent Settings > Sanctoria Sigla path, documented external services, a properly closed output buffer, and leftover warnings that stay if page checks fail.

= 1.0.0 =
Initial release of Sigla.
