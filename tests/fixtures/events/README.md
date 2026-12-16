# Eno and Gray Owl regression fixtures

Each event has a paired IOF XML 3.0 ResultList and CourseData file. These test copies use synthetic runner names and a common start time. Clubs, timing card numbers and export timestamps were removed. Geographic positions were shifted together. The copies preserve category and course names, competition order, elapsed times, scores, penalties and every split in the original XML order.

| Event | Categories | Competitors | Punches | Expected results |
| --- | ---: | ---: | ---: | --- |
| Eno 2m | 3 | 8 | 39 | Radio-Oracle Classic results. The two Long runners both visit 67 and one also visits 76. These unmarked punches belong in the splits only. Both runners score five foxes. |
| Eno Score-O | 2 | 40 | 973 | SI-Droid and Condes. Six additional punches leave 967 plotted controls across 40 routes. Gross points total 4,750 and penalties total 226. |
| Gray Owl | 9 | 19 | 185 | SI-Droid and Condes. Five fixed courses, three 80m categories and Radio Sprint. The extra 99 on Red and duplicate 142 in Sprint stay out of the regular sequence. |

Score Runner 18 has a runtime of 6,900 seconds and a final recorded punch at 7,739 seconds. Preserve the eight 60-second intervals and leave the impossible finish leg untimed. Score Runner 33 has two visits at the same time, giving a real zero interval in the export. These cases check how the recorded times are displayed without assigning special meaning to bonus controls.

The corrected Eno Score-O course names are `Score-2Hr+Knight` and `Score-4+Knight`. The corrected Gray Owl event name is `Gray Owl Radio-O and Orienteering 26-12-12` and its Sprint course is `Radio Sprint`. The PHP tests recreate both sets of mismatches in memory, check the diagnostics and verify which courses can still display diagrams.

Run `php tests/test-iofxmlresults.php` from the repository root for the data checks. The [WordPress browser suite](../../browser/README.md#run-the-browser-suite) opens the live test pages on a disposable site and checks the rendered results against the source XML and known examples. Both suites are part of the existing regression workflow. The test directory is excluded from plugin ZIPs.
