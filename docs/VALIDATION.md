# Parity Check Tuning Plus validation

## Stable release 2026.12.29.02

The stable candidate contains the runtime from dev `f10766f`. The Unraid 7.4.1 fixture exercises SMART settings, Scheduler activation, configuration and cron persistence, validation failures, and recovery on retry. Temperature cases cover per-device limits, backup pauses, changes during a shutdown warning and report measurements.

The tests use simulated native commands. Physical Unraid confirmation is pending. Two overlapping web commands can finish in reverse order. Use one tab and wait for Apply to finish before submitting another change.

## Stable release 2026.12.23.21

The stable candidate includes dev `fa663f6`. The 138-file package is byte-identical to development build 2026.12.23.20. Windows and Linux reproduced the same stable installer, snapshot, archive, MD5 and SHA256 files. Archive SHA256 is `7b0060a5ae65d34585486716b49e42289d52111da24e471ba1a90d92ce46ba72`.

A version validation test originally assumed the input manifest used dev. It now checks both channels. All 406 Linux tests passed with no skips, including simulated installs, updates, hook restoration, removal, restart and shutdown decisions. Automated checks covered 602 upstream comparisons, 38 PHP and page syntax checks, and 42 catalogs of 640 messages plus three aliases.

Chromium passed 228 page and route cases, 64 themed History layouts and 975 native-grid layouts. A browser and PHP fixture saved and reloaded email settings, previewed a report, delivered a test and completion report to a local TLS server, checked MIME and PDF attachments and removed the settings.

These tests used isolated fixtures. Live Unraid array behavior, external mail delivery and native-speaker translation review remain unverified for this release.

## Development release 2026.12.23.20

The synthetic lifecycle tests intercepted native array and shutdown commands. Cases included missing and damaged Assistant state, delayed or missing command evidence, superseded starts and resumes, literal correction settings, same-second cancellation, repeated local clock times, changing error counts, delayed pause timestamps, disk replacement and failed journal writes. Independent PHP and JavaScript comparisons matched both endpoints in 5,006 decimal percentage and capacity cases using exact rational arithmetic.

History tests injected malformed annotations and changed the slot layout during a failed-write retry. Mail tests compared the warning in the email and PDF on both sides of a 15% slowdown and at the threshold. Concurrent requests and reverse polling were tested against isolated Assistant endpoints. Browser checks included duplicate log markers, a changed live capacity, a competing request, old and new History dialogs, keyboard controls, RTL, native layout and unchanged neighboring controls.

The catalog check covers 42 languages with 640 messages each and three native aliases. Translation checks cover structure and selected terms. The tests do not establish native-speaker accuracy, live array timing, notification delivery to an external mailbox or behavior on a physical shutdown.

## Development release 2026.12.23.19

The audit of this snapshot reproduced the narrow History filter overlap on the sidebar themes and several incorrect completion paths under injected faults. These cases informed the 2026.12.23.20 regression tests.

## Development release 2026.12.23.18

An isolated 10 TB fixture rendered 200 individual blocks for a 0 to 100 selection. Exactly 100 were selected. Zoom, fit, reset, last-sector jumps, previous and next P/Q entries, grouped mixed-status markers, alignment, history deletion and error clearing were exercised. Reverse drag, boundary handles, Shift with arrows and margin selection prepared non-correcting requests with the native command payload left empty. The native and legacy expanded dialogs blocked submission. A 320-pixel regression checks the width of blocks near the last sector. A separate touch-enabled Chromium run checked tap, start selection, expand, last-sector navigation and return without submission.

Synthetic native status covered verified running, pause, overrun, end of device, malformed optional fields and ownership changes. The live map cleared on incompatible capacity. A local SMTP fixture captured the HTML and PDF maps with logged sectors 90 and 101 and a recorded 40-sector overrun. Reports without usable position evidence and non-completion alerts omitted the map. The longest 32-sector sample and previous result fit a single rendered A4 page. Two HTML fixtures fit at 320, 390 and 960 pixels.

The regression suite passed 357 Linux tests, 228 browser cases and 975 layout checks. Additional native stylesheet tests covered 12 page renders and 48 dialog openings across the four themes. Catalog checks covered 42 locales of 639 messages and three aliases. Windows and Linux produced identical package bytes. These synthetic checks do not establish physical disk health, live Unraid timing, native-speaker translation quality or delivery to an external inbox.

## Development release 2026.12.23.17

The simulated 10 TB array with three native checks at a median of 134.5 MB/s displayed **Under 1 second** and **0.381 ms** for the saved 100-sector range. The suggested 10 GiB preview showed 0.107% coverage, 1 minute 20 seconds of active work and 10.13 GiB of possible total work with one extra second. Without compatible history the saved former default offered a 10 GiB preview without estimated times. On a faster fixture with custom saved bounds the suggestion changed to 50 GiB. Starting at sector 83 preserved the requested start and showed alignment to 80. The action turned off corrections and left the native submission payload empty.

The packaged candidate passed 356 Linux tests with no skips, 228 browser route cases and 975 native-grid layouts. Additional Chromium checks with native styles covered 12 page renders with expanded details and 36 dialog openings across Black, White, Gray and Azure. Offline validation covered 42 locales of 615 messages and three aliases. Windows and Linux produced identical packages. All timing and size examples are estimates from synthetic state. Live Unraid rendering and physical stop timing remain unverified.

## Development release 2026.12.23.16

Three synthetic same-size native History rows on a simulated 10 TB array produced a median of 134.5 MB/s. Chromium showed 51.2 kB for 100 sectors, less than 0.001% coverage, 0.381 ms of estimated scan time and 134.5 MB or 8.07 GB of possible additional work over one second or one minute. The preview exposed all three samples, capped the estimates at the remaining capacity and preserved endpoints through each unit switch. All four presets disabled parity writes and prepared a range without starting a check.

