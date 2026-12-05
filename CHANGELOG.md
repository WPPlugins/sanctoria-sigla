# Changelog

## 1.0.2 — 28 November 2026

* The settings location is now consistently Settings > Sanctoria Sigla in the readme, matching the admin menu label.
* Documented external services in the readme: Google Fonts, and Bunny Fonts or WordPress.com fonts when those are already in use. Clarified that the privacy-scan domain list is detection-only and is never contacted.
* On WordPress 6.9 or later, font rewriting uses the core template enhancement output buffer. On older versions the plugin still starts its own buffer and now closes that buffer on shutdown.
* "Check pages" no longer clears the leftover-font warning when page fetches fail. If pages cannot be checked, the warning stays and the settings screen says so.

## 1.0.1 — 21 November 2026

* Renamed to Sanctoria Sigla – Local Fonts & Privacy. The plugin folder and text domain are now `sanctoria-sigla`. The plugin header name and readme title match.
* The admin menu title is “Sanctoria Sigla.” The menu slug stays `sigla` (Settings → Sanctoria Sigla, URL `options-general.php?page=sigla`) so existing settings links keep working.
* Internal prefixes, option names and the `uploads/sigla` font folder are unchanged.

All notable changes to Sigla are listed here.

## 1.0.0 – 2026-11-13

- Initial release: scan-first hosting of Google Fonts (css and css2), Bunny Fonts and WordPress.com fonts; test mode, publish and revert; font-display, preload, unload and subset controls; leftover warnings; privacy scan; conflict notices; cache purge; `SIGLA_DISABLE` emergency constant; font library with a Google Fonts browser (bundled catalog, server-side previews, all-or-nothing downloads), registered in the block editor, Elementor, Astra and GeneratePress; `sigla_get_local_fonts` filter for other plugins.
