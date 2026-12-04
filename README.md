# IOF XML Results

A WordPress plugin that parses **IOF XML 3.0 `ResultList`** files stored in the WordPress Media Library and renders orienteering **Results** and **Split times** tables.

## Features

- **IOF XML 3.0 `ResultList` support**: Parses classes/courses, runner placements, statuses (`OK`, `MP`, `DNF`, `DNS`, `DSQ`, `OT`), finish times, time behind leader, SI card numbers, cumulative/leg splits, split rankings, additional punches (`status="Additional"`), and course Ideal Times.
- **Gutenberg block & Shortcode**: Embed via the **IOF XML Results** block or `[iofxmlresults]`.
- **Per-course cumulative time toggle**: Each course's split-times table includes a **Hide cumulative times** / **Show cumulative times** button.
- **Media Library `.xml` upload support**: Enables `.xml` uploads in the WordPress Media Library.
- **Database caching & upgrade reset**: Caches parsed results in `<wp-prefix>-iofxmlresults` keyed by `(plugin_version, file_key)` (SHA-256 of `file_location`), and clears all rows when the plugin is upgraded.

## Requirements

- WordPress 5.8+
- PHP 7.4+ (tested with PHP 8.4) with `SimpleXML` and `libxml`

## Installation

1. Copy the `iofxmlresults` folder into `wp-content/plugins/` (or zip it and upload via **Plugins → Add New → Upload Plugin**).
2. Activate **IOF XML Results** in WordPress Admin (or via `wp plugin activate iofxmlresults`).
3. On activation, `<wp-prefix>-iofxmlresults` is created automatically.

## Usage

### 1. Upload an XML file
1. Export an IOF XML 3.0 `ResultList` file (such as `results-IOFv3.xml`).
2. In WordPress Admin, upload it under **Media → Add New**.

### 2. Gutenberg Block
1. Add the **IOF XML Results** block (under **Widgets**).
2. Click **Select XML File** to pick the uploaded `.xml` file from the Media Library.
3. Optionally toggle **Show Results Tables** or **Show Split Times Tables** in the block inspector.

### 3. Shortcode
Use `[iofxmlresults id="123"]` or `[iofxmlresults file="https://example.com/wp-content/uploads/2026/11/results-IOFv3.xml"]`.

| Attribute | Default | Description |
| :--- | :--- | :--- |
| `id` | `0` | Media Library attachment ID of the `.xml` file. |
| `file` | `""` | Media Library URL or path relative to `wp-content/uploads`. |
| `show_results` | `true` | Set to `false` to hide the summary Results tables. |
| `show_splits` | `true` | Set to `false` to hide the Split times tables. |

## Database Caching & Upgrades

- Parsed data is cached in `<wp-prefix>-iofxmlresults` keyed by `plugin_version` and `file_key`.
- Upgrading the plugin (`upgrader_process_complete` or a new `IOFXMLRESULTS_VERSION` on `plugins_loaded`) truncates `<wp-prefix>-iofxmlresults` so cached runs are reset.