An isolated PHP process confirmed the new 10 GiB default and preservation of a saved 100-sector endpoint. A delayed start exposed a watcher exit when the driver timestamp appeared before a positive position. After the correction, synthetic checks exercised that delay, watcher exclusion, peak errors, pause, ownership changes, invalid state, hook removal and failed-stop recovery through the ordinary monitor. The tests used synthetic native commands throughout.

The packaged dev candidate passed 356 Linux tests with no skips, 228 browser route cases, 975 layout cases and 602 upstream comparisons. Additional native stylesheet checks covered 12 page renders and 36 dialogs across Black, White, Gray and Azure. Windows and Linux builds matched byte for byte. Offline checks covered 42 catalogs of 600 messages and three aliases. Live Unraid scheduling, update behavior and physical stop timing still require host verification.

## Development release 2026.12.23.15

A synthetic 10 TB device with a native seven-field History row reproduced the missing speed and exponential percentage. The corrected 100-sector preview showed 51.2 kB, less than 0.001% coverage, 166.7 MB/s from one same-size check and less than a second of estimated active work. The sample disclosed the unknown correction mode. The preview left native History unchanged.

Eligibility tests covered legacy Plus size annotations, preference for matching layouts, wrong sizes, failed or canceled checks, future timestamps, invalid metadata and partial runs. The browser exercised the four native theme classes and the older configuration fallback was checked in PHP. Additional Chromium checks with Unraid stylesheets covered 12 desktop, mobile and RTL page renders and 36 dialog openings. Physical hardware timing and live webGUI appearance remain unverified.

## Development release 2026.12.23.14

The four sequential Assistant stages passed 329, 331, 332 and 343 isolated Linux tests. The final packaged build passed 347 tests with no skips. Each stage and the final browser run passed 228 browser cases, 975 native layouts and 16 History dialogs. The final render also exercised a separate multi-result Assistant fixture. Windows and Linux produced identical package bytes and manifests. All 602 comparisons with the pinned original passed.

Synthetic tests covered exact range selection, stale capacity, one-time corrections, paused and delayed starts, array stop, native identity changes, uncertain stops, history write retries, clock rollback, comparison and deletion. A local TLS receiver captured HTML, text and PDF reports. Stop retries produced one alert. The checks also verified that Assistant results stayed separate from full History and completion shutdown.

Live Unraid installation, native driver timing, real hardware and external mail delivery remain manual acceptance items. Locale checks covered structure, markup, placeholders and rendering. They do not establish translation quality in every language.

## Development release 2026.12.23.13

The final isolated Linux run passed 318 tests without skips. Chromium exercised 228 routes, 975 settings layouts and 16 History dialogs. The browser also saved and reloaded SMTP settings, generated previews, canceled a send and delivered HTML and PDF reports through a local TLS listener. The original plugin comparison covered 602 cases.

A delayed Assistant start first appeared paused, resumed beyond the requested end and stopped without a full-check result or completion shutdown. Additional cases covered a verified resume before the first poll, early completion, rejected replacement identities, late pause timestamps, overlapping heat and background holds, and an obsolete cron action blocked before dispatch. Repeated stopping preserved the restart position. Failed and short checkpoint writes did not announce a successful save.

Seven observed errors survived a terminal reset to zero. Conflicting completion journals prevented shutdown. Canceling or failing a run after ten active minutes and fifty paused minutes produced matching History, email and PDF timing. A simulated 6.10.3 layout used the recorded size for comparison and kept a different-sized native result separate.

The email preview kept its sandbox. Escape closed both dialog paths after a pointer click and scroll. A synthetic keypress before the browser finished returning focus could miss the first Escape. Keyboard entry into the message for scrolling uses Shift+Tab to return to the controls. No physical array, sensor, reboot, shutdown, deployed Unraid webGUI or external mail provider was exercised.

## Development release 2026.12.23.12

Chromium opened sample and historical reports through a local PHP endpoint using the Unraid POST guard. Checks covered email and PDF tabs, navigation, zoom, PDF download, attachments off, returning focus to the preview button and subsequent delivery to a loopback TLS receiver. An initial visual check caught page controls on the email tab and collapsed spaces in technical tables. Both were corrected and the screenshots were rechecked.

The previous renderer, updated renderer and preview path produced identical PDF bytes for the same synthetic 13-page report. All 13 vector previews parsed successfully. Browser fonts can differ from PDF fonts. Physical Unraid and external mail services were outside the test environment.

## Development release 2026.12.23.11

The three isolated Linux regressions passed 284, 286 and 289 tests respectively. The browser checks covered 228 routes, 975 settings layouts and 16 History layouts. A separate Chromium test used a local PHP endpoint with the Unraid POST guard and a loopback TLS receiver. Sample preview worked before SMTP configuration, omitted login fields and addresses, and downloaded a PDF. Changing options cleared stale previews. Canceling a manual send produced no message. Confirming sent a single report to the saved recipient.

A scheduled pause required three future windows in the fixture. Other tests covered inherited temperatures, missing readings, comparable checks, native error checkpoints, wait reasons and retention without deleting older History rows. Rendering checks used all 42 email locales at 320, 390 and 720 pixels. A synthetic 100-increment report with 32 data slots and one parity slot produced 13 PDF pages with no detected text overlap.

Additional regressions caught an omitted numeric alias and an overstated segment speed after a pause without a native finish time. The next segment now starts at the observed position and keeps its original number. These checks use synthetic state only. Live Unraid timing, physical sensors, external mail delivery and mail client rendering remain unverified.

