# Release notes

> Stable release: **2026.12.29.02** · Stable channel: **main** · Development channel: **dev** · Development release: **2026.12.29.01**

## 2026.12.29.02 stable

- Save Scheduler changes with custom SMART settings and keep a failed-save warning visible after reload. See [troubleshooting](Troubleshooting#scheduler-settings-return-to-their-previous-values).
- Respect [per-disk temperature limits](Temperature-Management) in settings, reports, background pause recovery and the final critical shutdown check.
- Update in Plugins, hard-refresh the webGUI and re-enter any unsaved changes. Use one settings tab and wait for Apply to finish.
- [Full stable release notes](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/blob/main/docs/releases/2026.12.29.02.md)

## 2026.12.29.01 development

- Save settings with temperature protection enabled on hosts with custom SMART settings. Review [per-disk limits](Temperature-Management) and re-enter unsaved changes.
- A failed Apply or Defaults leaves a warning on the settings page. See [troubleshooting](Troubleshooting#scheduler-settings-return-to-their-previous-values) and the [development release notes](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/blob/dev/docs/releases/2026.12.29.01.md).

## 2026.12.23.21 stable

- Start CLI and scheduled checks once and wait up to 30 seconds for progress. Distinguish command failures, unconfirmed starts and tracking problems.
- Filter History, trends, summaries and matching CSV exports by size and recorded Unraid version. Show version changes without guessing older values.
- Preserve native timestamps, errors, disk identity and pause durations. Keep partial results separate from full checks and avoid hiding native failures.
- Add optional SMTP reports for completions, increments and Assistant events. Preview HTML and printable PDFs, send a test, and regenerate recent reports.
- Review progress, pause reasons, temperature samples, performance comparisons and increment timelines. Choose report detail, attachments and server identification.
- Preview Assistant ranges in sectors, percentages or storage units. Use non-correcting presets, historical speed estimates, stop warnings and a live interactive sector map.
- Search logged sectors, confirm writes per web request, track progress and compare the last 25 Assistant results. A check can pass the requested endpoint.
- Protect pause ownership, restart checkpoints and partial bounds. Validate custom schedules and temperature offsets. Require verified clean completion before completion shutdown.
- Improve settings, notifications, translations and responsive layouts across all four themes. New installations and Defaults use syslog. New Assistant ranges default to 10 GiB.
- Update through Plugins and hard-refresh the webGUI. Existing Plus preferences, saved ranges and History are retained. Automatic email starts disabled.

[Full stable release notes](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/blob/main/docs/releases/2026.12.23.21.md)

## 2026.12.23.20 development

- Plus checks operation ownership before resuming or stopping work and requires a verified clean result for completion shutdown. Inspect **Main** if the Assistant cannot confirm a start or stop.
- [Assistant](Parity-Assistant) percentage calculations, marker navigation and progress reporting now respect exact boundaries. Hand-edited CLI corrections require a literal `1`.
- [History](Parity-History) preserves native failures and uses the original disk layout for comparisons when available. Email and PDF agree at the 15% slowdown threshold.
- Review the temperature offsets, schedule and logging destination after upgrading. Existing preferences stay in place. New installations and Defaults use syslog.
- [Read the complete development notes](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/blob/dev/docs/releases/2026.12.23.20.md).

## 2026.12.23.19 development

The Assistant now shows **Technical sector information** and the interactive sector map directly below the timing summary for any valid range. The aligned start, requested end and correction mode appear above the grid. You can still expand the map for a larger view.

## 2026.12.23.18 development

- Open **Technical sector information** in the [Assistant](Parity-Assistant) to inspect a map of logical sectors. Zoom, jump, expand or navigate historical P/Q entries. The legend distinguishes alignment, selection and the previous range.
- Drag across blocks, adjust a boundary or use Shift and the arrow keys. Range edits turn corrections off and leave starting the check to you.
- During a verified run, compare the observed position with the requested stop. The map shows data traversed and cannot diagnose disk health.
- Completed Assistant emails and PDF reports include a static sector map when a usable position was recorded. Historical log markers are separate from the native error count.

## 2026.12.23.17 development

- The [Assistant](Parity-Assistant) recognizes a saved range matching the old 100-sector default and offers a 10 GiB preview when it fits. Suggestions use historical speed and the fallback monitor interval. They prepare a non-correcting range without starting the check.
- Short scan times now show **Under 1 second** with the millisecond estimate underneath. The endpoint watcher summary shows estimated stop time, possible total scanned and extra data.
- Expand the preview to inspect individual historical checks, fallback estimates and exact sector information. The zoomed scale explains how it relates to the full array. Any change to the aligned start remains visible.

## 2026.12.23.16 development

- The [Assistant](Parity-Assistant) accepts decimal MB, GB and TB and binary MiB, GiB and TiB alongside sectors and percentages. The 1, 10, 50 and 100 GiB shortcuts prepare a non-correcting range from your start point.
- Fresh configurations select 10 GiB. Updates preserve saved boundaries, including the old 100-sector selection.
- Compare the selected size with total capacity, expand the historical speed calculation and see subsecond estimates in milliseconds. Short ranges carry a warning when a check could pass the endpoint between observations.
- A temporary watcher samples a verified Assistant run about once per second. The configured monitor remains available for recovery. The preview estimates extra data for both intervals. Native updates and stop delays can take longer.

## 2026.12.23.15 development

- The [Assistant](Parity-Assistant) shows full-array coverage separately from a magnified sector range. A selection of 100 sectors is 51.2 kB. Very small coverage appears as `<0.001%`.
- Estimates prefer full checks matching layout, size and correction mode. Older Plus results and native same-size checks can supply a fallback. The preview reports how many checks contributed and flags missing layout or correction information.
- The Assistant follows Black, White, Gray and Azure across the form, live status, results and dialogs.

## 2026.12.23.14 development

- Review the requested sectors, aligned start, array coverage and estimated active time before sending a check. The web form defaults to non-correcting and requires confirmation for writes.
- Search for repeated P or Q errors, group nearby sectors and prepare a range with a margin. Preparing a range leaves the array idle.
- Follow the observed position, error count, elapsed time and stop status. Plus checks the current capacity and blocks new requests while the array is stopping.
- Keep up to 25 Assistant results separately from full History. Compare earlier matching checks, download a technical PDF or delete saved results.
- Enable specific Assistant emails and optional PDF attachments under Email reports. All Assistant delivery options start disabled.

See [Parity Assistant](Parity-Assistant) and [Email reports](Background-Tasks-and-Notifications#email-reports).

## 2026.12.23.13 development

- Keep [Assistant](Parity-Assistant) ranges when the first matching observation arrives late. Remember percentage inputs after reopening.
- Keep recorded errors through counter resets. Check completion identity before shutdown or suppressing native notifications. Preserve restart positions across repeated stop events and report checkpoint write failures.
- Wait for cooling when heat overlaps backup or mover. Confirm delayed pause times against the same operation. Ignore old [schedule](Scheduling) callbacks after Apply.
- Distinguish active time from time spent paused before a cancellation or failure. Preserve later native failures in [History](Parity-History) and compare older reports when a matching size is available.
- Accept exact one-degree decimal gaps. Ignore hidden Custom entries in Daily and Weekly modes. Close previews with Escape after clicking the email. Collapsing Email reports cancels a pending preview.

Hard-refresh the webGUI after updating. Existing settings are retained.

## 2026.12.23.12 development

[Preview email and PDF](Background-Tasks-and-Notifications#email-reports) opens in a dialog. Switch tabs to inspect the message and attachment, move between pages, zoom or download the PDF. Closing the preview returns you to the settings. Hard-refresh the webGUI after updating.

## 2026.12.23.11 development

Preview a sample or recent History result without SMTP. Customize the email and PDF, then send the last completed report to the saved recipient after confirmation.

See pause reasons, conditional estimates and comparisons with similar checks. The detailed PDF adds timelines, speeds, sampled temperatures and technical notes. Individual drive slots, server identification and an HTTPS link are optional. Hard-refresh the webGUI after updating.

## 2026.12.23.10 development

[Email reports](Background-Tasks-and-Notifications#email-reports) and PDF attachments now show the outcome, progress and active share of elapsed time together with the technical measurements. Late native pause times correct runtime in History and reports.

Hard-refresh after updating. An older settings page prompts you to reload if the saved configuration changed. Pending reports are skipped when their settings change. The form checks login field sizes and distinguishes busy settings, storage faults and unavailable mail transport.

## 2026.12.23.09 development

The [email settings](Background-Tasks-and-Notifications#email-reports) buttons and feedback now line up with the center of the recipient field, including when buttons wrap. Hard-refresh the webGUI after updating.

## 2026.12.23.08 development

Unraid validates the session token before passing web requests to the plugin. Plus now accepts those requests while checking its own header. [Email settings](Background-Tasks-and-Notifications#email-reports) can be saved, tested and removed again. The buttons and messages are centered across the panel. A rejected HTTP request shows its status code.

After updating, hard-refresh the page and re-enter any settings that failed to save. A successful save enables **Send test email** even when automatic delivery is **Off**.

## 2026.12.23.07 development

The [Assistant](Parity-Assistant) keeps its original range after a verified native resume. [History](Parity-History) excludes matching partial results, unknown actions and invalid dates from full-check statistics. Reports retain active time and errors across external pauses and resumes.

Completion shutdown requires an error-free result and a final check after the warning. [Critical temperature](Temperature-Management) offsets must leave a positive threshold. Plus rejects conflicting restart evidence and preserves startup classification across monitor calls.

[Settings](Settings-Reference) preserve hidden preferences and exact minutes. [Custom schedules](Scheduling) reject impossible dates and overlapping times. Status reports pending native state as unknown, identifies Q parity syncs and lists temperature when missing readings block automatic resume.

## 2026.12.23.06 development

A new scheduled check keeps its pause policy while the previous [email report](Background-Tasks-and-Notifications#email-reports) is in transit. Plus captures the first increment when a backup or mover immediately pauses work. Reports retain higher observed error counts and use the same elapsed time as History.

Restart rejects positions beyond the saved progress checkpoint. The [Assistant](Parity-Assistant) checks the endpoint on the first confirmed observation and waits for consistent finish information. [History](Parity-History) keeps unrelated records separate and reflects late native errors, cancellations and failures.

Short stepped ranges work in [custom schedules](Scheduling). Turning off all increments preserves saved custom expressions. Preview uses server time. Critical temperature checks run before schedule processing.

## 2026.12.23.05 development

The **Email reports** arrow lines up with the **History** button when the section is open or closed. The SMTP fields keep their existing layout.

## 2026.12.23.04 development

Find [Email reports](Background-Tasks-and-Notifications#email-reports) below History. The centered dropdown uses Scheduler's responsive field layout. Saved settings and delivery behavior are unchanged.

## 2026.12.23.03 development

Opt into [email reports](Background-Tasks-and-Notifications#email-reports) after a tracked operation, at each increment pause or both. Send a sample to test SMTP, the formatted email and the PDF. Protect saved credentials and flash backups.

## 2026.12.23.02 development

Plus now confirms a consistent start and checks that the original request still owns the operation. A later manual check keeps its own schedule. A [tracking warning](CLI-Reference#confirmed-native-transitions) means the check is running. Leave it running and inspect its status.

[Parity History](Parity-History) preserves unreadable metadata for recovery and uses the recorded size when a successful check clears its size at the end. Canceled checks no longer use the full size to calculate speed. Changing marker visibility or expanding filters retains the selected measurement.

## 2026.12.23.01 development

[CLI checks](CLI-Reference#confirmed-native-transitions) and scheduled starts now allow up to 30 seconds for native progress to appear. A CLI warning distinguishes unconfirmed startup from a failed command. Check status before retrying.

[Parity History](Parity-History#compare-parity-checks) links the size and Unraid version filters to results, summaries, trends and matching downloads. New operations record observed versions. Older entries retain their original details.

## 2026.12.22.02 stable

[Parity History](Parity-History) includes dated four-field entries, explains skipped rows and distinguishes missing details from recorded values. The browser remembers your page size. Pagination scrolls the results area and desktop dialogs can use more of a wide screen. Plus detects scheduled checks launched directly by the cron daemon or through a shell.

Read the [full release notes](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/blob/main/docs/releases/2026.12.22.02.md) for upgrade and testing guidance.

## 2026.12.22.01 development

[Parity History](Parity-History) includes dated four-field entries from early Unraid releases. Expand **Records skipped** to see counts by reason. History remembers the page size in your browser and keeps paging inside the results area. Plus also detects checks launched directly by the cron daemon. Missing triggers stay unassigned.

## 2026.12.21.04 stable

Restore [Parity History](Parity-History) on Unraid 7.4.1 while preserving the original command backup, saved settings and existing history. The wider dialog includes expandable records, search, filters, local downloads and full-check trends. Review [channel switching](Installation-and-Migration#switching-plus-channels) before downgrading.

## 2026.12.21.03 development

[Parity History](Parity-History) opens wider on desktop and gives runtime and elapsed time more space. Mobile layout and saved dialog widths still apply.

## 2026.12.21.02 development

Browse [History](Parity-History) in a sortable table or compact cards. Expand records for increments and observed waits, filter by date or outcome, and download local CSV or JSON files. Compare full parity checks by size across five metrics. Checks that finish with errors now have a distinct result.

Review the [downgrade limit](Installation-and-Migration#switching-plus-channels) before installing dev.

## 2026.12.21.01 development

Fix Parity Operation History showing only `0` on Unraid 7.4.1. The update preserves the native history log, original command backup and Plus settings. Review the [downgrade limit](Installation-and-Migration#switching-plus-channels) before switching to dev.

## 2026.12.15.02 stable

- Verify completion against the last tracked native segment. Retry failed History writes across later runs and base shutdown on the matching saved result.
- Recheck ownership and blockers before resume. Use the Assistant's captured native start to verify stop ownership and report explicit CLI outcomes.
- Detect overlapping Custom schedules, recover missed edges and settings transactions, keep monitoring cadence current, and verify temperature readings and live backup workers.
- Harden native hook and package ownership, restrict dispatcher routes to CLI, verify browser notice acceptance, rotate the flash log, and refresh offline help.

Read the [complete changes since stable 2026.12.05.04](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/blob/main/docs/releases/2026.12.15.02.md).

## 2026.12.15.01 development

- Verify the terminal result against the last tracked native segment. Keep progress available to retry History writes, including after another operation starts.
- Fence Plus native transitions with current driver state and capture the Assistant's accepted start under the command lock.
- Validate temperature thresholds and live backup signals, recover malformed settings transactions and missed schedule edges, and refresh monitoring cadence as activity changes.
- Reject conflicting Custom edges, report CLI outcomes, verify browser summary acceptance, and keep read-only views free of state changes.
- Protect native hook backups and CLI ownership during installation. Build packages from reviewed inputs and refresh offline help.

## 2026.12.05.04 stable

- Recheck critical temperatures before shutdown and preserve explicit pauses across Plus windows and restarts.
- Apply and recover Scheduler settings together with cron. Preview draft windows and see the native check schedule when available.
- Inspect blockers, hook health, and the last restart through Scheduler status and the CLI. Review the Assistant's effective range and observed result.
- Filter History by outcome and inspect sampled waits. Preserve notification fallback and native hook ownership during updates.

See the [complete stable release notes](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/blob/main/docs/releases/2026.12.05.04.md).

## 2026.12.05.03 development

- Recheck available temperatures, limits, and policy after a critical shutdown warning.
- Retain explicit pauses across automatic resume attempts and verified restarts. Commit Scheduler settings and cron together and recover interrupted activation.
- Inspect blockers, hook health, and the last restart through Scheduler status and the CLI. Preview draft increment schedules and the native check schedule.
- Review the effective Assistant range and recorded result. Filter History by outcome and inspect observed wait times.

## 2026.12.05.02 development

- Serialize Assistant starts and validate the observed correction mode, size, and offset before claiming a bounded check. Retain stop ownership while native state is unavailable.
- Keep Assistant diagnostics separate from later full checks. Reject reversed or equal percentage endpoints and disable Check on stopped arrays.
- Save Plus history in private annotations merged into the History view. Preserve concurrent native records and suppress duplicate notices after verified delivery.
- Keep Custom schedule state under cron control and restore the previous schedule if activation fails. Restore verified automatic pause ownership after an offset restart.
- Handle unavailable temperature readings in Celsius and Fahrenheit. Render localized read-check labels once.
- Validate native backup executability before removal. Stage and validate the complete package output set before replacement and check issue links in the selected candidate.

## 2026.12.05.01 development

- Limit offset restart to cleanly interrupted full parity/read checks. Match the saved operation and leave active native operations alone. Interrupted Assistant checks keep their diagnostics and end with the array stop.
- Request completion shutdown only after a verified successful run has been saved to history. Recheck the same completion and saved policy before powering off.
- Match mover, backup, and heat pause ownership to the kernel run. Keep scheduled resume blocked when a background pause transfers to heat.
- Preserve native completion alerts until Plus confirms delivery. Keep duplicate suppression for matching delivered summaries and confirmed paused increments.
- Keep Plus increment jobs inactive with native cumulative mode. Recover Apply when switching away from an invalid Custom schedule.
- Label saved temperature offsets in Celsius on every host. Validate native command availability before installing.

## 2026.11.04.05

- Point the plugin manager's **Support Thread** link to the [dedicated Unraid forum topic](https://forums.unraid.net/topic/201158-plugin-parity-check-tuning-plus/).
- Keep GitHub Issues for structured reports and synchronize the README, wiki, and Community Applications support links.
- Manifest and documentation update only; runtime files, language catalogs, saved settings, and native integration behavior are unchanged.

Local qualification passed: 21 focused channel/installer tests on Linux, package/source and checksum checks, documentation/wiki validation, and all 42 language catalogs. The runtime archive is byte-identical to the preceding version.

## 2026.11.04.04

First stable Plus release. This release brings the reviewed development fixes, independent Plus branding, offline language support, and separate stable/development update channels to `main`. The changes below are cumulative from the previous plugin's distributed `2026.04.24` baseline, including defects found and repaired during Plus development.

### Original repository issues resolved in Plus

All five open upstream reports reviewed for this release are addressed below. These are fixes in Plus; the original repository's tickets remain under its own maintainer's control. The [issue remediation guide](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/wiki/Issue-Remediation) links each original report and records the implementation and synthetic evidence.

| Original issue | Reported problem | Resolution included in this release |
| --- | --- | --- |
| #16 | Installing the old package could change filesystem-root permissions/ownership and break SSH authentication. | Root-owned deterministic archives exclude the filesystem-root entry and unrelated paths. Validation rejects unsafe paths, entry types, ownership, and modes; extraction tests preserve destination-root metadata. This prevents the packaging defect rather than changing permissions on an already affected host. |
| #17 | The version was missing and the page emitted an invalid HTML tag. | Read the matching Plus runtime version file, validate the numeric version, and escape its presentation. Missing, empty, malformed, or HTML-looking values display a plain-text unknown fallback. |
| #19 | End-point help described the start point. | Correct the canonical end-point help and all generated offline catalogs; verify the rendered help. |
| #21 | Fresh installs unexpectedly sent informational mover/background notifications. | Default informational notifications off while retaining automatic pause/resume handling and saved user choices. Opted-in messages follow actual task transitions. |
| #22 | Mover detection counted process-name matches and could identify unrelated processes. | Use the mover PID file with validated numeric PID and process arguments; support native and tuned mover identities and reject missing, malformed, stale, reused, overflowing, or unrelated identities. |

The remaining sections include connected defects found while repairing those reports, the later code audit, and the subsequent Plus regressions and cleanup.

### Installation and migration

- Install the stable manifest through **Plugins > Install Plugin**: `https://raw.githubusercontent.com/alexphillips-dev/Parity-Check-Tuning-Plus/main/parity.check.tuning.plus.plg`.
- Remove the previous tuning plugin and conflicting integrations before the first Plus installation. Finish active array work before changing hook ownership.
- Plus has its own settings/state directory and `parity.check.plus` CLI. Original settings and in-progress markers are not imported automatically; recreate the desired settings through the Plus UI.
- Ordinary Plus updates preserve saved preferences and native backups. **Defaults** deliberately resets preferences, and uninstalling Plus deletes its configuration and state. Do not uninstall merely to switch Plus channels.
- Stable installations keep both update and package-download URLs on `main`. Development installations stay on `dev`. Explicitly installing the other manifest changes channels; equal/older versions may need native **Force Install**. Review the target version before a deliberate downgrade.

### Scheduling and operation controls

- Correct daily/weekly execution windows, overnight resume boundaries, and weekly day handling. Resume boundaries are inclusive and pause boundaries exclusive, including overnight and week crossings. Custom increment windows survive idle observations and unrelated monitor changes, and are cleared when their pause/resume schedule changes.
- Validate custom cron syntax, reject identical pause/resume times and injected commands, and preserve the last valid schedule after invalid input. Cron files are replaced only after successful validation and writing. Reject a zero-minute monitoring interval instead of replacing valid jobs with an invalid schedule.
- Verify native command success and observed state before announcing starts, pauses, resumes, cancellations, or restarts. Failed transitions retain appropriate ownership/retry state rather than reporting success.
- Preserve native argument quoting and observe state after commands. Correct scheduled/manual/automatic trigger ownership and the CLI correction preference; an unclean-start observation no longer reclassifies a rebuild as a parity check.
- Run native observation after the command, preserving every quoted argument and the native exit status. Bare check callbacks no longer read a missing optional argument, and padded parent-process names do not lose scheduled classification.
- Require a started array and an observed active operation for a full-check start. Map the native correction preference correctly; a missing preference defaults to non-correcting. Failed cancellation retains ownership and does not announce cancellation; successful cancellation retains the operation description.
- Handle missing, malformed, stopped, and overflowing native state safely while refreshing descriptions after state reloads. Marker timestamps now record the actual creation time.
- Correct detection of either parity slot and active/idle/paused CLI status. Applying Defaults reloads reset preferences before regenerating cron entries.

### Mover, backup, temperature, and restart handling

- Detect native/tuned mover activity using a validated PID and process identity, avoiding unrelated processes that merely contain the word mover. Retain the supported backup/restore marker paths.
- Coordinate overlapping mover/backup pauses, preserve manual pauses, transfer ownership correctly, and resume only when the relevant background, thermal, restart, partial-check, and increment-window restrictions clear.
- Explicit CLI pause relinquishes background resume ownership, including when the operation was already paused. Failed background or heat pauses claim no pause; failed resumes keep their markers so later monitoring can retry.
- Default informational mover/backup notifications to off for fresh installs; automatic pause/resume remains separately controlled and saved choices survive updates. Opted-in transition messages are not repeatedly duplicated.
- Follow native warning/critical temperature inheritance, including per-disk, SSD/NVMe, inherited, and explicitly disabled limits. Invalid saved offsets no longer stop monitoring with arithmetic errors.
- Separate critical-temperature shutdown from completion shutdown and heat-pause preferences. Check available critical temperatures before idle/stopped/partial exits, including pool disks, and reread the saved policy before shutdown.
- Validate saved restart positions, ranges, correction/action fields, operation identity, enabled policy, and disk assignments. Detect removed/replaced disks, bound restart polling, preserve trigger information, and reject failed attempts without a false success notification.
- Detect added or missing array assignments as well as removed/replaced disks, excluding pool disks from the restart identity snapshot. Check the current restart preference before acting. Each cancellation/start wait is limited to six five-second observations rather than waiting indefinitely.

### Completion, notifications, progress, and history

- A completed operation no longer inherits a stale canceled result from an earlier increment. Save history and merge errors before sending the completion summary.
- Coordinate native parity-finish delivery with operation identity, completion locking, and delivered-summary receipts to prevent misleading duplicate canceled notifications after a successful Plus summary.
- Preserve real cancellations, failures, new errors, unrelated notifications, and native delivery fallback when state is unowned/corrupt or delivery fails.
- Prevent duplicate pause/resume/stop/restart observations from double-counting runtime or increments. Retain correction labels, native action tokens, historical temperature annotations, and supported progress delimiter/history formats.
- Preserve the initial correcting/non-correcting policy after terminal native metadata clears. Resolve stale terminal progress only against the matching final native operation, and retain correct final time, elapsed time, runtime, increment count, and merged errors.
- Serialize duplicate analyzers and native finish delivery. Delayed snapshots still match the intended operation; higher native error counts, aborted runs, invalid receipts, failed history writes, and failed Plus delivery keep native warning/fallback delivery available. The notification wrapper passes unrelated commands, arguments, output, and exit status through.
- Limit canceled-history cleanup to the matching operation; retain unrelated rows and handle missing/malformed history safely. Escape history output.
- Render supported five-through-ten-field history rows without arithmetic errors from nonnumeric durations, missing-subtype warnings, or malformed header cells. Persisted history text cannot become HTML. Preserve corrupt progress for diagnosis rather than crashing analysis or suppressing native fallback.
- Partial progress with a missing running marker stays diagnostic-only and cannot produce full-check history, a full-check completion summary, or completion shutdown.
- Correct conflict/unknown-trigger diagnostics and native Unraid version-boundary checks at 6.10.3 and 6.11.0.
- Remove the extra dollar sign in trigger-conflict diagnostics and the undefined variable in unknown-trigger warnings. Include exactly 6.10.3 and 6.11.0 in their respective supported feature branches.

### Assistant, settings, and interface

- Repair Assistant mode selection, form/button references, sector-message popup paths/case, and escaped syslog output. Correct endpoint help and version display.
- Validate sector/percentage ranges on the server before invoking native commands; bind immutable bounds and correction policy to the actual partial operation. Stale markers cannot cancel another run, and failed stop requests retain retry state.
- Remove the ownership marker after a failed partial start, without claiming a started operation. Display the running operation's saved range and correction choice rather than later edited settings. Emit one valid language attribute in the syslog popup, with no undefined language variable or duplicate attribute.
- Keep Settings and Assistant labels/controls aligned in the native responsive grid, including conditional fields, expanded help, desktop/mobile layouts, and unrelated native Scheduler controls.
- Defaults can recover invalid schedules. Each actual submission selects its own command, so a blocked/canceled reset cannot turn a later Apply into another reset.
- Restore a compact normal-size plugin header and concise description, removing the oversized heading and broken inline image. Escape saved form values and retain native current/legacy history dialogs and parser fallback.

### Languages, installation safety, and maintenance

- Bundle **42 offline language catalogs**, three native aliases, and **45 native exports**, covering settings, help, dialogs, CLI text, history, and notifications. Arabic, Persian, and Hebrew support RTL presentation. Stored machine/protocol values remain language-independent.
- Load translations after native early parsing so settings, full help, dialogs, and notification/CLI templates translate reliably. Safely encode translated JavaScript/HTML and retain positional formatting placeholders and native parser fallback. Resolve Danish/Japanese/Korean aliases; empty or unknown locales reset to English instead of retaining a previous language.
- Keep action names and stored history descriptions in English even when their presentation is translated. Translate testing-mode CLI descriptions without translating command tokens. Invalidate only Plus translation caches during installation/removal, preserving other plugins' cached translations.
- Reject unsafe package paths/types/ownership/modes and filesystem-root metadata; use deterministic root-owned packages and preserve an existing archive if staged package validation fails.
- Keep archive MD5/SHA256 values, manifest snapshots, and checksum sidecars in sync. Check case-sensitive installed paths and source/package parity before publishing.
- Enforce native hook ownership, preserve original command/history/notification backups, block missing/foreign integrations, and restore native hooks on removal.
- Remove unfinished Docker/container controls, the unimplemented CLI history placeholder, unused helpers/branches/assignments, redundant UI logic, inert refresh integration, and nine event handlers with no operational work. Retain GUI history, six operational lifecycle hooks, and working native compatibility. Upgrades remove retired installed files while preserving saved configuration.
- Add detailed README/wiki guidance, five issue forms, a reviewed label catalog, synthetic/browser regressions, original-plugin comparisons, runtime-reference checks, and exact-index publication/privacy checks. GPLv2 and required original copyright/permission notices remain.
- Keep local agent instructions, editor/assistant sessions, credentials, private host data, downloaded tools, and generated reports out of publication. Review exact staged bytes and package members rather than relying on ignore rules.

### Verification and remaining limits

The runtime entering this release passed the combined **134-test Python suite**, **225 browser page cases**, **945 native-grid layouts**, locale checks, package/source parity, and Windows/Linux reproducibility checks. The offline original/current checker covers **602 executable comparisons**, with additional cron and native temperature matrices documented in the repository. Final stable-candidate checks are recorded in the validation guide.

The owner reports completing the discussed live Unraid acceptance checks for the prior runtime. That is separate from automated fixture evidence; no host/version/log details are published. This stable promotion changes release/channel metadata and documentation, not installed runtime code. The declared minimum remains Unraid **6.9.2**; testing does not certify every host, historical/future build, or third-party integration. Translation wording is machine-authored and has not received complete native-speaker review. Partial checks stop through periodic monitoring and can run beyond the selected endpoint; they do not replace a full parity check.

See the [installation and migration guide](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/wiki/Installation-and-Migration), [validation record](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/blob/main/docs/VALIDATION.md), and [original-plugin comparison](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/blob/main/docs/UPSTREAM-COMPATIBILITY.md).

## Development history

## 2026.11.04.03

- Prepare distinct stable/main and development/dev self-update and package-download channels without changing plugin identity, saved preferences, native hooks, or installed runtime code.
- Reject unknown, mixed, or foreign channel URLs before writing package artifacts.
- Add build previews and isolated candidate roots, plus channel-aware package/documentation validation.
- Verify dev/main package identity, historical artifact preservation, failure-before-write behavior, and settings/native-backup preservation during explicit channel changes.
- Document both installation URLs, stable availability after promotion, explicit switching and native reinstall/downgrade controls, and owner-reported live acceptance.

This update is published on dev. Main promotion and public release remain separate authorized actions. See the [channel guide](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/blob/main/docs/STABLE-CHANNEL.md).

Local qualification passed: 134 Python tests, dev and isolated-main package/documentation validation, 17 focused installer cases, all language catalogs, and matching Windows/Linux archive bytes. Installed runtime source/package bytes are unchanged; the owner reports completing the prior runtime's discussed host acceptance checks.

## 2026.11.04.02

- Fix Settings submission so Defaults can recover invalid schedules and a canceled reset cannot turn a later Apply into another reset. Actual browser submitter selects the command on every attempt.
- Pin the original upstream repository/package and compare defaults, operation policies, native state, cron output, formatting, and notification arguments with current source.
- Add an offline checker with 602 executable comparisons and a negative control that detects a changed setting binding.
- Add 48 legacy-progress cases across four version branches, six operation/correction variants, and both delimiter representations; verify timing, native actions, history fields, and one delivered summary.

See the [original-plugin compatibility review](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/blob/main/docs/UPSTREAM-COMPATIBILITY.md) for the pinned baseline, intentional differences, exact evidence, and remaining live-host acceptance.

Local qualification passed: 124 Python tests including 48 legacy-input subcases, 225 browser page cases, 945 native-grid layouts, 42 catalogs, and source parity for 114 packaged files. The offline upstream checker passed all 602 comparisons on Windows and Linux.

## 2026.11.04.01

- Remove the unfinished Docker/container settings, empty selection callback, unused container-list helper, and experimental UI initialization. Normal updates preserve saved retired values; the runtime ignores them. Defaults intentionally resets to the current defaults.
- Remove the inert refresh page and nine no-op event dispatchers from the package. Upgrade cleanup removes those files from existing installations. Retain six operational lifecycle dispatchers.
- Remove uncalled suffix, inverse-temperature, and severity helpers; the unimplemented CLI history handler/help entry; never-produced starting/spinup marker constants; discarded assignments; and obsolete commented-out implementations.
- Remove duplicate page state reads/initialization, redundant Assistant forwarding code, repeated native configuration imports, an already-aligned restart adjustment, and one-iteration ownership lookup scaffolding.
- Preserve native parser/Markdown compatibility, current/legacy native history dialogs, live notification coordination, original notices, and valid older progress annotations.
- Keep marker-lost partial progress diagnostic-only so it cannot generate a full-check history row, completion summary, or completion shutdown.
- Replace the historical design-notes document with source-grounded kernel units and progress fields in the architecture/state guides.
- Add structural runtime-reference validation, installation cleanup regressions, and browser assertions for retired controls and retained compatibility paths.

Local qualification passed: 122 Python tests, 225 browser page cases, 945 native-grid layouts, 42 catalogs with 336 active messages each, and source parity for 114 packaged files. Windows/Linux package bytes match; the cleanup report records the SHA256 and acceptance limits.

See the [cleanup report](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/blob/main/docs/CLEANUP-2026.11.04.md), [architecture](Architecture), [configuration/state protocol](Configuration-and-State), and [installation cleanup](Installation-Hooks-and-Removal).

## 2026.11.03.07

- Verify native pause, resume, full-check, partial-check, cancellation, and restart outcomes before announcing success or transferring ownership.
- Correct CLI correction-mode mapping, automatic-check classification, and scheduled/restarted trigger metadata.
- Separate critical-temperature shutdown from completion shutdown; use native temperature inheritance and monitor idle, stopped, partial, and pool disks.
- Validate restart state and disk identities, bound restart polling, and scope canceled-history cleanup to its operation.
- Repair weekly/overnight increment windows and validate cron expressions before atomically replacing working schedules.
- Bind partial checks to a kernel operation and immutable range; preserve retry state after failed transitions.
- Prevent duplicate progress accounting, preserve correction labels, and keep native notifications available for corrupt progress.
- Escape saved fields and history text, tolerate malformed history, and align Assistant settings in the native grid.
- Retire the nonfunctional native-button scaffold and extend synthetic and browser regressions.

## 2026.11.03.06

- Keep the final progress/kernel result and finish time when replacing stale canceled history; merge errors before the summary.
- Serialize analysis and matching native finish delivery; guard duplicates with operation identity and a delivered-summary receipt.
- Preserve cancellations, errors, new/unowned runs, unrelated notifications, and delivery fallback.
- Back up and restore the notification hook; expand the synthetic suite to 62 tests.

## 2026.11.03.05

- Separate inline help from Markdown setting rows so Scheduler labels and controls remain paired in the native responsive grid.
- Keep action buttons in the control column and close custom-schedule field wrappers.
- Add 810 native-stylesheet layout cases across both settings routes, all locale codes, three widths, and daily/weekly/custom schedules, with conditional fields, expanded help, and a malformed-row negative control.

## 2026.11.03.04

- Restore a compact, normal-size bold plugin-name header above the short Plugins-page description.

## 2026.11.03.03

- Condense the installed Plugins-page description to a feature summary, settings location, and documentation link.
- Remove the large Markdown heading and broken relative image from that description.

## 2026.11.03.02

- Safe archive paths/types/permissions and deterministic ownership; failure-safe staged replacement.
- Validated PID-based mover identity.
- Informational background notifications off by default; saved preferences retained.
- Pause ownership, overlap, manual-pause preservation, temperature/window/restart/partial restrictions.
- Correct assistant setting selection, button references, range validation, endpoint help, and escaped popup output.
- Server-side partial validation and stored end bounds.
- Safe version fallback and stable history identity across languages.
- Defaults/config reload and active/idle status repairs exposed by connected tests.
- 42 offline catalogs, 368 messages each, and three native aliases.
- Actual native parser fixtures, 40 synthetic tests, 225 browser cases.
- Detailed README/wiki and explicit dev publishing policy.

Live install/lifecycle/mover/temperature acceptance and native-speaker review are separate.

## 2026.11.03.01 local baseline

Established Plus runtime/configuration/CLI/UI/translation identities, replaced active project metadata, removed historical distributions/editor sessions from the active tree, and retained required notices/history. The current development candidate supersedes that local baseline.
