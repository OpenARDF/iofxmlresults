# WordPress Administrator’s Guide

Use this guide to install and maintain **IOF XML Results 1.2.5o**. For help uploading a race and choosing the display, give editors the [Event Director’s Guide](event-director-guide.md). For shortcodes and theme changes, see the [Developer Reference](developer-reference.md).

| I need to… | Start here |
| --- | --- |
| Set up a new site | [Install the plugin](#install-the-plugin) and [test a sample](#verify-the-installation) |
| Upgrade a site with results | [Back up the site](#update-move-or-remove-the-plugin), [check caches](#what-wordpress-keeps-in-the-database) and [review older uploads](#protect-older-uploads) |
| Investigate a public file or a name that should be private | [Correct the exposure](#recover-an-original-or-correct-a-mistake) and [protect the original](#protect-event-sources) |
| Replace or delete a file | [Check where it is used](#change-or-delete-a-media-library-item) |
| Handle a model expiry warning | [Maintain magnetic north](#maintain-magnetic-north) |

**Before each upgrade**, back up the WordPress database and uploads folder together. A protected original lives in the database. The file at the public address may contain only a short message. Upgrading clears temporary copies of results and diagrams. Older public files remain public until you protect them.

## Install the plugin

1. Check for WordPress 5.8 or later and PHP 7.4 or later with SimpleXML, libxml and filter. Check the installed version under **Plugins → Installed Plugins**.
2. Get the plugin ZIP from the maintainer. For a GitHub test build, unzip the downloaded package once and keep the inner `candidate.zip` intact. For a release, use `iofxmlresults.zip` directly.
3. In WordPress, choose **Plugins → Add Plugin → Upload Plugin**, select the plugin ZIP and click **Install Now**. Activate the plugin for a new installation. For an upgrade, check the old and new versions before choosing **Replace current with uploaded**. [WordPress installation help](https://wordpress.org/documentation/article/manage-plugins/#upload-via-wordpress-admin)

On older sites, **Add Plugin**, **Add Media File** and **Add Page** may be called **Add New**. The illustrated examples use WordPress 7.1.5.

To install from source, place the plugin in `wp-content/plugins/iofxmlresults/` with `iofxmlresults.php` directly inside that folder. Activate it in WordPress or run `wp plugin activate iofxmlresults`.

### Verify the installation

1. Confirm that **IOF XML Results** is active. On a test site, use the [one-file exercise](event-director-guide.md#try-one-file-on-a-draft-post). Check for seven entrants and open one runner’s splits.
2. In **Media → Library**, copy the address of the uploaded practice XML. Open it in a private window while signed out. Expect only `<PrivateIOFSource/>`. As an administrator, use [Download original](#recover-an-original-or-correct-a-mistake) and confirm you can retrieve the full file.
3. If you upgraded a site, [review the older files](#protect-older-uploads) separately. Automatic protection applies to new, recognized uploads.

## Show the guides on your site

1. Edit the page where event directors look for instructions. Keep any club-specific steps at the top.
2. Add a **Shortcode** block and enter `[iofxmlresults_doc file="event-director-guide.md"]`. To start with the index of all three guides, use `[iofxmlresults_doc]` instead.
3. Save the page. Open it as a reader and follow a link to another guide. It should open on the same page at the section you chose. Use your browser’s **Back** button to return.
4. Open [the first exercise](event-director-guide.md#try-one-file-on-a-draft-post) and download the practice ZIP. The plugin includes the guides, pictures and practice files, so you can update them together by updating the plugin.

If a link opens the wrong guide after an update, clear the page cache. If your site saves whole pages, ask your host to keep separate copies for different values of `iof_guide` or exclude this page from the cache.

## Update, move or remove the plugin

1. **Prepare.** Record the active plugin version and the results you expect on a known page. Download any originals needed for recovery. Back up both the database and uploads. Restrict access to those backups.
2. **Update or move.** For an upgrade, [install the replacement ZIP](#install-the-plugin). For a move, restore both parts of the backup together. If the Media Library assigned different attachment numbers, reselect the files in each block or [update the shortcode IDs](developer-reference.md#find-the-attachment-ids).
3. **Refresh and check.** [Clear saved page and file copies](#what-wordpress-keeps-in-the-database) and [review older uploads](#protect-older-uploads). Open the known page while signed out. Verify the expected names and winner, a runner’s splits, a course diagram and any enabled downloads. Check the original file addresses as well.

**Upgrading from 1.2.5h or earlier.** Existing blocks and shortcodes with no saved north setting now use **Magnetic north up** by default. WordPress may have omitted the old default even if you previously turned the switch off. Check any diagrams that need to stay aligned with true north.

- **Before reverting to an earlier version**, download the originals. Versions before 1.2.5l cannot read protected sources. Restoring only the earlier plugin can leave results unavailable. Test the recovery on a private copy of the site first.
- **Deleting a results page** leaves the Media Library items in place. An administrator can still recover a protected original through the library.
- **Uninstalling the plugin** removes its cache table and plugin settings. It preserves the original files stored with Media Library items. Download any needed originals first because the plugin supplies the recovery button.
- **Permanently deleting a Media Library item** removes its stored original and clears the plugin’s saved results. It affects every page that uses the file. Check other copies and backups under your site’s retention policy.

### What WordPress keeps in the database

A **cache** is a saved copy that makes a later visit faster. This is why you might still see an old result after correcting it. There are two places to check.

**Which caches does an upgrade clear?** When WordPress updates this plugin or the plugin detects a version change, it clears the prepared results, publications and diagrams for **all events on this site**. It rebuilds each as needed, so the first visit may take longer. The page settings, attachments and protected originals remain. An upgrade cannot remove old copies of pages or files saved by browsers or hosting services.

| Saved copy | How to refresh it |
| --- | --- |
| Results, publications and diagrams prepared by this plugin | **Tools → IOF Results → Clear results caches** clears these for every event on the site. The plugin rebuilds them from the sources on the next visit. It leaves the page settings and originals alone. |
| Finished pages or files saved by a browser, hosting provider or content delivery network (CDN) | Clear the affected pages **and file addresses** through the site’s cache controls or ask your host. The plugin cannot clear these copies. Check again in a fresh private window. |

The plugin checks that the original is still readable and its contents match before reusing saved results. These working copies can contain competitor details, including fields you do not display. Removing a page or switching off the plugin can leave them in place.

## Protect event sources

**Why protect a file if the results are public?** Anyone with the web address of an ordinary upload may be able to open the whole file, even if the page has no download button. The file can contain details you never intended to publish.

| Original file | What a direct download could reveal |
| --- | --- |
| Results XML | Extra entrants, card numbers and, in some exports, [birth dates or contact details](https://github.com/international-orienteering-federation/datastandard-v3/blob/master/IOF.xsd#L433-L458). |
| CourseData XML | [Course assignments](https://github.com/international-orienteering-federation/datastandard-v3/blob/master/IOF.xsd#L3513-L3555) can link someone’s name, entry ID or bib to a course. Both XML files can also identify [event officials](https://github.com/international-orienteering-federation/datastandard-v3/blob/master/IOF.xsd#L700-L714). |
| Radio-Oracle publication JSON | The full set of exported fields, including information the results table may leave out. |

The two [privacy switches in Advanced](event-director-guide.md#choose-what-visitors-can-see) control what appears on the page and in its optional standings download. Neither switch protects the original file. Conversely, protecting that file still lets visitors read and copy the published names and results.

### What happens when you upload a file

1. With the plugin active, use **Media → Add Media File**. The plugin checks file size and looks inside the file for a supported results list, course description or Radio-Oracle publication. This checks the format. You still need to check the names, data and publishing permissions. A filename ending in `.xml` or `.json` alone is insufficient.
2. For a recognized file, WordPress keeps the original in the database, in a private record attached to the Media Library item. The usual public file address returns a small **placeholder**. This is a short message with no results or personal details.
3. When someone opens the results page, the plugin checks the attachment, reads the stored data and builds the tables and drawings. Anyone opening the file address directly gets the placeholder. For XML, it looks like `<PrivateIOFSource/>`. For JSON, it looks like `{"privateIOFSource":true}`.

When it saves the file, the plugin also records a short code calculated from the contents. It checks that code when reading the file to detect damage or changes. **The database copy is not encrypted.** Someone who can read the database or a backup may be able to read the original. Restrict that access. Keep a private copy of the organizer’s files and back up both the database and uploads. A backup of the uploads folder alone may contain only placeholders.

**What stays outside this protection?** Filenames and Media Library descriptions may be visible. Reports, printable pages and images keep their own public addresses. Other plugins may accept unrelated XML or JSON under the site’s existing rules. An upload that succeeds under those rules might still be public. Check the file address while signed out. Files copied to the server by hand or through another import tool can bypass these checks. Review those files separately.

WordPress’s privacy policy guide includes suggested wording for the site. Adapt it to the results, reports, access and retention practices you actually use.

### Protect older uploads

An upgrade does **not** move existing public files automatically. Changing an old download link can affect several pages, so an administrator chooses which files to protect.

1. Back up the WordPress database and uploads. Check who relies on direct file links. Once protected, the same links return placeholders everywhere that file is shared.
2. Open **Tools → IOF Results**. Choose a published results post or page and click **Review sources**. Check the names and attachment numbers. The list covers results blocks and shortcodes directly on that item. Check other pages, shared blocks, draft uploads and imports separately.
3. If every file already says **Protected**, there is nothing to change. Otherwise, if you intend to protect **every file in the list**, click **Protect listed sources**. The plugin reads back and verifies its database copy before replacing each eligible public file. The attachment number stays the same. Check the status of **each row**.

| Status | What to do |
| --- | --- |
| **Protected** | WordPress found the placeholder and verified the stored original. Try **Download original** as an administrator and check the public address while signed out. |
| **Review public file** | Treat it as publicly accessible. If protection fails, check the format and ask the site maintainer to check file permissions. |
| **Unavailable** | The plugin cannot check the file. Verify its Media Library entry and location. This status gives no assurance that another copy is private. |

**After protection**, [clear saved copies](#what-wordpress-keeps-in-the-database) of the pages and files. In a signed-out browser, open the results and paste an old file link into a new tab. Confirm the standings still work and the old address returns only the placeholder. If you can still see the original, check with the host before sharing the page.

An older Radio-Oracle file can be protected even if it lacks the result count or bib fields required for display. Ask for a current event-page export if the publication is rejected. Keep the selection in place until you can replace it safely.

### Recover an original or correct a mistake

- **Get the original.** In **Media → Library**, use list view and choose **Download original** for the file. The same action is available on **Edit Media** and in the source review. The plugin checks that the signed-in user can manage site settings and edit that attachment on every request. This is normally an administrator. A copied administrator link alone does not grant access.
- **Correct a result.** Get a corrected export and [replace the selection in every affected block](event-director-guide.md#correct-move-or-remove-files). Check the publication and both privacy switches before saving. Leave the old item in place until you have checked where else it is used.
- **An unintended name is visible.** Take the affected results out of public view while you correct them. Check separate reports and original file links too. Clear saved copies, then check again while signed out. You cannot recall copies people have already downloaded.

### Change or delete a Media Library item

Check every page, post, shared block and shortcode that uses the attachment. The Media Library’s **Uploaded to** column only tells you which item WordPress lists as its parent. Recover any original you need before making changes.

| Action | Effect and follow-up |
| --- | --- |
| Correct a file | Upload a new Media Library item and select it on the affected pages. Never overwrite a protected placeholder on disk. That could put the replacement in public storage and leave the earlier original in the database. |
| Rename or move the actual XML file | An ID-based block follows the change if WordPress knows the new file location. A rename on the server alone leaves WordPress looking at the old path. Repair the media reference or reselect the file. Update any shortcode that uses an old URL or literal path. |
| Move a ResultList to Media Trash on a site that offers it | The plugin stops displaying that attachment. Clear page and CDN caches and check the public view. |
| Permanently delete the upload, or lose the file on disk | Every block using that ResultList loses its source and shows an error. A newly uploaded file with the same name gets a new ID. An unavailable second XML can also stop the whole block. Reselect it, or remove its selection and verify the results before saving. Older blocks that use CourseData only for diagrams can still show standings. A missing publication hides the results until the selection is corrected. A missing optional report drops out of the downloads. |

## File checks and limits

Use files in this site’s Media Library that WordPress stores on the same server. The plugin checks that a file belongs to the uploads folder before reading it. A link to another website or a path to an arbitrary server file will not work. For a public result, avoid files attached to a draft, private or password-protected parent page. An editor’s preview may have more access than a visitor.

The plugin limits the size and complexity of files to keep a single event from consuming too many server resources. Each XML or publication JSON file can be up to 4 MiB. Ask the organizer to split a large event if the XML exceeds 2,000 competitors, 200 categories or 30,000 recorded visits. Further limits apply to individual courses and runners.

Ask for a standard UTF-8 IOF XML 3.0 export. The plugin rejects XML with document type declarations or special processing instructions. If an upload fails, ask for a fresh export and check the site’s upload rules. Renaming an unrelated file will not convert it.

If the site moves uploads to cloud storage and removes the local files, the plugin may report that a selected XML attachment is unavailable. Check the local file, its Media Library entry and the server’s read permissions. Restore the registered copy or have the editor select a new local upload. Keep any protected placeholder paired with its database record.

## Maintain magnetic north

The plugin uses a built-in World Magnetic Model (WMM) to estimate magnetic declination, the angle between compass north and true north, without sending any coordinates to an outside service. The coordinates of one point on the course are enough to estimate declination. When several points are available, the plugin averages their positions, counting each control ID once. It uses the event date and that location to calculate one angle for the course and all its routes. Only the displayed value is rounded. If the results lack a date, it checks CourseData and then uses today’s date, with a note in the editor. Geographic diagrams use true north for invalid dates, dates before 2025 or an unreliable magnetic field.

A single geographic position can supply the declination. To orient the drawing, the plugin needs at least two distinct geographic positions. A local map grid keeps its original alignment. See [the editor’s guide to diagram captions](event-director-guide.md#which-way-is-north).

**When the model expires.** WMM2025 covers January 1, 2025 through December 31, 2029. The plugin uses the event date within that period. For any later date, it uses the declination at the course location on December 31, 2029. That estimate may become less accurate over time. This also applies when both XML files omit the date and today falls after expiration.

Starting January 1, 2030 (UTC), look for a warning beside **Magnetic north up** in **Course diagrams**. Install a version of IOF XML Results that includes a newer World Magnetic Model when available. The plugin keeps its model offline. Editors can see when an event uses the fallback date. Visitors see only the diagram and its normal caption.

## Troubleshooting

| Symptom | Action |
| --- | --- |
| An old file link still serves personal data | Restrict access to that file, [review its protection status](#protect-older-uploads) and clear saved copies of the file address with the host. Check for duplicate uploads. |
| The editor sees results but visitors cannot | Check the page visibility, the attachment’s parent and [local file access](#file-checks-and-limits). Check the publication selection before changing any files. |
| Corrected results still look old | [Clear results caches](#what-wordpress-keeps-in-the-database), then clear any saved page and file copies with the host. Verify the attachment numbers in the block or shortcode. |
| Only the placeholder remains after a move | Restore the matching database backup, including the Media Library records. If that is unavailable, upload a private backup of the original through WordPress and reselect it on affected pages. |
| A course or category looks wrong | Check the editor’s [publishing troubleshooting table](event-director-guide.md#troubleshooting) before replacing any uploads. |
