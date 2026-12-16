# Browser checks

## What to verify in 1.2.5o

- Open both the guide index and the Event Director’s Guide using the [documentation shortcode](../../docs/wordpress-administrator-guide.md#show-the-guides-on-your-site). Check the downloaded ZIP against the bundled file, follow links across guides and confirm cached links stay on the page where you started.
- Confirm [Eno and Gray Owl](../fixtures/events/README.md) retain their standings, split times and routes. Verify both north settings, the caption, map grids without a known orientation and the editor warning after 2029.
- In the [Eno practice exercise](../../docs/event-director-guide.md#practice-with-a-radio-event), verify 10 entrants with XML and 8 with the publication. A missing or mismatched publication should hide the results and downloads. Confirm the editor explains the failure. Removing the selection deliberately restores the XML rows. Test layout changes and old shortcodes too.
- Test each **Advanced** privacy switch separately. Both start off. Showing card numbers must leave them out of the optional standings download. Check that a name search does not reduce the download to the matching rows.
- Test a standard upload and [protection of older sources](../../docs/wordpress-administrator-guide.md#protect-older-uploads). Confirm signed-out visitors get placeholders. Check administrator recovery after deleting the test post and confirm unrelated uploads still follow the site's own rules.

## Original checkpoint 4 display review

These captures show a disposable WordPress 7.1.5 installation running PHP 8.4 with the official Twenty Sixteen 3.9 parent theme and openardf.org’s public child-theme stylesheet, font rules and Additional CSS. The sidebar and site content are Playground fixtures. The ten tests at that checkpoint also ran on Twenty Twenty-Five. Phone captures use a 390 × 844 touch viewport, and desktop captures use 1440 × 900. The tests also check a 320-pixel viewport.

| Event | Desktop | Phone |
| --- | --- | --- |
| Fixed-order Test Forest | [Standings and comparison](screenshots/fixed-desktop.png) | [Standings](screenshots/fixed-phone.png) |
| Eno 2m radio | [Category standings](screenshots/radio-desktop.png) | [Expanded Long runner](screenshots/radio-phone.png) |

## Reader checks

- Find Alpha and Beta on White. At control 7 (36), Alpha took 5:07 and placed second, and Beta took 4:42 and placed first. Alpha’s finish leg is 4:04 and the White ideal is 38:30. Toggle cumulative times in White and verify Yellow stays independent.
- Filter for Beta, clear the filter, then search for a nonexistent competitor. Beta keeps second place and clearing restores all seven entrants. The second embed has its own filter. Each header in this test offers sanitized standings XML. Check that the download excludes card numbers, personal IDs and split records.
- Expand the Long winner by keyboard or tap. Follow both additional punches and the 67 → 224 leg in 2:01, place 1. In Score-O, Ash and Birch’s 31 → 42 takes 1:00 and ties for first. Drift takes 1:15 and places third despite reaching the leg at a different visit.
- The same attachment can use different course orders on one page, including warm-cache reads and per-class overrides. Zero points, an omitted score, repeated names, leading-zero bibs and long names remain distinguishable.
- The editor can switch layouts and course order and see the server-rendered result. With JavaScript disabled, all selected standings and splits are readable. Compare classic tables with the [checkpoint 1 display](../baseline/README.md), allowing for the new privacy defaults.

## SI-Droid tablet comparison

SI-Droid Event 1.17.1 on a Samsung SM-T220 produced these three reports from one synthetic event in a temporary Android profile. The course awards 10, 20 and 30 points for controls 31, 42 and 53. The time limit is ten minutes, with five points deducted per started minute late. [IOF XML](../fixtures/si-droid-score/results.xml) · [Native standings](../fixtures/si-droid-score/standings.html) · [Native splits](../fixtures/si-droid-score/splits.html)

| Runner | Observed route | Runtime | XML Score | XML Penalty | Native and WordPress points | Place |
| --- | --- | ---: | ---: | ---: | ---: | ---: |
| ReviewA | 31 → 42 → 53 | 9:00 | 60 | 0 | 60 | 1 |
| ReviewB | 53 → 31 → 42 | 11:01 | 60 | 10 | 50 | 2 |

The XML supplies gross points as `Score` and a positive deduction as `Penalty`. The two native HTML reports display points after that deduction. WordPress displays the matching net alongside both source values when SI-Droid supplies this pair of nonnegative integers and the deduction is within the score. Other score conventions retain their exported fields. The browser test compares each official place, runtime and net with the standings HTML and every control, leg time and cumulative time through the finish with the splits HTML. It also checks that another exporter's identically named fields retain their original meaning. The saved reports use normalized line endings and trailing whitespace.

## Run the browser suite

Use a Git checkout that includes tests and fixtures. With Node 24 or later, run these commands from the repository root.

```sh
scratch=$(mktemp -d)
cp tests/browser/package.json "$scratch/"
npm install --prefix "$scratch"
"$scratch/node_modules/.bin/playwright-core" install chromium
NODE_PATH="$scratch/node_modules" IOF_SCREENSHOTS="$scratch/screenshots" node --test tests/browser/results.test.cjs
```

On Linux, use `install --with-deps chromium` when the browser system libraries are missing. Alternatively, set `CHROME_BIN` to an installed Chrome executable. The tests start and stop a local WordPress instance. Set `IOF_TEST_PORT` to use a port other than 9495. To repeat the test with a local theme, set `IOF_TEST_THEMES` to a directory with the unpacked theme and its parent, and `IOF_TEST_THEME` to the active theme’s directory name.

Playground 3.1.68 pins an older Octokit dependency through its storage package. npm reports a deprecation for `@octokit/webhooks-types@7.6.1` during test setup. The browser suite uses local files and never calls the Octokit integration. This upstream install warning can be revisited when upgrading Playground.

The test manifest selects patched versions of Playground’s transitive `ws` and `qs` dependencies. Its installer permission is limited to the pinned native file-lock helper. These packages are excluded from the plugin ZIP.
