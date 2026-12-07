# IOF XML Results

A WordPress plugin that parses **IOF XML 3.0 `ResultList`** files stored in the WordPress Media Library and renders orienteering **Results** and **Split times** tables.

## Features

- **IOF XML 3.0 `ResultList` support**: Parses classes/courses, runner placements, statuses (`OK`, `MP`, `DNF`, `DNS`, `DSQ`, `OT`), finish times, time behind leader, SI card numbers, cumulative/leg splits, split rankings, additional punches (`status="Additional"`), and course Ideal Times.
- **Gutenberg block & Shortcode**: Embed via the **IOF XML Results** block or `[iofxmlresults]`.
- **Per-course cumulative time toggle**: Each course's split-times table includes a **Hide cumulative times** / **Show cumulative times** button.
- **Optional Radio-Oracle publication**: Select a matching event-page JSON to show published categories, points, punch labels, split places and championship awards. The Media Library accepts XML and JSON.
- **Database caching & upgrade reset**: Caches parsed results in `<wp-prefix>-iofxmlresults` keyed by `(plugin_version, file_key)` (the file location and its course-order settings), and clears all rows when the plugin is upgraded.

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
3. Leave **Results layout** on **Classic tables** to keep the original presentation, or choose **Searchable results** for class standings with expandable splits. Existing posts keep their saved display.
4. For a prescribed course, choose **Fixed order**. Readers can compare two runners at the same numbered control and see the course ideal. For Score-O or radio, choose **Competitor-selected order**. Each runner’s route shows the direction, time and class place of each comparable leg. Published places and points come from the XML. For SI-Droid’s verified Score/Penalty pair, the points column also shows the net used in its native standings. A radio export without points shows the route and time.
5. Use **Show Results Tables** and **Show Split Times Tables** independently. For a mixed event, specify the exceptions in **Class order overrides**, counting classes from 1 in XML order.

### Optional Radio-Oracle publication

With **Searchable results** selected, open **Radio-Oracle publication and event files**. Choose the event page’s `data/public-results.json` from the Media Library. The XML and JSON must agree on the event name and the local scheduled date and time. A matching publication supplies the complete standings in its own order, including its category headings, point totals, punch labels, leg places and any awards. For Eno 2m, the XML lists 10 entrants and the publication lists 8 results across 3 categories.

Removing the JSON restores the XML standings. If the file is missing, malformed, from another race, or lacks the event identity and published-category format, visitors see the XML results and editors see the reason. Radio-Oracle’s final-results export can also be named `public-results.json`. Use the event-page format described above.

Choose any existing printable HTML, splits PDF, splits CSV and course-diagram images for the same event. The display links to the selected public Media Library files. WordPress site upload permissions apply to each file type. When a selected publication fails validation, its supplemental links are hidden.

### 3. Shortcode
Use `[iofxmlresults id="123"]` or `[iofxmlresults file="https://example.com/wp-content/uploads/2026/11/results-IOFv3.xml"]`.

| Attribute | Default | Description |
| :--- | :--- | :--- |
| `id` | `0` | Media Library attachment ID of the `.xml` file. |
| `file` | `""` | Media Library URL or path relative to `wp-content/uploads`. |
| `show_results` | `true` | Set to `false` to hide the summary Results tables. |
| `show_splits` | `true` | Set to `false` to hide the Split times tables. |
| `layout` | `classic` | Use `modern` for searchable results. |
| `course_order` | `fixed` | In the searchable layout, use `any` for competitor-selected order. |
| `class_orders` | empty | Per-class exceptions such as `2=fixed, 3=any`. |
| `publication_id` | `0` | Matching Radio-Oracle event-page JSON attachment for the searchable layout. |
| `printable_id`, `pdf_id`, `csv_id` | `0` | Optional attachment IDs for the event’s printable HTML and split reports. |
| `diagram_ids` | empty | Comma-separated course-diagram image attachment IDs. |

For example, `[iofxmlresults id="123" layout="modern" course_order="any" class_orders="2=fixed"]` uses competitor-selected order for every class except the second. When WordPress resolves the XML to a Media Library attachment, the results header includes the original file.

For a paired radio event, use `[iofxmlresults id="123" layout="modern" course_order="any" publication_id="456"]`. The course-order setting applies to the XML view.

## Database Caching & Upgrades

- Parsed data is cached in `<wp-prefix>-iofxmlresults` keyed by `plugin_version` and `file_key`.
- The XML content hash is checked on every render. A validated JSON publication is cached for up to one day using both files’ content hashes and the parser format version. A corrected or removed attachment takes effect on the next plugin render, including replacements at the same path.
- Upgrading the plugin (`upgrader_process_complete` or a new `IOFXMLRESULTS_VERSION` on `plugins_loaded`) truncates `<wp-prefix>-iofxmlresults` so cached runs are reset.
