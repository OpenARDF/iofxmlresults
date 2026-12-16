# IOF XML Results

Publish race results in WordPress using the organizer’s **IOF XML 3.0 ResultList** file. Visitors can see the standings and the time a runner took between checkpoints. Add the optional **CourseData** file to draw the course and available competitor routes.

## Guides

| Guide | Start here |
| --- | --- |
| [Event Director’s Guide](docs/event-director-guide.md) | [Post your results](docs/event-director-guide.md#post-your-results) · [Settings by event type](docs/event-director-guide.md#choose-a-results-layout) · [Check visitor access](docs/event-director-guide.md#choose-what-visitors-can-see) |
| [WordPress Administrator’s Guide](docs/wordpress-administrator-guide.md) | [Install or upgrade](docs/wordpress-administrator-guide.md#install-the-plugin) · [Protect older uploads](docs/wordpress-administrator-guide.md#protect-older-uploads) · [Recover an original](docs/wordpress-administrator-guide.md#recover-an-original-or-correct-a-mistake) |
| [Developer Reference](docs/developer-reference.md) | [Shortcode examples](docs/developer-reference.md#shortcode-reference) · [Options and defaults](docs/developer-reference.md#shortcode-attributes) · [Theme and terrain integrations](docs/developer-reference.md#theme-and-terrain-integrations) |

To put the Event Director’s Guide on your site, add a **Shortcode** block with `[iofxmlresults_doc file="event-director-guide.md"]`. Use `[iofxmlresults_doc]` to start at the [guide index](docs/website-developer-guide.md). [Check the page and download](docs/wordpress-administrator-guide.md#show-the-guides-on-your-site) after installation.

**New to the sport?** Start with [race terms](docs/event-director-guide.md#a-quick-guide-to-race-terms). Then [download the practice files](docs/examples/practice-files.zip) and [follow the illustrated exercise](docs/event-director-guide.md#try-one-file-on-a-draft-post) on a draft page.

## Features

- Use the **IOF XML Results** block or a shortcode. Choose classic tables or searchable results with expandable splits.
- Compare times on a fixed course or follow each competitor’s chosen route in Score-O and radio orienteering. Use **Advanced** for exceptions in a mixed event.
- Draw course diagrams with magnetic north at the top, or choose true north. The plugin calculates the compass angle locally.
- Select a matching Radio-Oracle publication to use the organizer’s published list, points and awards.
- Keep original event files out of public downloads and decide separately whether to show timing card numbers or offer a copy of the standings.

## Requirements

- WordPress 5.8+
- PHP 7.4+ (tested with PHP 7.4 and 8.4) with `SimpleXML`, `libxml` and `filter`

## Installation

1. Back up the site’s database and uploads before replacing a plugin. For an evaluation package downloaded from GitHub Actions, unzip the outer file once to get `candidate.zip`. For a release, use `iofxmlresults.zip` directly.
2. Open **Plugins → Add Plugin → Upload Plugin**. Select the plugin ZIP, install it and activate **IOF XML Results**. For an upgrade, check the versions on the replacement screen.
3. If the site already has event files, [review older uploads](docs/wordpress-administrator-guide.md#protect-older-uploads). An upgrade leaves existing public files accessible.

To install from source, place the plugin in `wp-content/plugins/iofxmlresults/` with `iofxmlresults.php` directly inside that folder. Activate it in WordPress or run `wp plugin activate iofxmlresults`.

## Publishing and privacy

**Protect the originals.** A results file can contain more people than appear on the page, along with personal details such as dates of birth. A course file can link names or race numbers to routes. Either can identify event officials. Anyone with a public file address could see the whole export.

With the plugin active, use **Media → Add Media File**. For recognized results XML, CourseData XML and Radio-Oracle publication JSON, the plugin keeps the original in the WordPress database. The public file address serves a short placeholder with no event data. The stored copy is unencrypted, so restrict access to the database and backups. Review separate images, reports and filenames before uploading them. They can remain public.

**Choose what to publish.** Names, clubs, race numbers, times, scores, visits and routes may be visible. Each block has two independent switches in **Advanced**. Both default to off.

- **Show SI card numbers** displays the numbers on competitors’ timing chips where available. Ask permission first.
- **Allow sanitized XML download** creates a new file with the public standings. It still contains names. It excludes card numbers, personal IDs, bibs, clubs, coordinates, start times and splits. The download includes the complete standings even when a visitor filters the table.

**Check existing pages.** Have an administrator back up both the database and uploads. Under **Tools → IOF Results**, select each published post or page, choose **Review sources** and verify the list before clicking **Protect listed sources**. Old links to these files will return placeholders on every page that uses them. Clear saved page and file copies and test the old addresses while signed out. Administrators with editing access can use **Download original** in the Media Library, even after deleting a results page. [Full instructions for protection, recovery and rollback](docs/wordpress-administrator-guide.md#protect-event-sources).

## Usage

### 1. Upload an XML file
1. Ask the organizer for an IOF XML 3.0 `ResultList` file approved for publication.
2. With the plugin active, go to **Media → Add Media File** and upload it once. Older WordPress versions may say **Add New**. [Check the file link](docs/event-director-guide.md#check-the-file-link) while signed out.

### 2. Gutenberg Block
1. Start writing your post. Where you want the results, type `/iofxml` in a new paragraph and choose **IOF XML Results**. You can also click **+** and search for `IOF`. The same steps work on a page.
2. Click **Select XML File → Media Library**, choose the uploaded results file and click **Select**. The results appear in your post. To change the display, open **Settings → Block → XML Sources & Display**.
3. Leave **Results layout** on **Classic tables** for a traditional results sheet, or choose **Searchable results** to let visitors find names and open individual splits. A category is a group ranked together. The results file calls it a class.
4. In the searchable layout, start with **Course order → Detect order from XML**. Choose **Fixed order** if everyone follows the same sequence of checkpoints. Choose **Competitor-selected order** for courses where each runner picks the order. [How to read the times and scores](docs/event-director-guide.md#reading-the-numbers).
5. Use **Show Results Tables** and **Show Split Times Tables** independently. Under **Advanced**, each category corresponds to a class in the results XML file, numbered from 1 in file order. Enter `2=any` in **Control order by category** to let runners in the second category visit controls in any order.
6. Save the draft and choose **View → Preview in new tab**. Before publishing, [check the names, privacy switches and downloads](docs/event-director-guide.md#publish-a-real-event).

In the [Score-O example](docs/event-director-guide.md#try-a-fixed-course-or-score-o), type `53, 31` in **Filter results** to find ReviewB’s consecutive visits in that direction. Hover over an underlined **Leg place**, tap it or focus it and press Enter to compare ranked times in the same class. Press Escape or tap outside to dismiss the comparison. Runner diagrams appear beside splits when space permits and below them on narrow screens.

### Course diagrams from IOF XML

Select the matching **CourseData XML** under **Course diagrams**. The plugin can draw an overview for each course and show individual routes beside the splits. [Check how courses and coordinates are matched](docs/event-director-guide.md#why-a-runner-can-have-a-route-but-no-course-overview).

**Magnetic north up** is on by default for generated course diagrams and individual routes. The course caption shows the declination, for example **Magnetic north up (9.3°W)**. Turn the switch off for true north without a declination. The plugin evaluates the [NOAA World Magnetic Model](https://www.ncei.noaa.gov/products/world-magnetic-model) locally using the event date and the course center or a single available course position, without a network request. WMM2025 covers 2025 through 2029. Later dates use the declination for December 31, 2029. Once the model expires, the block editor prompts you to update the plugin. See [the guide to diagram orientation](docs/event-director-guide.md#which-way-is-north) for details.

**CourseData checks** appear only for people who can edit the post. An event mismatch leaves the entire ResultList intact. With a matching event, the plugin checks each class before aligning splits, ranking legs or adding maps. Missing or ambiguous courses and class-wide control conflicts leave that class on results alone. Check the named controls against the course as run. An unvisited optional control alone does not invalidate a course. On an any-order course, if the finishers visited all assigned controls between them, even a stray station punched by everyone stays out of the diagrams. The extra punches remain in the split details.

See [diagram types and supplied artwork](docs/event-director-guide.md#add-a-course-diagram), [radio route order, length and climb](docs/event-director-guide.md#how-the-radio-route-and-climb-are-chosen) and [supplying terrain elevations](docs/developer-reference.md#supply-terrain-elevations).

### Optional Radio-Oracle publication

With **Searchable results** selected, open **Radio-Oracle publication and event files**. Choose the event page’s `data/public-results.json` from the Media Library. The XML and JSON must agree on the event name and the local scheduled date and time. A matching publication supplies the complete standings in its own order, including its category headings, point totals, punch labels, leg places and any awards. For Eno 2m, the XML lists 10 entrants and the publication lists 8 results across 3 categories.

A selected publication controls who appears in this block, even if the layout changes. Check other blocks and reports separately. If the file is missing, malformed, incompatible or from another race, visitors see “Published results are temporarily unavailable.” The editor explains the problem. Select a matching event-page JSON. Replacing the main XML can clear the publication, so check the list of names before saving. Radio-Oracle’s final-results export can have the same filename. **Remove public results JSON** returns to XML standings, so first confirm that every XML entrant may be shown.

Choose any existing printable HTML, splits PDF, splits CSV and course-diagram images for the same event. The display links to the selected public Media Library files. WordPress site upload permissions apply to each file type. When a selected publication fails validation, its supplemental links are hidden.

### Radio-O competitor routes

Set **Results presentation** to **Radio-O — detect discipline**, **Radio-O Classic**, **Radio-O Foxoring**, or **Radio-O Sprint**. A matching public results JSON supplies the published standings. Select the matching **CourseData XML** to draw individual routes in the expandable split details.

For mixed events, choose **Radio-O — detect discipline** and **Detect order from XML**. The plugin checks each class separately. Without course or publication metadata, only competitor-selected classes with radio clues in the class or course name (Radio, ARDF, Foxoring, 2m or 80m) get radio standings. A band alone gives a generic Radio-O label. Fixed courses retain their comparisons and ordinary Score-O keeps its points. A radio class with a clear name and competitor-selected order can still have per-control points.

Use **Advanced → Results format by category** to set exceptions to the block presentation. For example, `1=classic, 2=fixed, 3=score, 4=sprint` sets four categories independently. Choose `radio` for generic radio-O or `foxoring` for Foxoring. Fixed and Score-O set the corresponding order. Radio defaults to competitor-selected order unless you specified an order. A matching publication keeps its own standings. Use the separate diagram controls to change an overview.

**Route order** includes recorded spectator (**Sp**) and beacon (**B**) punches. In Sprint it also shows timed visits to foxes on the other loop. Those visits stay marked as additional in the splits and score only when the fox is punched during its assigned loop. Route lines use the phase of the actual visit. Unrelated controls stay in the splits, while unmapped course controls leave gaps in the route diagram.

### 3. Shortcode

Use `[iofxmlresults id="123"]` in a Shortcode block, replacing `123` with the ResultList’s [Media Library attachment ID](docs/developer-reference.md#find-the-attachment-ids). See the [shortcode examples](docs/developer-reference.md#shortcode-reference) and [complete attribute table](docs/developer-reference.md#shortcode-attributes), including both privacy options.

## Database Caching & Upgrades

An upgrade clears the plugin’s saved results, publications and diagrams across the site. It leaves source files and page settings intact. [Check which other copies to clear](docs/wordpress-administrator-guide.md#what-wordpress-keeps-in-the-database) or see the [technical cache details](docs/developer-reference.md#cache-behavior).
