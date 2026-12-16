=== IOF XML Results ===
Contributors: mibanescu
Tags: orienteering, iof-xml, results, splits
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Display IOF XML 3.0 results, splits and course diagrams for orienteering, Score-O and radio orienteering.

== Description ==

This is evaluation version 1.2.5o. The stable tag identifies the last published release.

Ask the organizer for an IOF XML 3.0 ResultList approved for publication. The plugin builds a results table from that file. Choose **Searchable results** so visitors can find a name and open the runner’s split times, the times between checkpoints.

* Add the matching CourseData XML to draw the course. A category is a group of competitors ranked together. Several categories can run the same course.
* On a fixed course, everyone visits the checkpoints in order. In Score-O, runners choose their route for points. In radio orienteering, they use receivers to locate transmitters called foxes.
* Generated diagrams use magnetic north when possible. Turn off **Magnetic north up** to use true north. The plugin estimates the angle locally, keeping the course coordinates on your site.

== Installation ==

1. Back up the WordPress database and uploads. Under **Plugins → Add Plugin → Upload Plugin**, install the plugin ZIP and activate **IOF XML Results**. If updating an existing site, review the older uploads as described below.
2. Use **Media → Add Media File** to upload each event file separately. Older WordPress menus may say **Add New**. Start writing your post. Where you want the results, type `/iofxml` in a new paragraph, pick **IOF XML Results** and click **Select XML File**. Open **Media Library**, choose the ResultList and click **Select**. Under **Settings → Block**, use **Course diagrams** for the optional course file.
3. If the organizer supplied a Radio-Oracle event-page JSON file, set **Results layout** to **Searchable results**. Then open **Radio-Oracle publication and event files** and select that publication. This controls who appears in the block.
4. Save the draft and choose **View → Preview in new tab**. Check the names and results against the organizer’s approved list. Review the two switches under **Advanced**. After publishing, check the post and any downloads in a signed-out browser.

== Guides included with the plugin ==

To show the Event Director’s Guide on your site, add a Shortcode block with `[iofxmlresults_doc file="event-director-guide.md"]`. Use `[iofxmlresults_doc]` for the index. Visitors can follow links between guides and download the practice files on the same site.

* Event Director’s Guide (`docs/event-director-guide.md`) covers uploads, settings by event type, privacy and illustrated practice exercises.
* WordPress Administrator’s Guide (`docs/wordpress-administrator-guide.md`) covers installation, upgrades, caches, source protection and recovery.
* Developer Reference (`docs/developer-reference.md`) lists shortcode examples, all options and defaults, theme styling and terrain data.

== What visitors can see ==

People can copy published names, clubs, race numbers, times, points and routes. Both of these options are off by default.

* **Show SI card numbers** displays the numbers on electronic timing chips. Ask permission before showing them.
* **Allow sanitized XML download** creates a separate standings file. It omits card numbers, personal IDs and split records. It still includes names. A name search does not restrict the download.

If a selected publication stops working, this event’s results and links are hidden. Select a matching event-page export. Removing the selection can expose everyone in the XML. Check again after changing files.

== Protecting event files ==

Results XML can include birth dates or contact details. CourseData can link names or bibs to courses. Both files can identify officials. A public file address can reveal more than the results page.

With the plugin active, recognized results XML, course XML and publication JSON uploaded through **Media → Add Media File** go into the WordPress database. Anyone opening the usual file address gets a small placeholder with no results. The database copy is unencrypted. Limit access to the database and backups. File names, optional reports and pictures may still be public.

**Older files can stay public after an upgrade.** An administrator should back up the database and uploads, then follow these steps for each published results post and page.

1. Open **Tools → IOF Results**, select the post or page and choose **Review sources**. This lists files used directly by its results blocks and shortcodes.
2. Check the whole list before selecting **Protect listed sources**. Existing links to these files will return placeholders wherever the files are shared. Confirm that each row says **Protected**.
3. Clear saved copies of the pages and files with your host. Check the old file addresses while signed out. People may still have copies they downloaded earlier.

To recover a protected file, an administrator with permission to edit it can use **Download original** in Media Library list view. Deleting the results page or uninstalling the plugin leaves the stored original with the attachment. Download it before removing the plugin, deleting the attachment or reverting to a version before 1.2.5l. Those older versions cannot read protected files.

== Changelog ==

= 1.2.5o (evaluation) =
* Fixed practice ZIP downloads and links between guides displayed with the documentation shortcode.
* Added searchable standings, Score-O and radio routes, category settings, CourseData diagrams and offline magnetic north.
* Protected source uploads, made cards and sanitized downloads optional, and preserved publication selections when a file is missing or invalid.
* Added migration for published posts and pages and original file recovery in the Media Library.

= 1.1.0 =
* Added column headers to summary results tables.
* Added per-course Hide/Show cumulative times toggle above each split-times table.
* Added unit tests and GitHub release packaging workflow.

= 1.0.2 =
* Set Plugin URI to GitHub repository and hardened upgrade table cleanup.

= 1.0.0 =
* Initial release.