## Development release 2026.12.23.10

A synthetic pause first appeared with no native finish. The earlier build sent a 12-minute increment and recorded 22 minutes of active time for two 10-minute segments. The new build waited for the confirmed finish, sent one 10-minute increment and recorded 20 minutes of active time and 5 minutes of inactivity across the 25-minute run.

Changing the recipient before CLI shutdown suppressed the pending increment and completion messages while preserving History. Tests rejected stale Save, Test and Remove requests and verified previously saved settings. Other cases distinguished lock contention, failed lock creation and missing transport. Login fields accepted 512 UTF-8 bytes and rejected longer values.

The 281-test Linux suite passed with no skips. All 16 mail tests passed again after the transport fixture switched to a fresh PHP process with process execution disabled to avoid cached code. The separate browser and local TLS integration verified saving, reload, delivery, a stale tab, error messages and removal. Chromium passed 228 routes, 975 native grid layouts and 16 History layouts.

HTML samples fit 320, 390 and 720 pixels in Chromium across 42 languages. An independent PDF reader checked single-page output, page bounds and text overlap for six outcomes. Windows and Linux builds were byte-identical. This evidence covers simulated Unraid state and local SMTP. Live Unraid, external delivery and individual email clients remain unverified.

## Development release 2026.12.23.09

The earlier layout check used the center of the panel. Measuring from the recipient field exposed the offset in both the button row and the feedback. The revised check covers each wrapped row, the message and the neighboring sender field.

Chromium passed 975 native grid layouts, 228 route cases and 16 History layouts. A separate browser run saved settings through the isolated Unraid POST guard, reloaded the page, sent a sample to a local TLS server and removed the settings. The buttons and success message were within 0.01 CSS pixel of the field center across seven widths from 320 to 1920 pixels in that English fixture.

All 277 Linux tests passed under WSL with no skips. Windows and Linux produced identical distribution files. The checks used simulated host state. Live Unraid themes, external providers and inbox delivery remain unverified.

## Development release 2026.12.23.08

The previous SMTP endpoint returned HTTP 403 on Save after the Unraid 7.4.1 POST validation block removed the form token. The new regression executes the pinned validation block against isolated state before dispatching to the plugin. Save, reload, test delivery and removal passed. Missing or incorrect tokens were rejected. All 277 Linux tests passed under WSL with no skips.

Chromium passed 228 route cases, 945 settings layouts and 16 History layouts. The original controls failed the new button and message centering checks. A separate browser run bridged requests to the isolated PHP endpoint and a local TLS mail server. It verified saved settings after reload, one HTML test message with a PDF attachment and removal. Windows and Linux produced identical distribution files.

The fixture uses simulated host state. Live Unraid rendering and delivery through an external SMTP provider remain unverified.

## Development release 2026.12.23.07

All 276 tests passed under Linux on WSL with no skips. The 18 new tests include native pause and resume callbacks, Assistant bounds and replacement starts, restart contradictions, an idle monitor during startup, error resets, late shutdown vetoes, critical limits, saved settings, calendar validation and History classification. The tests use isolated native commands and local TLS SMTP. In the external pause case, one increment and one completion email accompanied 3,100 active seconds and seven retained errors. A resumed Assistant check requested a bounded stop and generated no full completion email or shutdown.

Chromium passed 228 route cases, 945 settings layouts and 16 History layouts. The two additional settings fixtures cover missing backup support and native cumulative mode, including exact minute preservation and disabling critical shutdown after clearing its offset. The upstream checker passed 602 comparisons. The 124-file archive, manifests and checksums matched across Windows and Linux builds.

Physical array transitions, host startup ordering, actual shutdown, native webGUI rendering and external mail delivery still require live acceptance.

## Development release 2026.12.23.06

All 258 tests passed on Linux under WSL without skips. The first full run exposed a rebuild misclassified at startup and a partial-state fixture that lacked the new action field. After both corrections, a further startup regression confirmed that an explicitly scheduled check keeps its identity. Synthetic cases also covered delayed SMTP delivery overlapping a new check, restart checkpoints, late native results, partial endpoints, schedule parsing and critical temperature handling.

Chromium passed 226 page and route cases, 945 grid layouts and 16 History layouts. The settings tests include disabling the last increment type with an invalid custom expression, then re-enabling it. Windows and Linux produced identical manifests, archive and checksum files.

The tests used simulated array operations and local SMTP. Physical arrays, real shutdowns, live Unraid rendering and external inbox delivery remain unverified.

## Development release 2026.12.23.05

The new alignment test failed against the previous centered heading. Chromium then passed 226 route cases, 945 layout cases and 16 History layouts. The test compares the open and closed Email reports disclosure with the History button on Scheduler and Plugins at 1920, 1280 and 390 pixels in all 42 locales and three aliases. Additional checks at 769 and 768 pixels confirmed matching edges in English and Arabic.

All 38 focused Linux installation, channel and SMTP tests passed without skips. Windows and Linux distribution files matched. Live Unraid rendering remains unverified.

## Development release 2026.12.23.04

Chromium passed 226 page and route cases, 945 native grid layouts and 16 History layouts. The Scheduler and Plugins fixtures checked keyboard expansion below History, centered heading, aligned controls, dropdown appearance and label placement at 1920, 1280 and 390 pixels across 42 locales and three aliases. A separate synthetic render confirmed the email form remains available without a History button.

All 38 focused Linux installation, channel and SMTP tests passed without skips. Windows and Linux produced identical distribution files. Live Unraid rendering remains unverified.

