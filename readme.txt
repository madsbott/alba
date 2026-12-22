=== Alba Multilingual ===
Contributors: madsbott
Tags: multilingual, translation, language switcher, hreflang, xliff
Requires at least: 5.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.13.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Donate link: https://github.com/sponsors/madsbott

Lightweight multilingual plugin with language URLs, translation editor, XLIFF, translator role, per-language sitemaps and WPML import.

== Description ==

**Status: Beta.** The plugin has been tested in a test environment but not yet widely on live sites. Please try it on a copy first and make a database backup beforehand.

Alba makes a WordPress site multilingual without bloating it.

* Languages with directory URLs (`/en/`), default language without prefix, language switcher (block, shortcode, menu)
* Posts, pages, custom post types and taxonomies; translate them in the side-by-side translation editor (existing separate posts, e.g. from WPML, keep working)
* Strings (theme and plugin texts, site title, tagline, widget titles), .po import and export
* hreflang, canonical, og:locale and an XML sitemap per language (coordinated with Yoast SEO and Rank Math)
* XLIFF export and import for external translators
* "Translator" role, assignments with deadlines, "Needs review" status, email notifications
* Bulk actions for many posts at once
* Forms: Contact Form 7, WPForms, Gravity Forms, Fluent Forms
* Media: alt text, title, caption and description per language, optionally a different image per language
* Importer for existing WPML data (language assignments, translation groups, menus, media texts, string translations)
* Glossary, translation memory, change log

The interface is in English and ships with a German translation. Other languages can be added via translate.wordpress.org or a .po file.

= External services =

The "Automatic translation suggestions" feature is **off by default** (setting "Off") and only sends texts that you explicitly select for translation in the translation editor or the bulk actions. Depending on the setting, the text is sent to:

