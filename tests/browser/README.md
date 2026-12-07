# Checkpoint 4 display review

These captures show a disposable WordPress 7.1.5 installation running PHP 8.4 with the official Twenty Sixteen 3.9 parent theme and openardf.org’s public child-theme stylesheet, font rules and Additional CSS. The sidebar and site content are Playground fixtures. The same nine tests also run on Twenty Twenty-Five. Phone captures use a 390 × 844 touch viewport, and desktop captures use 1440 × 900. The tests also check a 320-pixel viewport.

| Event | Desktop | Phone |
| --- | --- | --- |
| Fixed-order Test Forest | [Standings and comparison](screenshots/fixed-desktop.png) | [Standings](screenshots/fixed-phone.png) |
| Eno 2m radio | [Category standings](screenshots/radio-desktop.png) | [Expanded Long runner](screenshots/radio-phone.png) |

## Reader checks

- Find Alpha and Beta on White. At control 7 (36), Alpha took 5:07 and placed second, and Beta took 4:42 and placed first. Alpha’s finish leg is 4:04 and the White ideal is 38:30. Toggle cumulative times in White and verify Yellow stays independent.
- Filter for Beta, clear the filter, then search for a nonexistent competitor. Beta keeps second place and clearing restores all seven entrants. The second embed has its own filter. The download in each header opens its original XML.
- Expand the Long winner by keyboard or tap. Follow both additional punches and the 67 → 224 leg in 2:01, place 1. In Score-O, Ash and Birch’s 31 → 42 takes 1:00 and ties for first. Drift takes 1:15 and places third despite reaching the leg at a different visit.
- The same attachment can use different course orders on one page, including warm-cache reads and per-class overrides. Zero points, an omitted score, repeated names, leading-zero bibs and long names remain distinguishable.
- The editor can switch layouts and course order and see the server-rendered result. With JavaScript disabled, all selected standings and splits are readable. Existing embeds retain the [checkpoint 1 display](../baseline/README.md).

## Run the browser suite

Use a Git checkout that includes tests and fixtures. With Node 24 or later, run these commands from the repository root.

```sh
scratch=$(mktemp -d)
npm install --prefix "$scratch" --no-save @wp-playground/cli@3.1.68 playwright-core@1.65.2
"$scratch/node_modules/.bin/playwright-core" install chromium
NODE_PATH="$scratch/node_modules" IOF_SCREENSHOTS="$scratch/screenshots" node --test tests/browser/results.test.cjs
```

On Linux, use `install --with-deps chromium` when the browser system libraries are missing. Alternatively, set `CHROME_BIN` to an installed Chrome executable. The tests start and stop a local WordPress instance. Set `IOF_TEST_PORT` to use a port other than 9495. To repeat the test with a local theme, set `IOF_TEST_THEMES` to a directory with the unpacked theme and its parent, and `IOF_TEST_THEME` to the active theme’s directory name.