## Development release 2026.12.23.03

All 243 Linux/WSL tests passed without skips, including five SMTP regressions. The tests ran the PHP endpoint, curl and CLI against temporary state and a loopback SMTP receiver. They verified CSRF rejection, credential retention and removal, STARTTLS, implicit TLS, authentication rejection, certificate mismatch, MIME parts, PDF references and report values. Simulated operations covered event choices, duplicate pauses, partial exclusion, cancellation, delayed History persistence, errors and SMTP failure alongside native notifications.

Chromium passed 226 page and route cases, 945 native layout cases and 16 History layouts. Checks included the SMTP controls, saved delivery selection, edited state and test requests. A captured sample PDF opened as one page without repair. The HTML and PDF were visually checked with sample data. Offline validation covered 442 messages in 42 languages and three aliases. Native-speaker review remains outstanding.

Windows and Linux builds matched across the archive, manifest snapshot and both checksums. The dev package contained 124 files. All 602 original compatibility comparisons passed. No live Unraid install, array operation, external mail delivery or real inbox rendering was tested.

## Development release 2026.12.23.02

All 238 Linux/WSL tests passed without skips. The startup tests exercised overlapping observers and monitor activity, replacement before ownership assignment, canceled requests, invalid sizes, delayed action, correction and timing fields, genuine Read-Check fallback and progress appearing at the last poll. Fault injection covered trigger writes, the progress lock, cron activation and monitor recovery. Critical heat protection ran with a pending observer.

A separate isolated run exercised the Bash wrapper and PHP CLI together using simulated native files. A scheduled request was superseded by cancellation and a manual request. With a temporary Read-Check action for 1.2 seconds, the final journal, status and saved History retained the manual parity check. The completion tests verified retention and replay after private History repair, unchanged native log bytes, successful speed calculation with cleared size and cancellation handling.

Chromium passed 226 route cases, 945 native grid layouts and 16 History layouts, including selection after changing markers or opening filters. Offline validation covered 401 messages in each of 42 languages and three native aliases. Native-speaker review remains outstanding.

The Windows and Linux dev distribution files matched byte for byte. Archive SHA256 is `d4870c7bc60f7f73ac0bd52b6155c24e20d15378ac4fa8d0876a6be9eac63a71`. No physical installation, check, reboot or shutdown was performed. The exact timing of the forum reporter’s host remains unverified.

## Development release 2026.12.23.01

All 224 Linux/WSL tests passed without skips. Synthetic native state appeared at simulated seconds 7 and 30. The tests checked single command submission, manual and scheduled ownership, progress and cron updates, failure reporting, and rejection of stale or replaced operations. Active segment versions survived a pause and resume, a simulated array restart and a History reload. Old journals retained missing version information after replay. The shared log stayed intact.

Chromium passed 226 route cases, 945 native grid layouts and 16 History layouts. Coverage included size and version combinations, missing values, pagination, reset, summaries, chart markers and local downloads. The offline check verified 400 messages in each of 42 catalogs and three native aliases. The translations include machine-generated text and reviewed overrides. Native-speaker review is outstanding.

The Windows and Linux dev distribution files matched byte for byte. Archive SHA256 is `db2292c8b03023e75c1fb62d99283b5c3c4d580ae3458049148da071ab13158d`.