* **MyMemory** (api.mymemory.translated.net), operated by Translated S.r.l. — [Terms of service](https://mymemory.translated.net/terms-and-conditions), [Privacy policy](https://mymemory.translated.net/doc/privacy.php)
* **a LibreTranslate server** whose address you enter yourself (your own server or a provider of your choice)

The text to be translated and the language pair are transmitted. Please check before use that this is compatible with your data protection obligations (GDPR), especially for personal data.

The GitHub variant can additionally ask GitHub (api.github.com) for updates if you enter an update source there. This feature is not included in the wordpress.org version.

== Installation ==

1. Upload the plugin and activate it.
2. Under "Languages", add your languages and set the default language.
3. Open Settings > Permalinks and click "Save" once.
4. Under "Languages", choose the post types and taxonomies to translate.

= Moving from the GitHub version =

Install and activate this version. The GitHub copy (folder "alba") is deactivated automatically. Settings and translations are kept. Afterwards you can delete the GitHub copy; keep this version active while you do so, otherwise the data is deleted as well.

= Moving from "Mads Multilang" =

Alba replaces the earlier "Mads Multilang". Activate Alba (the old version is deactivated automatically) and do not delete the old version until everything has been checked. Settings and translations are kept.

= Moving from WPML =

As long as the WPML tables are still in the database, a "WPML import" item appears under "Languages". Do a dry run first, then the import. Make a database backup beforehand.

== Screenshots ==

1. Overview with languages, open texts and translation status.
2. Side-by-side translation editor with glossary and translation memory.
3. Strings: find and translate texts of your theme and plugins.
4. Settings: languages, content types, switcher, language detection, sitemap and cache.

== Frequently Asked Questions ==

= Is the plugin connected to WPML? =

No. The plugin is independent. "WPML" is a trademark of its owner and is only mentioned here to describe the import feature.

= Which form plugins are supported? =

Contact Form 7, WPForms, Gravity Forms and Fluent Forms. So far only Contact Form 7 has been tested; the other three are connected to the documented hooks and have not yet been checked on real installations.

= What happens when I delete the plugin? =

You decide under "Languages > Settings > Uninstall": remove data (with or without confirmation) or keep it. Your translation posts remain as normal content.

== Changelog ==

= 0.13.0 =
* New name: Alba Multilingual (text domain "alba-multilingual"). Settings, translations and template functions are unchanged
* Fixed: the buttons "Add language" and "Remove" in the settings did not work
* Only one copy of Alba runs at a time; activating another copy deactivates the first one, and deleting the inactive copy keeps the data
* Admin styles and scripts are loaded with the WordPress functions for it
* Preparations for the WordPress.org plugin directory (Plugin Check)

= 0.12.6 =
* "Create as separate post" is switched off: translations are created in the side-by-side editor. Existing separate posts, linking and the WPML import keep working. Developers can switch it back on with the filter "alba_allow_separate_posts"

= 0.12.5 =
* Fixed: links to translations created as a separate post (and to translated categories and tags) were missing the language directory in the admin area, in previews and on pages of another language

= 0.12.4 =
* Fixed: addresses that begin with the letters of the language code (e.g. /en/energy/) returned "page not found"
* Fixed: pages with the same slug in several languages (e.g. /team/ and /en/team/) returned "page not found" in one of them
* WPML import: the dry run now also counts languages that are not yet set up in Alba
* WPML import: "translation needs update" from WPML is now really kept as outdated
* WPML import: a repeated import no longer hides changes made to originals since the first import

= 0.12.3 =
* With a static front page, hreflang and the sitemap list the home page only in languages in which that page is translated

= 0.12.2 =
* Optional donation link (GitHub Sponsors) in the plugin list and readme

= 0.12.1 =
* Fixed a few labels that were not translatable ("Default", "missing", "Remove", "Start", "Cancel")
* Settings: the URL prefix explanation is one whole translatable sentence
* Code comments and the proofread English texts

= 0.12.0 =
* All internal names now use the prefix "alba_" instead of "mml_" (options, meta fields, hooks, functions, classes, CSS classes, translator role, log table)
* Existing data is migrated automatically once on the first page load after the update. Please make a backup before updating
* Theme functions renamed: alba_current_lang(), alba_get_translation(), alba_get_term_translation(), alba_switcher(); the shortcodes [mml_switcher] and [mml_string] keep working as aliases
* The filter "mml_theme_dropdown_arrow" is now "alba_theme_dropdown_arrow"; CSS classes "mml-..." are now "alba-..."

= 0.11.8 =
* Output escaping completed for all admin screens; sentences that were split around markup are now whole translatable texts
* Database queries documented and checked

= 0.11.7 =
* Security hardening: request data is sanitised and unslashed consistently, safe redirect for the language redirect, wp_parse_url
* Translator comments for all texts with placeholders

= 0.11.6 =
* Glossary: neutral example term in the input placeholder

= 0.11.5 =
* Strings: texts found in theme files can be added to the table with one click, even if the scan did not collect them
* Strings: higher limit for collected texts and a notice when it is reached

= 0.11.4 =
* Dropdown arrow: "Automatic" now follows the Salient option "header-dropdown-arrows" (value "inherit" counts as on)

= 0.11.3 =
* Strings: "Look for a specific text" shows where a text comes from (theme file, text domain or setting) and can translate texts typed into theme settings
* Dropdown arrow: the settings page lists the related theme options it found

= 0.11.2 =
* Fixed: automatic translation suggestions did not work in the translation editor (script error since 0.11.0)
* Strings: new "Find texts of your theme and plugins" panel with theme/plugin selection and a "Scan now" button
* Dropdown arrow: "Automatic" is more reliable and the settings page shows why an arrow is or is not shown

= 0.11.1 =
* GitHub updater now also finds pre-releases (beta) and accepts "owner/repo" as update source

= 0.11.0 =
* The interface is now in English (text domain `alba`), with a complete German translation

= 0.10.0 =
* The plugin is now called Alba (formerly Mads Multilang)
* New: forms (CF7, WPForms, Gravity Forms, Fluent Forms)
* New: per-language sitemaps, canonical and og:locale
* New: bulk actions, translator workflow, per-language media
* New: WPML importer
* The updater is optional (not included in the wordpress.org variant)

= 0.9.25 =
* "Translator" role

== Upgrade Notice ==

= 0.13.0 =
Fixes the "Add language" button in the settings. The plugin is now called Alba Multilingual.

= 0.12.6 =
New translations are created in the side-by-side editor only. Existing separate posts are kept.

= 0.12.5 =
Fixes "View page" links of translations created as a separate post.

= 0.12.4 =
Fixes "page not found" errors on translated pages and three problems in the WPML import. Recommended before importing from WPML.

= 0.12.3 =
Fixes hreflang and sitemap entries of the home page for languages without a translated front page.

= 0.12.2 =
Adds an optional donation link.

= 0.12.1 =
Small text and translation fixes.

= 0.12.0 =
Internal names changed from mml_ to alba_; data is migrated automatically. Make a backup first. Custom CSS using .mml-... classes must be changed to .alba-...

= 0.11.8 =
Hardening release, no feature changes.

= 0.11.7 =
Hardening release, no feature changes.

= 0.11.6 =
Minor text change.

= 0.11.5 =
Makes theme texts such as the Salient search placeholder translatable.

= 0.11.4 =
Fixes the dropdown arrow with Salient.

= 0.11.3 =
Makes it possible to translate texts typed into theme settings (e.g. a search placeholder).

= 0.11.2 =
Fixes the translation suggestions in the editor and makes finding theme texts easier.

= 0.11.1 =
Beta. Fixes update detection for GitHub pre-releases.

= 0.11.0 =
Beta. The admin interface is now English by default; German sites keep German text. Make a database backup before updating.
