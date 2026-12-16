# Event Director’s Guide

Use SI-Droid or another scoring program to export your results as **IOF XML 3.0**. That one file is all you need to post the results and split times.

## Post your results

1. **Upload the results file** to the Media Library, just as you would a picture. Choose **Media → Add Media File**, pick the [results XML](#which-files-do-i-need) and [check the file link](#check-the-file-link).
2. **Start writing your post** as usual. When you get to the spot where you want the results, start a new paragraph, type `/iofxml` and choose **IOF XML Results**.
3. **Pick your file.** Click **Select XML File**, choose the file you just uploaded from the **Media Library** and click **Select**. The results should appear right there in your post.

That’s it for the usual results tables. You can leave the settings alone. Click **Save draft**, then **View → Preview in new tab**. [Check the names and results before you publish](#publish-a-real-event).

**Posting Score-O or radio results?** [See which settings to use](#choose-a-results-layout) so people can tap a name and see that runner’s splits.

**Have a course file too?** Upload it the same way. In the same block, open **Course diagrams**, click **Select CourseData XML** and pick that file. [Either file can go first](#add-a-course-diagram).

**Using Radio-Oracle’s published list?** [Select that file too](#add-radio-oracle-results-and-event-files) before you publish. It may leave out people listed in the XML.

**Want to try it first?** [Follow the illustrated example](#try-one-file-on-a-draft-post) with the practice files. If you’re new to orienteering, see [race terms](#a-quick-guide-to-race-terms).

### Create a results page

If your club keeps results on a page, open that page or choose **Pages → Add Page**. Type `/iofxml` in a new paragraph just as you would in a [post](#post-your-results). You can put several events on one page. Use a separate block for each event.

## Choose a results layout

Click anywhere in the results and open **Settings → Block → XML Sources & Display**. If you can’t select the block, open **Document Overview → List View** and pick **IOF XML Results**.

**Want to compare everyone at a glance?** Leave **Results layout** at **Classic tables** and **Results presentation** at **Use results layout**. Each group has a table of times between checkpoints, called **splits**. Read down a column to compare runners. Click **Hide cumulative times** to see just the time for each leg.

**Want to look up one runner?** Choose **Searchable results**. Visitors can type a name and click or tap it to see that person’s splits. This works particularly well for Score-O and radio events, where people often take different routes.

Once you choose **Searchable results**, you’ll see **Course order**. Here’s what to try for your event.

| Event | Results presentation | Course order | Check in the preview |
| --- | --- | --- | --- |
| Fixed-order course, where everyone follows the same sequence | **Use results layout** | **Fixed order** | **Course comparison** lines up the runners at each checkpoint. |
| Score-O, where runners choose checkpoints for points | **Score-O** | **Competitor-selected order** | Compare points and penalties with the organizer’s report. |
| Radio-O Classic | **Radio-O Classic** | **Competitor-selected order** | Open a runner and check the order of the transmitters visited. |
| Radio-O Foxoring | **Radio-O Foxoring** | **Competitor-selected order** | Check each runner’s transmitter visits against the splits. |
| Radio-O Sprint | **Radio-O Sprint** | **Competitor-selected order** | Check the two loops and the spectator checkpoint between them. |
| Regular and radio courses at one event, or several radio formats | **Radio-O — detect discipline** | **Detect order from XML** | Open one runner in each group and check the format. |
| Unsure of the order for a non-radio event | **Use results layout** | **Detect order from XML** | Ask the organizer whether runners had to follow a set sequence. |

**Have a Radio-Oracle publication?** Choose **Searchable results** and [select the event-page JSON](#add-radio-oracle-results-and-event-files). Its list determines who appears. Check the number of names against that list.

**Mixed events.** A category is a group ranked together. Blue might follow a fixed order while **80m 3** and **Radio Sprint** use radio standings. A name like **Sprint** alone could mean a foot race. Add the course file to help identify loops. If one group looks wrong, [set an exception for that category](#set-exceptions-for-one-category).

**Radio-O Classic** is a race format. **Classic tables** is a display choice. In **Foxoring**, runners use a map to reach each search area and a receiver to find the transmitter.

**Next steps** · [Publish and check](#publish-a-real-event) · [Diagrams](#add-a-course-diagram) · [Correct a file](#correct-move-or-remove-files) · [Troubleshooting](#troubleshooting)

## Which files do I need?

Ask the person who did the timing for the results file and a copy of the standings approved for publication. If you receive a ZIP, unzip it first. Upload each file separately. Use filenames without personal details.

XML and JSON are file formats that let programs exchange information. You can use the files as they are.

| Ask the organizer for | What it adds | What to check |
| --- | --- | --- |
| **IOF XML 3.0 ResultList** (required) | Names, places, times, scores and recorded visits | Is everyone listed approved for publication? A start list is a different file. |
| **IOF XML 3.0 CourseData** (optional) | The locations and order of the checkpoints for each course | Is it the version actually used on race day, with positions for every checkpoint? |
| **Radio-Oracle event-page JSON** (optional) | The organizer’s published standings, which may leave out some entrants | Ask for `data/public-results.json` from the event page. Check the expected number of names before publishing. |
| **Reports or pictures** (optional) | Extra downloads or a supplied course image | These files can be opened directly by anyone with their links. Review each one before uploading. |

**Unsure which settings fit the event?** Ask whoever set the courses or did the timing.

- Did everyone in each group have to visit the checkpoints in a set order, or could they choose the order? Were any groups different?
- Does the winner have the shortest time or the most points? If there are penalties, does the report already include them?
- How many names should appear, and who won each group? Are these results final or preliminary? Are there names or details we must leave out?

## Check the file link

A results file can include birth dates, card numbers or names missing from the approved standings. Even a course file can link names or bibs to courses. Check the results XML, course XML and any Radio-Oracle publication file separately.

Beside the upload, click **Copy URL to clipboard**. Paste the **file** address into a private browser window where you are signed out. For a protected XML file you should see only `<PrivateIOFSource/>`. A protected publication file shows `{"privateIOFSource":true}`. If the browser downloads a file, open it in a text editor to check. This short message means the public link hides the original. The block can still read the stored copy.

If you see actual event data, anyone with the file link may already be able to read it, even while your post is a draft. [Ask the administrator to protect it](wordpress-administrator-guide.md#protect-event-sources) before sharing the post. [See what to do if private details were exposed](wordpress-administrator-guide.md#recover-an-original-or-correct-a-mistake).

## Choose what visitors can see

**What can people see?** A protected file keeps the original export out of public view. People can still read and copy any names, clubs, bibs, times, scores, splits, awards and routes you put in your post. A search filter only changes the view.

Each block has two independent switches under **Advanced**. Both default to off, including on older blocks that have no saved choice.

| Switch | If you turn it on |
| --- | --- |
| **Show SI card numbers** | The results table shows timing card numbers where available. A card number could link a person’s appearances across events. Ask permission before displaying it. |
| **Allow sanitized XML download** | Visitors can save a newly generated copy of the displayed standings. It can include the event, categories, **names**, places, statuses, times and points. The results table must be on. |

“Sanitized” means certain fields have been left out. **People can still be identified by name.** The download omits personal IDs, card numbers, bibs, clubs, coordinates, start times and individual splits. Card numbers stay out even if they appear on screen. Searching for one name still leaves the full published standings in the download.

Changing the main XML, course file or publication in the block can turn these switches off again. Review them after each change. See [how the site protects originals](wordpress-administrator-guide.md#protect-event-sources).

**Example.** The [Eno practice XML](#practice-with-a-radio-event) contains 10 entrants. The organizer’s publication lists 8. Selecting that publication limits this block and its optional download to those 8. Another block using only the XML could still show all 10. Check every place where the event appears, including separate reports.

## Publish a real event

1. **Preview the post.** Look for the right event and date. Compare the names, number of people, winner and one runner’s splits with the approved results. If you added a course file, check the diagrams too.
2. **Check who’s listed.** If you’re using a Radio-Oracle publication, make sure it’s still selected. Changing the main XML can bring back everyone in that file. [Check both privacy switches](#choose-what-visitors-can-see). If a name should be left out, get a corrected file before publishing. Filtering the table won’t hide that person from other readers.
3. **Choose the post category your club uses for results.** For example, if your club lists results separately from news, open **Settings → Post → Categories**, check **Results** and leave **Latest News** unchecked. This controls where the post is listed. The categories in the results table are groups of competitors.
4. **Click Publish** and confirm if prompted. Click **View Post** and copy the address to share. For a page, use **View Page**. On an already published post or page, **Save** (or **Update**) makes your changes public.
5. **Try the link while signed out.** Check that the post appears where your club lists results. Open it on your phone as well. Check the names and any downloads. Try opening a runner’s splits in searchable results or clicking **Hide cumulative times** in the classic tables.

## A quick guide to race terms

- In orienteering, people use a map to find checkpoints called **controls**. A **course** specifies which controls to find and any required order. A **category** is a group of competitors ranked together. The XML calls it a **class**. Two categories can share the same course and have separate winners.
- A **punch** records a visit. Many runners use an electronic timing chip called an **SI card**. Its number identifies the card. A **bib** is the competitor’s race number. One person may use the same card at many events.
- A **leg** is the trip between two checkpoints. **Splits** show the time for each leg. If a runner reaches the first control at 3 minutes and the second at 8 minutes, that leg took 5 minutes. The **cumulative time** at the second control is 8 minutes.
- In **fixed-order orienteering**, runners follow a required sequence. In **Score-O**, runners choose which controls to visit to earn points, usually within a time limit.
- In **radio orienteering** (Radio-O or ARDF), competitors use a receiver to find hidden transmitters called **foxes**. **2m** and **80m** name radio bands. They do not describe course length. A **Sprint** can have two loops separated by a spectator checkpoint (**Sp**). The **finish beacon** (**B**) guides runners to the finish.

## Understand the standings and splits

**Show Results Tables** and **Show Split Times Tables** both start on. You can publish standings alone or splits alone. Leave at least one on to display course diagrams. In the searchable layout, **Clear filter** brings everyone back with their original places. Visitors can use the runner-name buttons with a keyboard. With JavaScript disabled, the selected tables and split details are already present on the page.

With **Competitor-selected order**, the plugin compares each trip from 31 to 42 with other trips from 31 to 42 in that group, even if the runners got there at different stages. A trip from 42 to 31 is a different leg.

### Reading the numbers

- In searchable Score-O results, enter `53, 31` or `53,31` in **Filter results** to find consecutive visits in that direction. In the [practice race](#try-a-fixed-course-or-score-o), this finds ReviewB. Open the runner’s splits. On browsers that support popovers, hover over an underlined **Leg place**, tap it or press Enter on it to compare times for that leg in the same class. Filtering the standings keeps the full comparison and any ties. Press Escape or tap outside to close it.
- A **punch** records a visit to a control. A **leg time** covers the trip from one control to the next. A **cumulative time** is the elapsed time from the start. A blank or dash can mean the export lacks the information needed to time or rank that leg.
- On a fixed course, **Ideal time** adds the fastest comparable leg for each visit and the finish. A complete set of leg times is needed for the total. Different runners may contribute the times. The **ideal route** on a radio diagram is a sequence of transmitters measured by distance.
- Unless a Radio-Oracle publication is selected, the results XML supplies places, status and points. Common status labels are **MP** (missing punch), **DNF** (did not finish), **DNS** (did not start), **DSQ** (disqualified) and **OT** (over time).
- A timing chip may record a visit to a checkpoint outside the assigned course. **Show Additional Punches** lets you show those extra visits in XML splits. With a matching course, unrelated controls stay off the route. In a radio Sprint, a visit to a fox on the wrong loop can still appear in the route, but it scores only on its assigned loop.
- For SI-Droid Event's standard Score-O export, the plugin shows **Net**, **Score** and **Penalty** when it can verify the deduction. For example, 60 points with a 10-point penalty gives 50 net. Other scoring formats keep the values and labels supplied by their exporter.

### Set exceptions for one category

The settings under **Advanced** use the order in the results file. Count categories from **1**. Each appears in the XML as `<ClassResult>`. For example, if the file lists Blue, Red and Sprint, **3** always means Sprint, even if the published page puts Sprint first. Ask the organizer for the file order if you are unsure.

If the XML leaves course order unclear, choose the most common **Course order**. Under **Control order by category**, enter `2=any` to let runners in the second category visit the controls in any order. Separate multiple entries with commas, as in `2=any, 3=fixed`.

To change a category heading and its results format, use **Advanced → Results format by category**. Enter `1=classic, 2=fixed, 3=score, 4=sprint` to show Radio-O Classic, a fixed course, Score-O and Radio-O Sprint in that order. You can also use `foxoring` or `radio`. A matching Radio-Oracle publication supplies its own standings. To change the drawing for one category, use **Advanced → Diagram type by category**.

Choosing `fixed` or `score` for a category also sets its order. For mixed orders, set **Results presentation** to **Use results layout** or **Radio-O — detect discipline**, then check each exception in the preview.

## Add a course diagram

1. Upload the **IOF XML 3.0 CourseData** file from Condes or another course-setting program, just as you uploaded the results. If you’re already writing your post, save the draft first. [Check the file link](#check-the-file-link).
2. Go back to your post. Click the **IOF XML Results** block and open **Settings → Block → Course diagrams**. Click **Select CourseData XML** and pick the other file from the Media Library. **Both files go in the same block.** If you started with the results, pick the course file here. If you started with the course, pick the results. The plugin can tell which is which.
3. Leave **Diagram course type** at **Detect from course data**, or choose a discipline from the table below. This setting controls the drawing. **Course order** under **XML Sources & Display** controls how runners' splits are compared.
4. Check the preview. One diagram appears just above the first results table for each matched course, in either layout. Classes sharing the same course and route share the drawing. A triangle marks the start, circles mark controls and a double circle marks the finish. Lines connect checkpoints directly. They do not trace the path through the woods. WordPress draws the diagram for you. When a runner’s route is available, it appears beside the splits if there is room and below them on narrow screens.

| Diagram course type | What the drawing and caption show |
| --- | --- |
| **Regular orienteering** | Lines join prescribed visits in order. Free-order visits are left unconnected. The caption uses the exported length and climb when supplied. For a determined route without an exported length, it can calculate a **Straight-line length**. |
| **Radio orienteering** | Lines show the ideal transmitter order through the assigned controls. Fixed checkpoints, such as a spectator control or Finish Beacon, stay in their prescribed positions. The caption lists the route and its horizontal length in meters, plus climb and effective length when available. |
| **Score-O** | The start, finish and controls appear with their exported point values where available. Controls stand alone. Each competitor chooses a route, so the diagram has no connecting lines or course-wide distance. |

### Which way is north?

**Magnetic north** is the direction a compass points. **True north** is the direction of the geographic North Pole. The angle between them is called **declination**.

Under **Course diagrams**, **Magnetic north up** is on by default. A caption such as **Magnetic north up (9.3°W)** means magnetic north is 9.3 degrees west of true north. **E** means east. The arrow reads **MN** on the course and each runner’s route. **True north up** shows an **N** arrow and omits the declination. To use true north, turn the switch off and save the page. Uploaded images keep their original orientation.

The plugin uses the event date and a course location to estimate one angle for the whole course. It keeps the coordinates on your site. If geographic positions or a reliable estimate are missing, look for a note in the editor. The drawing may use true north or keep the map’s original alignment. If the editor warns that the magnetic model has expired, ask the administrator to [check for an update](wordpress-administrator-guide.md#maintain-magnetic-north).

### Why a runner can have a route but no course overview

The overview needs a position for every assigned checkpoint. A runner’s diagram uses the checkpoints that person visited. For example, if Fox-2 is missing its position, a runner who skipped Fox-2 can still have a complete route. For a real race, get the correct position from the organizer.

If the preview reports missing positions, ask the organizer to export latitude and longitude for the start, controls and finish. The plugin needs at least two distinct geographic positions to orient a route. If the only location is a single point on a local grid, the editor can still show the calculated declination. The grid keeps its original alignment and has no north arrow because its orientation is unknown. Results and splits remain available even when the diagram cannot be drawn.

If you see **CourseData checks**, compare the two event names, IDs and start dates first. An event mismatch means the plugin ignores the entire course file. For the same event, check the listed classes and codes against the courses people actually ran. A missing or conflicting course leaves that class on the original results and splits. Other classes can still use their matched courses. Only editors see these messages. Ask for corrected exports before adding missing codes or changing course names.

**What the course setter needs to export.** The event names must match. Where both exports provide them, event IDs and scheduled starts must agree. Each results class needs one identifiable course, through a course name, ID or class assignment. A multi-race file needs an unambiguous race number. For an overview, include the start, finish and every assigned checkpoint in the same coordinate system. Latitude and longitude allow compass alignment. A complete local map grid can supply the drawing without a north arrow. A missing beacon position, duplicate control ID or choice of alternative controls can prevent that course from being drawn. Other complete courses can still appear.

### Use a supplied course image

With CourseData selected, open **Advanced → Diagram type by category** to change the kind of drawing for one group. For example, `1=radio, 3=score` draws a radio diagram for the first category and a Score-O diagram for the third.

To replace a drawing with an image, use **Diagram image ID by category**. Enter `2=456` to use Media Library image 456 for the second category. Find the image number in **Media → Library → List view**. Click the image title and look for `post=456` in the address.

In **Searchable results**, you can also use **Radio-Oracle publication and event files → Select course diagrams**. With CourseData selected, a gallery image replaces a drawing when its Media Library title matches the course name or when there is one image and one category. A PNG or JPEG works well. Sites that already allow SVG uploads can display simple static SVG shapes and text. Use PNG for artwork containing styles, links or other unsupported elements.

### How the radio route and climb are chosen

An entry under **Advanced → Ideal radio route by category** takes priority. Otherwise, a matching Radio-Oracle Classic publication can supply a recognizable ideal order. With neither, the plugin chooses the shortest route through each free-order section between its fixed checkpoints. It searches all possibilities exactly for up to 12 free visits per section. Larger sections use a route labeled **Estimated**.

Enter each intermediate **control ID** from CourseData in order, including repeat visits and the beacon if assigned. The plugin adds the start and finish. In `1=41 42 B`, the first `1` means “first category,” and `41`, `42` and `B` are control IDs. A second category can follow after a comma. Clear an entry to restore automatic or published route selection for that category. Editing an ideal order changes the diagram and its figures. Competitors' recorded punches and places come from the results file.

For an edited route, the plugin adds the horizontal GPS distance of each leg from start through finish. **Climb** is the sum of uphill gains along those legs. **Effective length** is horizontal length plus ten times the climb. A 2,000 m route with 30 m of climb therefore has an effective length of 2,300 m. To recalculate climb after an edit, the plugin needs terrain elevations along **every leg in the direction traveled**. Control altitudes alone can miss an entire hill between two controls. With incomplete data it displays horizontal length alone. A measured zero climb displays as 0 m.

A fixed or publication-supplied radio order can use the organizer's published course length and climb. When the plugin calculates a route of its own, the caption can list **Organizer’s course figures** separately so readers can tell which figures describe that route. Sites with terrain profiles can also compare alternative routes by effective length.

## Add Radio-Oracle results and event files

Choose **Searchable results**, then expand **Radio-Oracle publication and event files**. In Radio-Oracle's published event-page folder, look for **`data/public-results.json`**. If needed, upload it and [check its link](#check-the-file-link). Choose **Select public results JSON** and pick that upload from the Media Library. The final-results export can have the same filename. The event-page file contains the event name, local scheduled start and complete published categories. Its event name and local scheduled date and time must match the ResultList.

Your post now shows the publication's own categories, places, points, punch labels, split places and awards when supplied. The published list can have fewer people than the XML. The awards table omits personal IDs. The optional download follows the publication's standings. Selecting a publication always uses the searchable layout. Changing layouts leaves the publication in control of who appears.

**If the selected file stops working**, visitors see “Published results are temporarily unavailable.” The editor explains why. The plugin hides the affected results and download links so that someone omitted from the publication does not reappear from the XML. Select a current, matching event-page export. Only use **Remove public results JSON** if every XML entrant may be shown. Selecting or removing the publication in the block resets both privacy switches.

You can also select **printable HTML**, a **split results PDF**, a **split results CSV** and **course diagram images**. Ask the organizer for the finished files and select each in its own picker. They work with XML-only searchable results as well. These attachments remain public at their own URLs. Check their contents separately. WordPress upload permissions apply. The plugin checks file types and accepts only simple static markup for printable HTML. Use PDF if formatting is essential.

## Correct, move or remove files

WordPress gives each upload a number called an **attachment ID**. The block uses that number to find the file. Other posts and pages can use the same file. Upload a correction as a new item and [check its link](#check-the-file-link). Leave the old item in place until you have checked every post or page that uses it.

**Correcting the results?** Uploading a new file by itself won’t change your post. Note your current settings, then replace the file where you originally selected it. Use **Change XML File 1** for the first XML or **Course diagrams → Select CourseData XML** for the second.

**Check the other settings before saving.** Changing the first file resets the publication and several other settings. The second XML can stay selected. Verify that it still matches the event. Reselect the publication, reports and images. Check the diagram type, north setting, category settings, ideal routes and both privacy switches. **Preview the names before updating a live post.**

| Change | What to check |
| --- | --- |
| Correct the course or the publication | Replace the course where you selected it, usually under **Course diagrams**. Replace the publication under **Radio-Oracle publication and event files**. Check the course and number of published results before saving. The matching results XML can stay selected. |
| Change the Media Library title | The results block still finds the file by ID. The event title shown to visitors comes from the export. A gallery image matched by its title may need to be reassigned if you rename it. |
| Choose **Remove CourseData XML** or **Remove public results JSON** | If the course file is second, removing it takes away the diagrams. Check that you still have a results file selected. Removing the JSON displays all XML entrants. Check permission first. The files stay in the Media Library and the change applies to this block once saved. |
| Choose **Remove file** on the main XML, or remove the entire block | **Remove file** clears the main file and companion settings. The empty block prompts you to select XML in the editor and displays “No XML file specified.” if published. Remove the block itself if you want the results section gone. Other pages can still use those files. |
| Use **Attach** or **Detach** in the Media Library, or remove the results post or page | Attach and Detach change which post WordPress lists as the upload's parent. Select or clear the file **in the block** to change which results it shows. Removing the post or page leaves the uploads in the library. Visitors cannot use sources attached to a private, draft or password-protected parent. [WordPress Media Library guide](https://wordpress.org/documentation/article/media-library-screen/) |

Before deleting any upload, ask the site administrator to [check all the pages that depend on it](wordpress-administrator-guide.md#change-or-delete-a-media-library-item). If an unintended name appears, take the affected results out of public view and [ask for help correcting them](wordpress-administrator-guide.md#recover-an-original-or-correct-a-mistake).

## Troubleshooting

| What you see | What to check |
| --- | --- |
| I get a sign-in prompt when I share the link | A draft preview works for editors. For a public event, use **View Post** or **View Page** and copy that address. If the post is private, check who can view it with the site administrator. |
| Typing `/iofxml` doesn’t bring up the block | Start an empty paragraph in the WordPress block editor. You can also click **+** and search for `IOF`. If you’re still stuck, ask your site administrator whether **IOF XML Results** is active. |
| The file picker looks empty | Switch to **Media Library**, clear the search field and choose **All media items**. Check that you used the XML button for an XML file or the publication button for JSON. |
| The results block or one of its panels is missing | Confirm the plugin is active with your administrator, select the results block and open **Settings → Block**. The publication panel needs **Searchable results**. Diagram options appear after selecting CourseData. If your editor only accepts shortcodes, use the [shortcode reference](developer-reference.md#shortcode-reference). |
| “A ResultList XML file is required before results can be computed.” | Did you pick the course file first? That’s fine. Open **Course diagrams**, click **Select CourseData XML** and pick the results file. |
| “Select one ResultList and, optionally, one CourseData XML file.” | You’ve picked two files of the same kind. If you’re correcting results, [replace the earlier selection](#correct-move-or-remove-files). For a diagram, choose one results file and one course file from the same event. |
| “Expected IOF XML 3.0 ResultList” or “No class results found” | Check the export type with the organizer. Select the results export in **XML Sources & Display** and the course export in **Course diagrams**. A start list, entry list or empty export cannot supply individual results. |
| “A selected XML attachment is unavailable” or a URL cannot be resolved | Reselect the correct Media Library item. If it still fails, ask your administrator to [check the local copy](wordpress-administrator-guide.md#file-checks-and-limits). |
| “Published results are temporarily unavailable.” | Open the editor. Check the event name and start time. Select the current event-page JSON. Clearing the selection can reveal extra entrants. |
| A file link shows `<PrivateIOFSource/>` or `{"privateIOFSource":true}` | This is the expected public placeholder. To get the original, ask your administrator to [download the original](wordpress-administrator-guide.md#recover-an-original-or-correct-a-mistake). |
| Tables appear but a diagram is missing | Confirm the event identity, class-to-course assignment and GPS coordinates, including start and finish. If only one course is missing, check its assigned visits and any competing course definitions. Review the page while signed in as an editor for a file-level message. |
| The radio diagram shows markers and an ideal-order warning | Count the visits in this course. Enter each intermediate ID exactly, including repeated visits, and preserve fixed checkpoints. Clear the order to try the automatic route. |
| A changed radio route shows length alone | Ask whether terrain profiles exist for every directed leg of the new route. A single published climb or an altitude at each transmitter cannot give the climb on that route. |
| The published post differs from the editor preview | Save the post, open it signed out and ask the administrator to [refresh saved copies](wordpress-administrator-guide.md#what-wordpress-keeps-in-the-database). Check whether an attachment belongs to a private or draft page. Keep the originals protected. Visitors can read the page while the original stays protected. |
| A file is refused or a download is missing | Confirm the file type and upload permission with the administrator. Use a valid JSON export, a PDF in the PDF picker and an image type the site accepts. If a selected JSON fails validation, check the event identity and select the matching event-page export. |

## Practice with sample files

These examples use WordPress 7.1.5 with **IOF XML Results 1.2.5o**. You’ll need permission to upload files and write posts. On a page, the tab next to **Block** says **Page**. The results settings are the same.

[Test Forest](#try-one-file-on-a-draft-post) · [Fixed course or Score-O](#try-a-fixed-course-or-score-o) · [Radio event](#practice-with-a-radio-event)

### Try one file on a draft post

[Download the practice files](examples/practice-files.zip). If you see a file page, use its download button. Unzip the practice ZIP and start with **`fixture-results.xml`**. It contains the results for Test Forest, where everyone on a given course visits the checkpoints in the same order. Save the other four files for later.

1. **Upload** `fixture-results.xml` under **Media → Add Media File**. On older sites the menu may say **Add New**. Use **Copy URL to clipboard** to [check the file link](#check-the-file-link).
2. **Start a post.** Choose **Posts → Add Post**, give it a title such as *Practice Fixed* and write a line about the event. Press Enter and type `/iofxml` at the start of a new paragraph. Choose **IOF XML Results**. If it doesn’t come up, click **+** and search for `IOF`.

   ![Typing /iofxml below the event report brings up IOF XML Results in the WordPress editor.](images/insert-results-block.png)

3. **Choose the file.** Click **Select XML File** in the block. If the dialog opens on **Upload files**, switch to **Media Library**. Select `fixture-results.xml` and click **Select**. Check for **Test Forest (Nov 2026)** and **2026-11-22**. A plain table is normal at this point.
4. **Find the block settings.** Select the block. If the right sidebar is closed, click **Settings** at the top right. Choose the **Block** tab. If you see post settings or the table is hard to select, open **Document Overview** (three horizontal lines at the top left) → **List View** and select **IOF XML Results**.
5. **Make names searchable.** Under **XML Sources & Display**, change **Results layout** to **Searchable results**. Leave **Results presentation** at **Use results layout**. A separate **Course order** menu now appears. Choose **Fixed order** for Test Forest. Wait for the preview to refresh.

   ![Test Forest with 7 entrants and 3 classes. In the Block sidebar, Results layout is Searchable results and Course order is Fixed order.](images/first-results.png)

6. **Test the draft.** Click **Save draft**, then **View** (the screen icon in the top toolbar) → **Preview in new tab**. Try the controls in that tab. In **Filter results**, type `Alpha`. Open **Runner Alpha** to see the times between checkpoints, called **splits**. Click **Clear filter** to see everyone again.

**Check your work.** Look for **7 entrants** in **3 classes** (groups ranked separately). In **01_White**, Runner Alpha finished first in **41:35**. That means 41 minutes and 35 seconds. Runner Beta’s **1:06:37** includes an hour. [Compare the two runners or try Score-O](#try-a-fixed-course-or-score-o), or [add a radio course diagram](#practice-with-a-radio-event). Leave the practice post in Drafts.

**Optional check on a private test site only.** In the Test Forest block, open **Advanced** and scroll past the WordPress style settings. Turn on **Show SI card numbers**. Look for **Card 1000001** under Runner Alpha. Turn on **Allow sanitized XML download** and look for **Download sanitized XML** near the event title. Save the practice draft. In a new preview tab, filter to `Alpha` and download the file. Open it in a text editor. It still includes **Beta** and all seven results, but leaves out the card numbers. Turn both switches back off and save the draft.

![WordPress block settings showing both privacy switches enabled for Test Forest, with the download button and sample card numbers visible.](images/privacy-options.png)

### Try a fixed course or Score-O

**Fixed course.** In the [Test Forest draft](#try-one-file-on-a-draft-post), choose **View → Preview in new tab**. Clear any filter. Under **01_White**, expand **Runner Alpha** and **Runner Beta** if their splits are closed. Find **7 (36)** in the **Control** column. This is the seventh checkpoint, marked 36 on the course. Compare **Leg time** (just that leg) with **Total** (from the start).

| Runner | Leg time to 7 (36) | Total at 7 (36) |
| --- | --- | --- |
| Runner Alpha | 5:07 | 23:59 |
| Runner Beta | 4:42 | 45:23 |

Alpha’s card recorded a second punch at 36 just two seconds later. That extra punch does not count as another leg.

Beta was faster on this leg, but Alpha got there sooner after starting. Under **Course comparison**, **Ideal time** is **38:30**. That combines the fastest legs from both runners, so it can be faster than the winner’s time.

**Score-O.** Here the runners choose which checkpoints to visit and in what order. The winner has the most points after penalties.

1. [Start a separate draft](#post-your-results) with `results.xml` from the [practice ZIP](examples/practice-files.zip). Choose **Searchable results**. For this exercise, keep **Results presentation** at **Use results layout** and set **Course order** to **Competitor-selected order**. The sample already includes scores. Look for **SI-Droid Score-O Review** and **2 entrants**.
2. Save the draft and open **View → Preview in new tab**. Type `53, 31` into **Filter results**. Only **ReviewB** should remain. Look for **Score 60**, **Penalty 10** and **Net 50**.
3. Click **ReviewB**. Read the visits in order, **53 → 31 → 42**. On the leg **31 → 42**, open the underlined **1** in **Leg place**. Both runners tied at **3:00**, even though the filter shows only ReviewB. Use **Clear filter** to bring back ReviewA.

**Why did ReviewB finish second?** Both runners earned 60 points. In this example, the time limit was 10 minutes. The organizer deducted 5 points for each minute or part of a minute over the limit. ReviewA finished in 9:00 and kept all 60. ReviewB took 11:01, one second into the second minute of overtime, so the deduction was 10 points. The plugin reads that penalty from the results file. Other events can use different rules.

These two examples contain results only. To draw a diagram you also need a course file with checkpoint positions.

### Practice with a radio event

Upload the three files below from the [practice ZIP](examples/practice-files.zip) before you start a **new draft**. Start with the results alone, then add the diagram and finally the organizer’s published list. You can stop after any step.

| File to upload through **Media → Add Media File** | What it contains | Where to select it in the same block |
| --- | --- | --- |
| `radio-eno.xml` | All 10 entrants in the Eno 2m practice event | **Select XML File** |
| `course-diagrams.xml` | Checkpoint locations for one course | **Course diagrams → Select CourseData XML** |
| `radio-eno-public.json` | The 8 results chosen for publication | **Radio-Oracle publication and event files → Select public results JSON** |

1. [Add a results block](#post-your-results) and select `radio-eno.xml`. Set **Results layout** to **Searchable results**, then **Course order** to **Competitor-selected order**. Keep **Results presentation** at **Use results layout** for this exercise so you can see what the XML supplies before adding the published list. To see individual radio routes with a matched course, use the [radio settings](#choose-a-results-layout). Check for **10 entrants** in **3 classes**.
2. Select `course-diagrams.xml`. **Diagram course type** now appears. Choose **Radio orienteering**. **Long** is the group of competitors and **East** is their course. Only Long has a course in this example. The **No unique course matches** notices for Medium and Short are expected. Signed-out visitors see the results without those notices.
3. Read **Horizontal length** below the East diagram. The automatic route is **445 m** from start (S) through Fox B, Fox A and the finish beacon to the finish (F). The separate **500 m** under **Organizer’s course figures** comes from the file. It can differ from the straight lines the plugin measures.
4. **Optional route change.** Open **Advanced** and find **Ideal radio route by category**. Enter `1=41 42 B`. This tells the plugin to draw Fox A before Fox B for the first group. Check for **S → Fox A → Fox B → Finish Beacon → F** and **667 m**. The five points lie on one line, so the caption is the easiest place to see the change. Clear the field to return to **445 m**.

   ![WordPress block editor showing the East course caption at 667 m and the Ideal radio route by category field set to 1=41 42 B.](images/radio-order-panel.png)

5. **Limit the list.** Expand **Radio-Oracle publication and event files** and select `radio-eno-public.json`. The heading changes to **8 published results** in **3 categories**. The sample says **Preliminary Results - Pending Organizer Review**. A published list can still be preliminary. Confirm the status with the organizer for a real event.
6. **In this practice draft only**, click **Remove public results JSON**. All 10 entrants return. Select the JSON again, save the draft and open **View → Preview in new tab**. Check for **8** and search for `Long Runner 3`. You should see **No matching results.** Click **Clear filter** to bring back the eight published names. Removing the selection on a real page could expose names the organizer left out.

To check what a visitor sees, publish the practice post on a test site where you can sign out. Open the post in a private window and check that you see eight results and no course warnings. An administrator can also open **Tools → IOF Results**, select the published post and click **Review sources**. All three files should say **Protected**. The page can still show the eight results. Drafts do not appear in this list.

[Back to the event settings](#choose-a-results-layout) · [WordPress Administrator’s Guide](wordpress-administrator-guide.md) · [Developer Reference](developer-reference.md)