A [forum follow-up](https://forums.unraid.net/topic/201158-plugin-parity-check-tuning-plus/#comment-1644700) confirmed the earlier stable release displayed 81 legacy entries and identified the remaining invalid record. The reporter also confirmed pagination and page size retention. The exact cause of the reported startup warning remains unverified on that host. Live acceptance of this dev build still requires installation, CLI timing and a naturally scheduled run.

## Stable release 2026.12.22.02

The main candidate includes dev `b268892`. Windows and Linux produced matching manifests, checksums and a 120-file archive with SHA256 `d66256c65c2e0550e1df35e486b50b09e45602953b621b9d8fa18fe5432817d2`.

The first Linux run exposed a timing conflict in the pause retry test. The fixture issued a pause in a default resume minute. An isolated comparison reproduced the failure only with a simultaneous resume. The test now sets its own pause and resume times and retains the original assertions. The final Linux/WSL run passed all 219 tests without skips, including install, upgrade, channel switching, hook restoration, removal and History reconciliation.

Chromium passed 226 page and route cases, 945 native-grid layouts and 16 History layouts. The test-only correction left the browser inputs and installed files unchanged. All 42 offline catalogs and three aliases passed automated checks. Native-speaker review remains outstanding.

A forum user confirmed the previous release restored History on both Main and Scheduler. The original disappearing close control could not be reproduced in the browser fixture. Live testing of this release with the affected browser, older records and a naturally scheduled run remains pending.

## Development release 2026.12.22.01

All 219 Linux/WSL tests passed without skips. The new cases cover four-field timestamps, missing error counts, malformed rows, and the distinction between a direct cron launch, a shell-launched cron job and a manual start. A native completion reconciled with its scheduled annotation across repeated History reads. The shared log remained unchanged.

Chromium passed 226 page and route cases, 945 native-grid layouts and 16 History layouts. The dialog checks include legacy search and export, invalid and unavailable browser storage, saved page size, keyboard focus and hit testing for the native close and Done controls. Separate checks with both Unraid 7.4.1 stylesheets measured a 1440-pixel dialog on a 1920-pixel viewport.

Windows and Linux produced identical distribution files. Archive SHA256 is `d66256c65c2e0550e1df35e486b50b09e45602953b621b9d8fa18fe5432817d2`. Automated checks covered 42 offline catalogs with 395 messages each and three aliases. Translations have not received native-speaker review.

The original disappearing close control could not be reproduced locally. Live verification still needs the affected browser and theme, actual legacy records and a naturally scheduled check on Unraid.

## Stable release 2026.12.21.04

The main candidate used the installed source from dev `b7761bb`. Windows and Linux produced identical manifests, checksums and a 120-file package with SHA256 `6819145fb0e260b59daf6d15e9d52f7446b253366eeb3292f287192b3e771c95`.

All 217 Linux/WSL tests passed without skips, including the Unraid 7.4.1 command dispatcher fixture, upgrades from the previous link, rollback, backup checks, removal and channel switching. Chromium passed 226 page and route cases, 945 native-grid layouts and 16 History layouts. Checks covered all 42 catalogs, three locale aliases and 20 PHP/page syntax checks.

Live installation, custom themes and the original reporter's system remain unverified. After an update, hard-refresh the webGUI and confirm that History on Main and Scheduler displays existing records or an empty-history message. Leave the native log intact.

## Development release 2026.12.21.03

Chromium reproduced the 896-pixel History dialog at a 1280-pixel viewport using the native stylesheet. The updated dialog measured 1152 pixels there and 1440 pixels at a 1920-pixel viewport. The fixture also verified a saved width, full-width mobile layout and restoration of the original width when the same dialog shows unrelated content.

All 16 History layouts, 226 page and route cases, 945 native-grid layouts and 217 Linux/WSL tests passed. Windows and Linux produced identical distribution files. Live Unraid installation and theme behavior remain unverified.

## Development release 2026.12.21.02

All 217 Linux/WSL tests passed without skips. History cases cover the six supported record layouts, typed export data, missing measurements, numeric and formatted speeds, outcome classification, read-only rendering, the Unraid 7.4.1 dispatcher fixture, upgrades and removal.

Chromium passed 226 page and route cases, 945 native-grid layouts and 16 History dialog layouts across four locales and four widths. Tests inject and reopen the viewer with jQuery, exercise keyboard expansion, filter and sort results, cross page boundaries, read downloaded CSV and JSON files, and switch all five trend metrics and size groups. The 42 offline catalogs each contain 387 messages. Automated checks do not establish native-speaker review.

Windows and Linux produced identical distribution files. The 120-file archive has SHA256 `cec2c3b2bbed7aaed052f032f62ebd65d51b223c55a35cc204a0165cda4e1297`. Runtime references, package checks and 20 PHP/page syntax checks passed.

These are isolated tests. Verify installation, native dialog controls, browser downloads, real historical records and older GUI integration on Unraid before stable promotion.

## Development release 2026.12.21.01

All 216 Linux/WSL tests passed without skips, including 27 installer tests. With the previous Plus symlink, the Unraid 7.4.1 `StartCommand.php` fixture returned `0`. After migration it returned the rendered history table with successful, canceled, errored and extended rows. A fresh install with no history returned the empty-history message. Repeated updates preserved the native log, settings and backup. The tests also covered failed migration, changed ownership, missing backups, legacy history and restoration on removal.

Windows and Linux produced identical manifests, archive and checksums. The 119-file archive has SHA256 `d953ffe4ceb03e04ca43f2084b0e12d198cdba2a3abde0a413a1f2a25a31fe46`. Runtime references, 19 PHP/page syntax checks, 42 offline catalogs and 602 upstream comparisons passed.

The dispatcher ran against a temporary filesystem with simulated native includes and commands. Live Unraid package installation, upgrade, removal and history dialogs on Main and Scheduler still need host confirmation.

## Stable release 2026.12.15.02

The stable candidate integrates dev commit `6ebb76e6508c9f08f65d21eb18a7fff944eee6b2` with its installed source intact. All 211 Linux/WSL fixture tests passed without skips, including install, update, channel switching, removal, hook rollback, pause and Assistant ownership, schedule recovery, and notification fallback.

Chromium passed 226 page and route cases and 945 native-grid layouts. The 602 comparisons with the pinned original plugin, 42 offline catalogs and three native aliases, 19 PHP and page syntax checks, issue forms, runtime references, documentation, and package integrity checks also passed.

The 119-file archive matches the development 2026.12.15.01 archive byte for byte. Windows and Linux produced the same archive, root and snapshot manifests, and both checksum files for stable. The stable archive SHA256 is `adaaa2688c60697690e74a97a666d0c17787e3974fa0e05da9bad2f68b1d649e`. Both URLs in the stable manifest select `main`.

Native Unraid installation and removal, real array transitions and reboot, disk temperatures and power behavior, notification delivery, and cron behavior across DST remain live-host acceptance for this release. The owner-reported November 2026 host checks apply to the earlier runtime.

## Development release 2026.12.15.01

All 211 Linux/WSL tests passed without skips. The tests cover delayed and unrelated terminal results, completion shutdown identity, History retries across later starts, and stale pause ownership. They also cover Assistant start capture and stops, malformed temperature records, live backup-worker checks, missed Custom edges, time-zone alignment, monitor cadence, damaged settings recovery, failed CLI transitions, and native fallback when browser delivery is unverified. Installer fixtures cover foreign CLI and orphaned backups, partial rollback, updates, channel switches, and restoration. Packaging tests reject unexpected or linked inputs and duplicate archive entries. Direct HTTP requests to CLI endpoints return HTTP 404 in the PHP web fixture.

Chromium passed 226 page and route cases and 945 native-grid layouts, including shared PHP and browser validation cases, translated help, native controls, locale aliases, RTL, and mobile layouts. The 602 original-plugin comparisons, 42 offline catalogs with 341 messages each, 19 PHP and page syntax checks, runtime references, issue forms, and documentation checks passed.

Windows and Linux builds matched for all five distribution files. The 119-file development archive has SHA256 `adaaa2688c60697690e74a97a666d0c17787e3974fa0e05da9bad2f68b1d649e`.

Physical Unraid installation and removal, native driver timing, actual backup and notification delivery, sensor and power behavior, reboots, and cron behavior across DST still need live-host acceptance. The fixture suite uses isolated native-file substitutes and synthetic commands.

## Stable release 2026.12.05.04

The main candidate integrates dev commit `567550040e88a19bfa8f9fa2de625819187db389` and uses its exact installed source. All 186 Linux/WSL tests passed, including synthetic install, upgrade, channel switching, removal, pause ownership, shutdown, and settings recovery. Chromium passed 226 page cases and 945 native-grid layouts. The 602 pinned upstream comparisons, 42 offline catalogs, 19 PHP/page syntax checks, package/source parity, issue forms, and documentation checks also passed.

Windows and Linux produced identical archives, root and snapshot manifests, and checksum files. The 119-file archive also matches the reviewed 2026.12.05.03 dev archive byte for byte. The stable archive SHA256 is `c6244f5a1146788b2cf3d8ed0927f01c58244f8b7b40c8660e35075f8ad218ac`. Both stable manifest URLs select `main`.

Physical array transitions, hardware temperature behavior, the power command, live native package installation, and cron behavior across DST remain live Unraid acceptance for this version. The November 2026 owner report applies to the earlier runtime.

## Development release 2026.12.05.03

All 186 Linux/WSL tests passed. The regressions replay cooling or lost sensor data during the shutdown warning, explicit pauses across schedule and restart events, overlapping thermal and manual holds, failed and interrupted settings activation, and observation of Assistant stop and History wait results. Synthetic install, upgrade, removal, channel, native notification fallback, and legacy progress cases also passed.

Chromium passed 226 page cases and 945 native-grid layouts. Coverage includes draft schedule preview, support snapshot, Assistant preview and result, History outcome filtering, native controls, locale aliases and RTL. The 602 original-plugin comparisons, 42 offline catalog checks, 19 PHP/page syntax checks, source/package parity, issue forms, and documentation checks passed.

Windows and Linux builds matched for all five release artifacts, including the 119-file archive. Its SHA256 is `c6244f5a1146788b2cf3d8ed0927f01c58244f8b7b40c8660e35075f8ad218ac`.

The fixture commands simulate the array, sensors, notifications, cron activation and restart. Physical Unraid installation, real reboot and thermal shutdown, hardware behavior, and native cron behavior across DST remain live-host acceptance.

## Development release 2026.12.05.02

The second repository-wide audit found 18 defects. Its regression checks exercise competing Assistant submissions, rejected or delayed native starts, lost markers, unavailable terminal state, cleared native action fields, fractional ranges, and a following full-array completion. The suite also covers native appends during completion and restart cleanup, disappearing progress journals, cron window and activation rollback, pause ownership across restart, missing temperature readings, removal preflight, package rollback, and candidate-relative issue links.

Local qualification ran 175 Linux/WSL tests, 226 Chromium page cases, 945 native-grid layouts, and 602 comparisons against the pinned original plugin. It also checked 42 offline catalogs, 15 PHP/page entry points for syntax, publication inputs, and the package's 115 installed files. The Windows and Linux builds matched across the archive, root and snapshot manifests, and both checksum files. The archive SHA256 is `cf4d63cd381bb5ac5972c5e8ee98393845c48f7d936dcff3712756d6b6e28f6f`.

Array commands, notification delivery, sensor readings, and restart/power behavior used isolated fixtures. Physical array, reboot, sensor, and native Unraid installation checks remain separate.

## Development release 2026.12.05.01

The repo-wide audit repairs passed 160 tests on Linux/WSL with no skips. The regressions replay all ten reported defects. They also verify matching full-check restart, preserved native rebuild state, completion shutdown after a successful history write, shutdown cancellation if a new run appears, thermal handoff followed by cooling, stale pause rejection, native notification fallback after failed Plus delivery, and installer preflight before configuration or links are created.

Chromium passed 225 browser page cases and 945 native-grid layouts, including recovery when switching from invalid Custom scheduling to valid Daily or Weekly scheduling. The 602 original-plugin comparisons, offline catalog checks, documentation checks, issue-form checks, and package/source parity also passed. The 114-file archive and its manifests and checksums matched byte for byte between Windows and Linux. The archive SHA256 is `abc7e358595cc052d75a40ef7706feb66058c0cfab1ec7e44d22dcf4cb784566`.

The tests use synthetic native commands and state. Physical array operations, sensors, power commands, and native Unraid installation still need host qualification.

## Support-link metadata update: 2026.11.04.05

The manifest's support target now points to the dedicated Unraid forum topic. All 21 focused channel/installer regressions passed on Linux, along with the support-target, channel, package/source/checksum, documentation/wiki, and 42-catalog checks. Runtime source, installed package bytes, settings, native hook scripts, and language catalogs are unchanged. The complete runtime qualification below remains the evidence for the unchanged runtime.

## First stable release: 2026.11.04.04

The main promotion candidate passed the complete **134-test Python suite**, fresh
**225 browser page cases**, **945 native-grid layouts**, all **42 language catalogs**,
**45 native exports**, and **602 original/current executable comparisons**. Main-channel
manifest/package/documentation checks passed, including exact source parity for the
114-file archive, installed references, 14 PHP/page syntax checks, canonical main
update/archive URLs, and matching current-version manifest snapshot/checksums.
Windows and Linux builds produced the same SHA256:
`c9720e3fd994c6ceddb4a6284b0b88fa7df941f9e7953eb8c0aa89cad3805667`.

Installed runtime source and earlier published artifacts are unchanged from the
reviewed dev candidate. The current stable root/snapshot manifests select `main`;
dev synchronization must restore `dev` in its own root/current-version snapshot.
Public artifact/release verification is performed after publication. Host acceptance
is owner-reported as described below; no physical-host automation was performed.

The first stable release is `2026.11.04.04` on `main`. Its [cumulative release notes](releases/2026.11.04.04.md) cover the fixes and improvements since the previous plugin. The release changes version/channel metadata and documentation; installed runtime source remains identical to the reviewed dev runtime. The preceding development candidate was `2026.11.04.03`. The [channel guide](STABLE-CHANNEL.md) records branch-correct metadata, fail-before-write checks, isolated main preparation, and installer/configuration preservation. On November 4, 2026, the owner reported completing the live Unraid acceptance checks previously discussed. This is owner-reported acceptance of the prior runtime; no host/version/log details were supplied, and the development agent did not execute physical-host tests. Installed runtime source is unchanged in this channel-preparation update.

The preceding channel-preparation suite passed **134 Python tests**, including four channel regressions and the dev/main/dev installer-switch regression. A separate focused installer run passed 17 tests. Dev and isolated-main package validation passed, including malformed/mixed/foreign channel rejection before artifact writes, no-write preview, unchanged settings/native backups, preserved historical artifacts, identical archive bytes, and branch-aware documentation checks. Windows/Linux builds reproduce the same 114-file package SHA256, `c9720e3fd994c6ceddb4a6284b0b88fa7df941f9e7953eb8c0aa89cad3805667`. The package is byte-identical to the prior runtime package; those preparation manifests identify version `2026.11.04.03` and their selected channel.

The preceding development candidate was `2026.11.04.02`. The [original-plugin compatibility review](UPSTREAM-COMPATIBILITY.md) pins the upstream repository and published package, documents intentional differences, and records the Defaults regression and repair. Final local qualification passed: 124 Python tests, 225 browser page cases, 945 native-grid layouts, all 42 catalogs, and source parity for 114 packaged files. The comparison checker runs 602 executable comparisons and passed on Windows and Linux. Independent matrices cover 768 cron scenarios and 384 native temperature-threshold evaluations; the permanent completion regression adds 48 legacy-input cases. These counts overlap other coverage and are not additional unittest methods.

The preceding development candidate was `2026.11.04.01`. Combined local qualification passed: 122 Python tests, 225 browser page/route cases, 945 native-grid layout cases, source parity for the 114-file package, and 336 active messages in each of 42 catalogs with 45 native exports. Windows/Linux builds produced identical package bytes. The [runtime cleanup report](CLEANUP-2026.11.04.md) documents removed surfaces, retained compatibility, configuration preservation, structural reference-check limits, and package checksum.

The preceding `2026.11.03.07` candidate had 114 Python synthetic tests, 225 browser page/route cases, and 945 native-grid layout cases. Five publication-boundary tests were added after the runtime audit without changing installed files or package bytes. The [comprehensive source audit](AUDIT-2026.11.03.md) maps those confirmed defects, repairs, reviewed components, regression names, compatibility decisions, and acceptance limits. The earlier remediation records below are retained for historical context.

The local `2026.11.03.02` candidate addresses upstream issues 16, 17, 19, 21, and 22. It also repairs connected assistant, settings, notification, and history paths exposed by the regression tests.

| Issue | Implementation | Synthetic verification |
| --- | --- | --- |
| 16: host permissions | Root archive entries, unrelated paths, unsafe types, non-root ownership, and unsafe modes are rejected. Package directories are root-owned and mode 755. | Historical root-metadata negative control; archive metadata checks; extraction preserves the temporary root's mode and ownership. |
| 17: version and translations | Version strings are validated; missing/invalid files yield escaped plain text. Bundled catalogs load independently of native page parsing. Dialog values use JSON encoding and help is rendered after catalog loading. | Version edge cases; locale switching; printf execution; injection checks; official native parser fixtures; all page entry routes. |
| 17: assistant interactions | Correct mode-setting binding, existing form-button references, validated submission, and safe popup output. | Browser dropdown/validation tests and rendered popup checks. |
| 19: endpoint help | Endpoint help describes the end point in the canonical source and all generated catalogs. | Catalog/source checks and rendered help in every locale. |
| 21: notification defaults | Informational notifications default off; saved choices survive updates. Background pauses record ownership and transitions. | Quiet and opt-in paths, duplicate suppression, manual pauses, overlapping tasks, inactive arrays, temperature transfer, restart/partial checks, and increment-window restrictions. |
| 22: mover detection | Validate mover PID, inspect process arguments, and recheck PID ownership. Recognize native mover and the tuned mover script identities. | Missing, malformed, stale, overflowing, and reused PIDs; valid native/tuned commands; unrelated commands and shell command strings. |

Partial-check validation also runs on the server before creating a marker or invoking `mdcmd`. Percentage bounds are derived from array size and stored in the running-check marker so later settings edits cannot change the stop point. History protocol fields remain English while presentation is translated. The Defaults action reloads the reset configuration before regenerating cron entries.

## Repository support configuration

The subsequent repository-only update adds five issue forms, 27 label definitions, chooser links, and a narrow publication allowlist. The installed plugin remains `2026.11.04.02`; its package bytes and runtime source are unchanged. Ten focused issue-form/publication regressions pass, including duplicate-YAML-key rejection, missing label detection, optional diagnostics, and rejection of arbitrary GitHub configuration. At that point the full suite contained 129 methods; the 124-method runtime qualification above remains the preceding complete run.

Install development dependencies with `python -m pip install -r requirements-dev.txt` and validate forms with `python -B scripts/check_issue_forms.py`. Publication checks verified 20 public file copies against reviewed bytes, all 27 live label names/descriptions/colors, and all three documentation contact links exposed by GitHub. The default-branch commit changes exactly seven issue-support files; its prior README/LICENSE blobs and the installed plugin package remain unchanged.

GitHub's blank-issue permission is viewer-specific: the authenticated maintainer can still create a blank issue, as documented, while the published chooser configuration disables it for ordinary contributors. The available browser redirects the chooser to GitHub sign-in, so authenticated visual rendering remains a manual check. No test issues or diagnostic uploads were created.

## Run the checks

```text
python -B scripts/build_i18n.py --check
python -B scripts/build_package.py
python -B scripts/check_branding.py
python -B scripts/check_runtime_references.py
```

Run the full Python suite on Linux or WSL:

```text
python3 -B -m unittest discover -s scripts -p 'test_*.py' -v
```

Run the actual browser fixtures from the repository root:

```text
npm ci --ignore-scripts
npx playwright install chromium
python -B tests/render_fixtures.py
npm run test:ui
```

The renderer uses the official Unraid Markdown and translation parsers preserved in `tests/fixtures/unraid/`, with source blob identifiers in `sources.json`. It deliberately performs native inline translation before evaluating plugin code. Synthetic native helpers and task commands are isolated in temporary directories. Browser cases cover 42 canonical locales and three native locale aliases across Settings, Plugins, assistant, popup, and history pages; Settings and assistant also receive mobile overflow checks. An unrelated native Scheduler Apply control is included as a negative control.

## Runtime cleanup checks

`scripts/check_runtime_references.py` combines PHP token reachability from entry points/callbacks with named page JavaScript references. The native parser API in `Legacy.php` is explicitly treated as externally callable. Structural references complement the actual runtime/browser tests; they do not establish every dynamic host interaction or branch. The cleanup regressions also cover configuration preservation, removal of stale installed integration files, and diagnostic-only handling of partial progress after its marker is missing.

## Languages

The bundled registry combines Unraid's official `languages.key` with published language-pack variants. Danish, Japanese, and Korean support both registry codes and language-pack codes. There are 42 canonical catalogs and 45 exported native catalogs. Runtime translation is offline and follows the current Unraid session locale; an empty session locale resets to English.

Catalogs cover labels, full dialogs, help, CLI text, history presentation, and notification templates. Source extraction, key coverage, protected markup/links, positional printf placeholders, unchanged prose, and actual formatting calls are checked. Arabic, Persian, and Hebrew use RTL presentation while editable machine values remain LTR. Names, paths, command arguments, notification severity codes, configuration keys, and persistent history tokens remain literal.

Translations were machine authored with structural and browser validation; they have not received native-speaker review. Maintainer catalog generation uses `python scripts/build_i18n.py --translate`, which contacts a translation service. `--check` and installed plugin operation use no translation service.

## Acceptance limits

These automated checks establish local source, fixture, and package behavior. The development agent did not perform live Unraid installation, native `upgradepkg`, scheduled array operations, reboot, physical sensor transitions, or native mover runs. The owner's subsequently reported completion of the discussed host checks is recorded above as separate evidence. Neither fixtures nor acceptance on an unspecified host establish every third-party mover implementation, historical/future Unraid build, or deployment environment.

## Scheduler layout regression in 2026.11.03.05

The native grid previously received extra definition terms containing late-rendered help. This displaced notification, mover, temperature, action-button, and history rows. Explicit Markdown block separation keeps each label paired with its control; custom-field wrappers are closed and action buttons share a native spaced wrapper. No host-wide CSS overrides are added.

`npm run test:ui` also runs 810 native-grid layout cases using the official `default-base.css` fixture with Git blob integrity checks. Both Scheduler and Plugins routes cover 45 locale codes, 1920/1280/390 widths, and daily/weekly/custom schedules. Checks include optional fields, disabled groups, expanded help, untouched native Scheduler controls, and an extra-help-label negative control that recreates the reported failure. The original source was confirmed to fail this matrix before the fix. This remains synthetic browser evidence rather than live-host acceptance.

## Completion/canceled notification regression in 2026.11.03.06

A successful operation keeps its final status in history even if an earlier increment left a canceled entry. Plus saves history and merges errors before sending its summary. Genuine cancellations and errors remain alerts.

A narrow wrapper around Unraid's native `notify` entry point suppresses matching parity-finish duplicates for a tracked run or a delivered Plus summary. New/unowned runs, changed errors, unknown state, unrelated alerts, and management commands pass through. The native monitor retains ownership of its own state. The installer preserves the original notifier and restores it on removal.

Completion tests execute the parity section of the verbatim, blob-verified `tests/fixtures/unraid/monitor`. A temporary notifier captures delivery without contacting external services. A barrier holds the real analyzer during delivery while a native snapshot attempts to emit: it must wait and then suppress its duplicate. Other cases preserve cancellation/errors, resolve stale terminal progress, retain native fallback on failure, preserve unrelated history, and check notifier install/update/removal and pass-through behavior.

The 62-test suite covers deterministic monitor overlap, duplicate analyzers, real cancellation/error outcomes, pause/resume timing, stale terminal progress, missing/unmatched history, higher error counts, delayed snapshots, invalid/unowned identities, native command/argument/output/exit-code passthrough, failed history/delivery, and notification-hook conflicts/upgrade/restoration. These checks do not establish live Unraid host acceptance.
