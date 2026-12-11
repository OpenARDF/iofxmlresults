=== IOF XML Results ===
Contributors: mibanescu
Tags: orienteering, iof-xml, results, splits
Requires at least: 5.8
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Parses IOF XML 3.0 ResultList files from the WordPress Media Library and renders orienteering results and split-times tables.

== Description ==

IOF XML Results reads IOF XML 3.0 `ResultList` files stored in the WordPress Media Library and renders summary results tables and split-times tables (with per-course cumulative time toggles, rankings, additional punches, and ideal times).

Features:

* Parses IOF XML 3.0 `ResultList` files (`OK`, `MP`, `DNF`, `DNS`, `DSQ`, `OT`).
* Gutenberg block (`IOF XML Results`) with a Media Library `.xml` picker.
* `[iofxmlresults]` shortcode supporting attachment IDs, URLs, or file paths.
* Per-course **Hide cumulative times** / **Show cumulative times** toggle above each split-times table.
* Caches parsed results in `<wp-prefix>-iofxmlresults` keyed on plugin version and file location, clearing all cached rows on plugin upgrade.

== Installation ==

1. Upload the `iofxmlresults` folder to `/wp-content/plugins/` (or upload `iofxmlresults.zip` via **Plugins -> Add New -> Upload Plugin**).
2. Activate **IOF XML Results** through the **Plugins** menu in WordPress.
3. Upload your IOF XML 3.0 `ResultList` file to the **Media Library** and embed it using the **IOF XML Results** block or `[iofxmlresults id="..."]`.

== Changelog ==

= 1.1.0 =
* Added column headers to summary results tables.
* Added per-course Hide/Show cumulative times toggle above each split-times table.
* Added unit tests and GitHub release packaging workflow.

= 1.0.2 =
* Set Plugin URI to GitHub repository and hardened upgrade table cleanup.

= 1.0.0 =
* Initial release.
