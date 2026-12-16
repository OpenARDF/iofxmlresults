# Developer Reference

Use this reference with **IOF XML Results 1.2.5o** for shortcodes, theme styling, terrain data and cache behavior. For the block editor, see the [Event Director’s Guide](event-director-guide.md). For installation, source protection and recovery, see the [WordPress Administrator’s Guide](wordpress-administrator-guide.md).

[Examples](#shortcode-reference) · [All attributes and defaults](#shortcode-attributes) · [Setting precedence](#how-settings-interact) · [Theme and terrain integrations](#theme-and-terrain-integrations) · [Cache behavior](#cache-behavior)

## Display a guide

Use a [Shortcode block](wordpress-administrator-guide.md#show-the-guides-on-your-site) with `[iofxmlresults_doc]` for the index. To start at a guide, set `file` to `event-director-guide.md`, `wordpress-administrator-guide.md` or `developer-reference.md`.

Links between guides use the WordPress page’s permalink and an `iof_guide` value from a fixed list. The browser uses the section after `#` to scroll to the heading. Pictures and downloads come from the plugin’s `docs/` directory. Links on the same page and links to other sites keep their original addresses.

WordPress caches each rendered guide for up to 12 hours. The key includes the file path and modification time, the page permalink and the plugin’s documentation URL. A guide on one page can therefore link back to that page even if another page embeds the same guide.

## Shortcode reference

A **shortcode** is a line of text in square brackets that WordPress replaces with the results. Paste it into a **Shortcode** block, the Classic Editor or a page builder's shortcode field. Replace the sample attachment numbers with IDs from your Media Library.

```text
[iofxmlresults id="123"]
```

This displays classic standings and splits. The next example creates searchable radio results with CourseData, radio discipline detection and an organizer’s ideal route for the first category.

```text
[iofxmlresults id="123" layout="modern" presentation="radio" course_order="any" course_id="456" course_type="radio" ideal_orders="1=41 42 B"]
```

### Find the attachment IDs

WordPress gives each uploaded file a number called an **attachment ID**. The same attachment can serve several pages. To find the ID for a shortcode or image mapping, go to **Media → Library**, switch to **List view** and click the file's title to edit it. In an address ending with `post.php?post=123&action=edit`, the attachment ID is **123**. The number on a results *page's* edit screen belongs to the page.

Use IDs where possible. A URL must resolve to an attachment on this site, such as `[iofxmlresults file="https://example.com/wp-content/uploads/2026/11/results-IOFv3.xml"]` on example.com. A path relative to the uploads directory also works.

### More examples

| Goal | Shortcode |
| --- | --- |
| Find a registered attachment by its uploads path | `[iofxmlresults file="2026/11/results.xml"]` |
| Compare runners on a prescribed course | `[iofxmlresults id="123" layout="modern" course_order="fixed"]` |
| Show Score-O with a course diagram | `[iofxmlresults id="123" layout="modern" presentation="score" course_id="456" course_type="score"]` |
| Allow any order except in the second category | `[iofxmlresults id="123" layout="modern" course_order="any" class_orders="2=fixed"]` |
| Draw a radio course with true north up | `[iofxmlresults id="123" course_id="456" course_type="radio" magnetic_north="false"]` |
| Use the organizer’s published list with a matching course | `[iofxmlresults id="123" layout="modern" presentation="radio" course_id="456" publication_id="789"]` |

**Check privacy when editing a shortcode.** Replacing an ID by hand leaves the other attributes in place. Review both `show_cards` and `allow_xml_download` each time. Both default to `false`. With permission, `allow_xml_download="true"` offers a separate XML file containing all published names and standings, even if the visitor filters the list. [Check exactly what it includes](event-director-guide.md#choose-what-visitors-can-see).

### Shortcode attributes

| Attribute | Default | What to enter |
| --- | --- | --- |
| `id` | `0` | First XML attachment ID, usually the ResultList. A positive ID takes priority over `file`, including when that ID is stale. |
| `file` | empty | Alternative to an ID. Use a local Media Library URL or a path relative to uploads, such as `2026/11/results.xml`. The file must be a registered attachment. External URLs and absolute server paths are rejected. |
| `show_cards` | `false` | Display available SI card numbers with permission. |
| `allow_xml_download` | `false` | Offer sanitized standings XML with the results table. |
| `show_results`, `show_splits` | both `true` | Set either to `false` to hide that part of the display. |
| `layout` | `classic` | `classic` or `modern` (searchable). |
| `course_order` | `auto` | Detect the order from XML or choose `fixed` or `any` for searchable splits. |
| `presentation` | `auto` | Choose `fixed` or `score` for regular events. Use `radio` for detection or `classic`, `foxoring` or `sprint` for a specific radio format. |
| `class_presentations` | empty | Results format by category, such as `1=fixed, 2=score, 3=sprint`. |
| `show_additional` | `true` | Show extra punches in the XML splits. |
| `course_id`, `course_file` | `0`, empty | A second XML file, identified by Media Library number or local upload location. Either file can be the ResultList. |
| `class_orders` | empty | Control order by category, e.g. `2=any, 3=fixed`. |
| `course_data_id` | `0` | Older setting for adding diagrams to an existing results file. For a new XML pair, use `course_id`. |
| `magnetic_north` | `true` | Set to `false` to place true north at the top of generated diagrams with geographic positions. |
| `course_type` | `auto` | Diagram type. Choose `auto`, `regular`, `radio` or `score`. |
| `class_types` | empty | Diagram type by category, e.g. `1=score, 2=radio`. |
| `ideal_orders` | empty | Intermediate radio control IDs by category, e.g. `1=41 42 B`. |
| `class_diagrams` | empty | Diagram image ID by category, e.g. `2=456`, used with CourseData. |
| `publication_id` | `0` | Matching Radio-Oracle event-page JSON attachment. Selecting it uses the searchable layout and limits output to the publication. |
| `radio_publication_id` | `0` | Older setting for the selected publication. For new shortcodes, use `publication_id`. A saved selection under either name limits who appears. |
| `printable_id`, `pdf_id`, `csv_id` | each `0` | Attachment IDs for printable HTML, split results PDF and split results CSV, respectively. |
| `diagram_ids` | empty | Comma-separated gallery image IDs, e.g. `789,790`. See [image matching rules](event-director-guide.md#use-a-supplied-course-image). |

### How settings interact

- **Files.** Supply one ResultList. Use `course_id` or `course_file` to pair it with CourseData. The two XML inputs may be in either order. The older `course_data_id` adds diagrams separately. After a move, update stale IDs, URLs and upload paths. Check for a positive ID before debugging a `file` value.
- **Publication.** Use `publication_id` for the matching Radio-Oracle event-page JSON. It takes precedence over `radio_publication_id`. Use one name per shortcode. A valid selection uses the publication’s categories and standings in the searchable layout. A missing or invalid selection hides results and related downloads. Removing it may expose additional XML entrants. [Check the matching rules](event-director-guide.md#add-radio-oracle-results-and-event-files).
- **Presentation.** `layout="classic"` selects traditional tables. `presentation="classic"` selects Radio-O Classic. Radio and Score-O presentations enable searchable results. Use `layout="modern"` explicitly for searchable controls, category overrides and supplementary files.
- **Order.** `course_order` sets the default for searchable splits. `class_orders` sets exceptions. A global `presentation="fixed"` or `presentation="score"` replaces those orders with fixed or competitor-selected order respectively. To mix the two, use `class_presentations`. A category format of `fixed` or `score` sets its corresponding order. A radio category defaults to competitor-selected order if none is specified.
- **Category numbers.** The `class_*` keys and `ideal_orders` use the original ResultList order, starting at 1 for the first `<ClassResult>`. Check them again after replacing the XML. A publication can reorder or omit categories and supplies its own standings.
- **Diagrams.** `course_type` and `class_types` change the drawing. The results presentation and order control the splits. For `ideal_orders`, include every intermediate ID, repeated visits and any assigned beacon. The plugin adds the start and finish. [How radio routes are chosen](event-director-guide.md#how-the-radio-route-and-climb-are-chosen).
- **North.** The default `magnetic_north="true"` also applies to older shortcodes with no explicit setting. Local grids and uploaded images keep their original alignment. [Model coverage and fallback](wordpress-administrator-guide.md#maintain-magnetic-north).

## Theme and terrain integrations

### Style the results

Add rules to your theme's custom CSS or child theme so a plugin update preserves them. Scope rules to `.iofxmlresults-modern` for searchable results, `.iofxmlresults-container` for classic tables and fixed-course comparison tables, and `.iof-course-diagram` for course figures. For example, this changes the accent used for clickable competitor names in the searchable layout.

```css
.iofxmlresults-modern {
    --iof-accent: #215e40;
}
```

Check long names and split tables on a narrow screen. Verify that keyboard focus stays visible on runner names and underlined leg places. Test classic tables and searchable results on the same page to catch styles that affect both layouts.

### Supply terrain elevations

If your site has elevation samples, supply them through the WordPress filter `iofxmlresults_leg_profiles`. In a site-specific plugin, use `add_filter( 'iofxmlresults_leg_profiles', 'my_course_profiles', 10, 5 )` and define `my_course_profiles( $profiles, $event_name, $race_number, $course_name, $visits )`. Each visit includes its IOF control ID and coordinates. Return the profiles indexed by origin ID and destination ID, with at least two successive numeric elevations in meters for each directed leg.

For example, assigning `$profiles['41']['42'] = array(100, 112, 105);` supplies 12 m of climb from 41 to 42. If the return leg follows the same terrain in reverse, its samples would be `array(105, 112, 100)`, giving 7 m of climb. Supply real samples for the appropriate event, race and course, and return existing profiles for other courses. Complete coverage along the selected route enables climb and effective length. Complete coverage for all candidate legs lets automatic routing optimize effective length. While this filter is registered, the plugin rebuilds the diagram on each render to pick up terrain changes.

## Cache behavior

- Parsed data is cached in `<wp-prefix>-iofxmlresults` keyed by `plugin_version` and `file_key`.
- The XML content hash is checked on every render. A validated JSON publication is cached for up to one day using both files’ content hashes and the parser format version. A corrected or removed attachment takes effect on the next plugin render, including replacements at the same path.
- Upgrading the plugin (`upgrader_process_complete` or a new `IOFXMLRESULTS_VERSION` on `plugins_loaded`) truncates `<wp-prefix>-iofxmlresults` so cached runs are reset.

The reset also clears the plugin’s publication and diagram transients. Protected originals live in attachment metadata. For external caches and the administrator’s manual reset, see [what WordPress keeps in the database](wordpress-administrator-guide.md#what-wordpress-keeps-in-the-database).
