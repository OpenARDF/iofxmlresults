# Checkpoint 1 review

The reference plugin is **v1.1.0**, commit `f7eeb23969a51f90039e9d7c4ceab8c601d51e47`. Its original suite contains 58 assertions. The checkpoint adds 29 assertions about visible standings, supported imports and the contents of the review fixtures. Assertions about scores and public JSON describe the input files. Score interpretation, directed-leg ranking and JSON import are future implementation work.

Run `php tests/test-iofxmlresults.php` from a fresh checkout with DOM, SimpleXML and libxml. The checkpoint 1 baseline has **87 passing assertions**, including all 58 original assertions. Later checkpoints add tests to the same command. Pull requests and the release workflow run it on native PHP 7.4 and 8.4. [Test entry point](../test-iofxmlresults.php) · [Checkpoint assertions](../test-checkpoint-baseline.php) · [CI](../../.github/workflows/regression.yml)

## Fixed-order reference

Use the existing SI-Droid fixture exactly as checked in. White has two runners, Yellow two, and Orange three. White’s winner runs **41:35**, with an additional punch at **24:01** listed at the end of the XML. White’s fastest finish leg is **1:24** and its course ideal is **38:30**. The Yellow first split is a tie at **2:35** across an 11-control course. Orange includes a **104:00** winner, MP and DNF. Check the seven standings rows, including blank clubs, against the XML and the course-wide split tables. [Fixed-order XML](../fixture-results.xml)

## Score-O reference

The synthetic Open Score course awards 10, 20, 30, 40, 5 and 5 points at controls 31, 42, 53, 64, 75 and 86, respectively. Count each visited control once. Deduct 10 points per started minute beyond **10:00**. Rank by net points, then shorter runtime. Equal scores and times share a place. The XML's `Gross`, `Penalty` and `Net` score types are conventions of this fixture. [Score-O XML](../fixtures/score-o.xml)

| Competitor | Official place | Runtime | Gross | Penalty | Net |
| --- | ---: | ---: | ---: | ---: | ---: |
| Ash | 1 | 9:40 | 100 | 0 | 100 |
| Birch | 2 | 8:30 | 60 | 0 | 60 |
| Cedar | 2 | 8:30 | 60 | 0 | 60 |
| Drift | 4 | 11:01 | 70 | 20 | 50 |
| Elm | 5 | 10:05 | 10 | 10 | 0 |
| Fern | DNS | — | — | — | — |

Review the direction and visit numbers as well as the standings. Ash, Birch and Drift travel 31 → 42 on their second, third and fifth legs in **60, 60 and 75 seconds**. Future leg places should be **1, 1 and 3**. Cedar’s **75 seconds** from 42 → 31 earns first in a separate comparison. The current plugin already imports the supplied standings. Its positional split ranks are unsuitable as expected values for this course.

## Radio reference

The two files come from the same desktop-published Eno 2m race. The event title, names, category identifiers and card numbers are replaced with fixture values. Race data, split order, timing and status are preserved. Bibs are blank in the original published results. [Eno XML](../fixtures/radio-eno.xml) · [Eno public results JSON](../fixtures/radio-eno-public.json)

| Class | XML entrants | Published results |
| --- | ---: | ---: |
| Long | 4 | 2 |
| Medium | 4 | 4 |
| Short | 2 | 2 |

The XML has **8 OK and 2 Active** entrants. The published JSON contains **8 results**. The Long winner has **5 points**, runtime **1:31:00**, and additional punches at codes 67 and 76. XML codes 221 and 136 correspond to the published Fox-1 and Beacon. Fox-1 → Fox-2 takes **7:51**, total **19:35**, leg place **1**. The Beacon → Finish leg takes **9 seconds**. Verify that a future reader can distinguish entrants from published finishers and see both additional punches in sequence.

The fixed-order fixture covers SI-Droid input during development. For the later Score-O display check, use Tablet to export one event’s XML, HTML standings, and HTML splits as described in [checkpoint 4](../../docs/results-display-plan.md#4-build-and-review-both-displays-in-wordpress). Keep the hand-calculated Score-O expectations as an independent reference.

## Visual review

The WordPress captures use a real Media Library attachment, the plugin’s dynamic block, WordPress 7.1.5, PHP 8.4 and the Twenty Twenty-Five theme. The Radio-Oracle captures use the archived Eno race HTML, CSS and JavaScript with the checked-in pseudonymized JSON. Chrome 158 captures a desktop viewport of 1440 × 900 and an emulated phone viewport of 390 × 844 at device scale factor 1. The phone screenshots show the visible portion of the original wide tables.

| View | Desktop | Phone |
| --- | --- | --- |
| WordPress standings | [Desktop standings](screenshots/wordpress-standings-desktop.png) | [Phone standings](screenshots/wordpress-standings-phone.png) |
| WordPress course-wide splits | [Desktop splits](screenshots/wordpress-splits-desktop.png) | [Phone splits](screenshots/wordpress-splits-phone.png) |
| Radio-Oracle overview | [Desktop overview](screenshots/radio-overview-desktop.png) | [Phone overview](screenshots/radio-overview-phone.png) |
| Radio-Oracle expanded competitor | [Desktop expanded row](screenshots/radio-splits-desktop.png) | [Phone expanded row](screenshots/radio-splits-phone.png) |

**Reviewer checks.** Follow a fixed-order runner through the finish, compare two runners at one control, and inspect the course’s ideal time. Check the Score-O arithmetic and reversed leg above. Compare the two Eno counts and follow the Long winner through both additional punches. These expectations and images are the comparison points for subsequent changes.

### Reproduce the captures

From the repository root, prepare a temporary clone of the frozen plugin. A Git clone includes the test XML that release archives omit.

```sh
scratch=$(mktemp -d)
git clone --quiet --branch v1.1.0 . "$scratch/v110"
npm install --prefix "$scratch" --no-save @wp-playground/cli@3.1.68 playwright-core@1.65.2
"$scratch/node_modules/.bin/wp-playground-cli" server --port=9488 \
  --wp=7.1.5 --php=8.4 \
  --mount="$scratch/v110:/wordpress/wp-content/plugins/iofxmlresults" \
  --mount="$PWD/tests/baseline:/checkpoint" \
  --blueprint=tests/baseline/wordpress-blueprint.json &
wp_playground_pid=$!
```

Once Playground reports ready, set `ENO_ARCHIVE` to the archived Eno race directory containing `index.html` and `assets/site.js`. Set `CHROME_BIN` to a local Chrome executable, or install Playwright’s matching Chromium. Capture into a fresh directory for comparison.

```sh
NODE_PATH="$scratch/node_modules" node tests/baseline/capture.cjs \
  http://127.0.0.1:9488 "$ENO_ARCHIVE" "$scratch/screenshots"
kill "$wp_playground_pid"
```
