# Parity Check Tuning Plus

![Parity Check Tuning Plus](parity.check.tuning.plus.svg)

**Maintainer:** [alexphillips-dev](https://github.com/alexphillips-dev)
**Stable release:** `2026.12.23.21`
**Development release:** `2026.12.29.01`
**Update channels:** `main` (stable), `dev` (development)
**Minimum declared Unraid version:** `6.9.2`

Parity Check Tuning Plus adjusts when long-running Unraid array operations run. It can split selected operations into scheduled increments, pause operations around mover or supported appdata backups, and respond to disk temperature conditions. It also provides extended parity history and an assistant for investigating reported parity-error sectors.

The normal scheduled workflow starts with an array operation initiated by Unraid. The plugin manages its execution after it starts. Explicit CLI and assistant commands can initiate operations, so review those controls separately.

Stable releases are published on `main`. Read the [current stable release notes](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/blob/main/docs/releases/2026.12.23.21.md) and the [first stable release notes](docs/releases/2026.11.04.04.md) before migrating.

The [2026.12.29.01 development release](docs/releases/2026.12.29.01.md) fixes Scheduler saves with custom SMART settings and refreshes per-disk temperature limits. Re-enter any changes that did not save. If Plus rejects Apply or Defaults, the settings page keeps a warning visible until a successful save or reboot.

The `2026.11.04.05` metadata update connects the plugin manager's **Support Thread** link to the [Unraid forum topic](https://forums.unraid.net/topic/201158-plugin-parity-check-tuning-plus/). See the [update notes](docs/releases/2026.11.04.05.md).

The cumulative notes cover all five reviewed original issue reports (#16, #17, #19, #21, and #22), the completed/canceled notification fix, and every connected repair from the source audit and later Plus development. The [issue remediation guide](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/wiki/Issue-Remediation) summarizes those reports and their evidence.

The [2026.12.23.20 development release](docs/releases/2026.12.23.20.md) strengthens range validation, operation tracking and the checks before completion shutdown.

The [2026.12.23.17 development release](docs/releases/2026.12.23.17.md) helps you choose an Assistant range, understand estimated stopping time and compare possible total scanning with your requested size.

The [2026.12.23.16 development release](docs/releases/2026.12.23.16.md) adds Assistant capacity units, range presets, a breakdown of historical speeds and a one-second endpoint watcher.

The [2026.12.23.15 development release](docs/releases/2026.12.23.15.md) improves Assistant History detection, explains small ranges and follows all four Unraid themes.

The [2026.12.23.14 development release](docs/releases/2026.12.23.14.md) adds Assistant range previews, searchable parity sectors, live progress, saved comparisons, PDF exports and optional alerts.

The [2026.12.23.13 development release](docs/releases/2026.12.23.13.md) protects delayed Assistant starts, keeps recorded errors through counter resets, and checks restart and completion evidence. It also fixes overlapping cooling holds, stale schedule callbacks, History timing, settings validation and report previews.

The [2026.12.23.12 development release](docs/releases/2026.12.23.12.md) opens email and PDF previews in one dialog with page navigation, zoom and download controls.

The [2026.12.23.11 development release](docs/releases/2026.12.23.11.md) adds report previews without SMTP, optional server identification, history comparisons, finish estimates and PDF timelines.

The [2026.12.23.10 development release](docs/releases/2026.12.23.10.md) redesigns [email reports](#email-reports-on-dev) and PDF attachments, corrects delayed pause timing and protects against sending to a changed recipient.

The [2026.12.23.09 development release](docs/releases/2026.12.23.09.md) centers the buttons and status messages under the recipient field in [Email reports](#email-reports-on-dev).

The [2026.12.23.08 development release](docs/releases/2026.12.23.08.md) restores saving, testing and removing email settings after Unraid checks the session token.

The [2026.12.23.07 development release](docs/releases/2026.12.23.07.md) protects bounded Assistant checks after native resumes, verifies restart and shutdown decisions, and corrects increment timing, History, status and schedule validation.

The [2026.12.23.06 development release](docs/releases/2026.12.23.06.md) protects scheduled pauses during email delivery, checks restart offsets against progress, and improves partial checks, scheduling and History reconciliation.

The [2026.12.23.05 development release](docs/releases/2026.12.23.05.md) lines up the Email reports dropdown arrow with the History button.

The [2026.12.23.04 development release](docs/releases/2026.12.23.04.md) moves Email reports below History and aligns its controls with Scheduler.

The [2026.12.23.03 development release](docs/releases/2026.12.23.03.md) adds optional [SMTP email reports](#email-reports-on-dev) with a printable PDF and a test button.

The [2026.12.23.02 development release](docs/releases/2026.12.23.02.md) checks ownership before applying incremental schedules, reports tracking failures, protects damaged History metadata and keeps the selected chart measurement when toggling markers. Completed checks retain their speed measurement when Unraid clears the operation size.

The [2026.12.23.01 development release](docs/releases/2026.12.23.01.md) allows up to 30 seconds for delayed CLI and scheduled starts. Filter History by array size and recorded Unraid version across records, summaries, trends and matching CSV downloads. New operations include observed versions in details and downloads. Missing sizes and versions remain unknown.

The [2026.12.22.01 development release](docs/releases/2026.12.22.01.md) shows dated four-field History records, explains skipped entries and remembers the page size in your browser. It also recognizes checks launched directly by the cron daemon. Older rows retain their recorded details.

The [2026.12.21.03 development release](docs/releases/2026.12.21.03.md) widens the desktop History window and gives long durations more room. Unraid still honors your saved dialog width.

The [2026.12.21.02 development release](docs/releases/2026.12.21.02.md) adds a responsive [History viewer](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/wiki/Parity-History) with outcome summaries, expandable details, filters, local CSV and JSON downloads, and parity check trends by array size.

The [2026.12.21.01 development release](docs/releases/2026.12.21.01.md) fixes Parity Operation History displaying only `0` on Unraid 7.4.1. Existing history and Plus settings are preserved.

## Documentation and support

- [Unraid support thread](https://forums.unraid.net/topic/201158-plugin-parity-check-tuning-plus/)
- [Complete wiki](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/wiki)
- [Getting started](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/wiki/Getting-Started)
- [Installation and migration](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/wiki/Installation-and-Migration)
- [Settings reference](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/wiki/Settings-Reference)
- [Troubleshooting](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/wiki/Troubleshooting)
- [Report a Plus issue](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/issues)
- [Local validation details](docs/VALIDATION.md)
- [First stable release notes](docs/releases/2026.11.04.04.md)
- [Stable/development channels and promotion workflow](docs/STABLE-CHANNEL.md)
- [Comprehensive source audit and regression evidence](docs/AUDIT-2026.11.03.md)
- [Runtime cleanup and retained compatibility](docs/CLEANUP-2026.11.04.md)
- [Original-plugin compatibility review](docs/UPSTREAM-COMPATIBILITY.md)
- [Wiki source pages](docs/wiki/Home.md)

## Source audit and runtime cleanup

The `2026.11.03.07` [audit](docs/AUDIT-2026.11.03.md) repaired operation commands, pause ownership, temperature shutdown, restart validation, scheduling, progress accounting, and rendering. The `2026.11.04.01` [cleanup](docs/CLEANUP-2026.11.04.md) removes unused helpers, unfinished controls, obsolete event dispatchers, and redundant logic while retaining working features, native compatibility, and stable progress/history protocol fields. Structural reference checks complement the behavioral tests; live Unraid acceptance remains separate.

The `2026.11.04.02` [original-plugin comparison](docs/UPSTREAM-COMPATIBILITY.md) checks the pinned upstream repository and distributed package against current behavior. It also fixes Defaults recovery for invalid schedules and prevents a canceled reset from changing a later Apply into a reset. The offline checker runs 602 original/current comparisons; permanent regressions cover 48 legacy-progress cases.

## Capabilities

| Area | Behavior |
| --- | --- |
| Increment scheduling | Select scheduled, manual, and automatic checks independently; configure daily, weekly, or custom pause/resume schedules. |
| Other array operations | Optional increment handling for parity sync/data rebuild and disk clear. These options are disabled by default. |
| Background activity | Pause around native/tuned mover and recognized appdata backup/restore activity. |
| Pause ownership | Resume background pauses only when the plugin owned the pause and other blocking conditions permit it. |
| Temperature handling | Optional pause/resume thresholds relative to Unraid warning temperatures, plus a separately controlled critical-temperature shutdown option. |
| Restart attempts | Optional inherited support for resuming eligible operations after an array stop/start or reboot, subject to saved state and disk-identity checks. Owner-reported host acceptance is recorded separately from synthetic evidence. |
| Parity history | Inspect timing, increments and waits. Search, sort and export operations, or compare full parity checks. |
| Assistant | Interactive sector map, searchable parity sectors, live progress, last 25 results, PDF export and optional alerts on dev. |
| CLI | `parity.check.plus` exposes status and operation controls. |
| Languages | 42 bundled offline catalogs, three native locale aliases, and RTL presentation for Arabic, Persian, and Hebrew. |

## Installation and update channels

Install the stable release with this manifest URL:

```text
https://raw.githubusercontent.com/alexphillips-dev/Parity-Check-Tuning-Plus/main/parity.check.tuning.plus.plg
```

For development builds, explicitly use this separate channel:

```text
https://raw.githubusercontent.com/alexphillips-dev/Parity-Check-Tuning-Plus/dev/parity.check.tuning.plus.plg
```

1. Read [installation and migration](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/wiki/Installation-and-Migration), especially the independent settings namespace and native-hook ownership rules.
2. Remove the previous parity tuning plugin and any conflicting integration before installing Plus. Avoid changing plugin ownership during an active array operation.
3. In Unraid, open **Plugins > Install Plugin**, paste the chosen published channel's manifest URL, and install.
4. Open **Settings > Scheduler** and review the Plus settings. Use the Help icon or click a setting label for explanations.
5. Confirm the displayed version, review the schedule and notification options, and perform the live-host acceptance checks appropriate to your intended use.

The plugin is configured under **Settings > Scheduler**. Its assistant is under **Tools > Parity Check Tuning Plus**.

An update from an existing Plus installation preserves the saved configuration. A fresh installation uses Plus defaults. Each installed manifest keeps both update and package-download URLs on its selected channel; a dev push does not move stable installations to dev. Switch channels by explicitly installing the target manifest, with native Force Install where needed for an equal/older version; do not uninstall merely to switch because removal deletes saved configuration. Verify the target exists and review any downgrade. See the [channel guide](docs/STABLE-CHANNEL.md). No Community Applications listing or stable-channel promotion is implied by a `dev` push.

**Downgrade limit.** Stable `2026.12.21.04` and development builds from `2026.12.21.01` support the modern History launcher. Once installed, the launcher prevents an in-place downgrade to `2026.12.15.02`. Keep the original Unraid backup intact.

The cleanup removes previously shipped inert files during upgrade: the button-refresh scaffold and nine event dispatchers with no operational handlers. Six lifecycle hooks remain. Retired Docker/container preference values may remain in an existing configuration, but are ignored; normal updates do not rewrite them. **Defaults** intentionally replaces saved configuration with the current defaults.

## Migration and coexistence

Plus has its own plugin ID, files, configuration keys, state markers, language catalogs, and CLI command. It does not automatically import settings or active-operation state from the previous plugin.

Recreate desired settings through the Plus UI. Copying the previous configuration verbatim does not convert its keys. Do not copy old progress, restart, temperature, or pause-ownership markers into Plus.

The installer rejects the previous plugin and foreign symlink ownership of the native command/history hooks. Those hooks cannot be shared safely by two tuning integrations. Unraid owns `/boot/config/parity-checks.log`. Dev stores Plus completion details in a private file and merges them with the shared records in the History view.

## Initial defaults and first configuration

| Setting | Fresh-install default |
| --- | --- |
| Scheduled parity checks use increments | Enabled |
| Manual checks use increments | Disabled |
| Automatic checks use increments | Disabled |
| Increment frequency | Daily |
| Resume / pause | `00:15` / `07:30`, using the server's time configuration |
| Increment pause/resume notifications | Enabled |
| Pause while mover runs | Enabled |
| Pause while supported backup/restore runs | Enabled when the relevant integration is available |
| Informational mover/backup notifications | Disabled |
| Temperature pause/resume | Disabled |
| Critical-temperature shutdown | Disabled |
| Resume attempts after array restart | Disabled |
| Shutdown after completion | Disabled |
| Logging level | Basic |

With native cumulative parity checking enabled, Plus skips scheduled increment commands and omits the pause/resume jobs when regenerating cron. Manual CLI controls and separately enabled background and thermal policies remain available.

New dev installations and **Defaults** use syslog only. The logging destination is visible at every level. Ordinary updates preserve your existing preference, including a saved flash target. Use flash logging only while diagnosing a problem.

The [complete settings reference](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/wiki/Settings-Reference) includes raw configuration defaults, monitor intervals, and the distinction between UI-enforced logging targets and the raw default file.

## Scheduling example

Suppose a complete parity check needs about 30 hours and you want it to run for three hours overnight. Configure a resume time of `00:15` and a pause time of `03:15`, and enable increments for the relevant operation category. The work can then span roughly ten overnight windows, with elapsed calendar time exceeding actual runtime.

The plugin does not itself create the normal monthly parity-check start schedule. Configure that in Unraid's Scheduler. Background tasks, temperature conditions, interruptions, and monitoring intervals can extend the calendar time further.

Custom schedules use five cron fields. Dev rejects impossible dates and pause and resume schedules that can occur in the same minute. Daily and weekly selectors retain all 60 minute values. When native cumulative mode or a missing integration hides an option, Apply preserves its saved preference. Monitoring reconciles missed edges and retries eligible Plus-owned pauses and resumes. Manual CLI actions preserve the Custom window. Failed cron activation restores the prior job file. Complex time-zone and DST behavior still needs live-host testing.

## Background tasks and notifications

The plugin validates `/var/run/mover.pid` against the process command line instead of counting `grep` matches. Native mover and the known `age_mover`/`share_mover` script identities are recognized. Missing, malformed, stale, and unrelated PIDs do not count as an active mover.

Backup detection requires the supported integration and a live worker. Stale markers and reused PIDs alone do not block the array. The monitor can miss short tasks that start and end between polls.

Background markers record the kernel identity of the Plus-owned pause and whether Plus sent the start notification. Overlapping mover and backup activity is evaluated together. Finishing one task cannot resume an operation while another blocking task remains active. A manually paused operation is not automatically resumed merely because a background task finishes.

Informational background notifications are opt-in on fresh installations. Changing that notification preference does not disable pause/resume handling. Existing saved preferences survive updates. Unraid's own system-notification configuration must also allow delivery.

## Temperature behavior

Temperature thresholds are offsets from Unraid's warning and critical limits. With a warning temperature of `45°C`, pause offset `3`, and resume offset `8`, the corresponding thresholds are `42°C` and `37°C`. Per-drive overrides and disabled native limits affect the result. Heat pausing requires a resume offset at least one degree Celsius greater than the pause offset.

On dev, both heat offsets must be below the lowest enabled array disk warning limit. An enabled critical offset must leave every enabled disk threshold above zero. A previously saved offset that no longer fits a disk uses that disk's native critical limit. Completion shutdown requires a saved result with no recorded errors and another check of the policy, terminal state and matching native History after the warning.

Critical-temperature shutdown is a separate option and is disabled by default. Completion shutdown is also disabled by default and does not check whether unrelated server work is running. Read the built-in help before enabling either option.

## Assistant and partial checks

On dev, Plus converts decimal percentages to sectors before aligning the start down to a multiple of eight. Review the aligned start before confirming a correcting check. Only a literal `1` in the saved `parityProblemPlusCorrect` setting enables CLI corrections. The web form confirms corrections for one run.

If automatic stopping is unconfirmed, inspect the operation on **Main**. Missing command evidence or damaged bounds cannot authorize Plus to stop a different operation. Plus withholds full completion and shutdown while ownership is uncertain.

On dev, open **Tools → Parity Check Tuning Plus**. Choose sectors, percentages, MB, GB, TB, MiB, GiB or TiB. Fresh configurations select the first 10 GiB. Existing saved values stay in place. The 1, 10, 50 and 100 GiB presets extend from your start point and turn corrections off. They only prepare a range. You can also use **Show Sector Numbers** to filter P/Q messages and prepare a non-correcting range. The Assistant reads up to the last 2 MiB of the current syslog and displays at most 500 matches. The dialog can show raw local entries. Keep these private.

Review the aligned start, end, selected size, total capacity and array coverage. Expand **How this estimate was calculated** to inspect the date, runtime, speed and errors for each contributing check. The main scale covers the entire array. For every valid range, **Technical sector information** shows the [interactive array sector map](docs/wiki/Parity-Assistant.md#explore-the-array-sector-map) below the timing summary. Changes to the aligned start also appear above the main scale. Historical speed uses the best available group of comparable full checks. The preview identifies approximate estimates from same-size native checks when correction mode is unknown. Starts align down to eight 512-byte sectors. The server validates the bounds, correction mode, current array size and eligibility again. The web form requires separate confirmation for parity writes and saves corrections off after a confirmed start. The CLI uses saved preferences, including an existing correction setting.

Each map block represents one or more 512-byte logical sectors. Inspect a block, jump to a sector or load previous P/Q messages with **Show Sector Numbers**. Drag across blocks, move a boundary or use Shift and the arrow keys to prepare a non-correcting selection. The map never starts an operation. During a verified Assistant run, it shows observed progress, the stop target and any observed overrun. Neither traversal nor a historical log entry establishes physical disk health.

A saved non-correcting range from sector 0 to 100 matches the former default. If the array has room, the Assistant offers a 10 GiB preview. Where comparable History supports a suggestion, **Use recommended range** prepares a larger non-correcting preset from the selected start. These actions leave saved values unchanged until a confirmed start.

The preview separates estimated scan time from the time it may take to stop. It shows the possible total scanned and extra data for the one-second watcher. Expand **Advanced monitoring and fallback estimates** to see the same figures for the configured monitor. For verified Assistant checks a temporary background process checks progress about once a second, even when the page is closed. The configured monitor continues to run, by default once a minute, and handles recovery. Live status identifies the active monitoring method. Both can pass the requested end while waiting for native updates or a stop. Plus retains the original bounds through a verified pause and resume, retries failed stops while ownership matches and checks the terminal state. If automatic stopping is uncertain, inspect the operation on **Main**. Follow up with a full verification after addressing a problem.

Expand a saved result to review observed errors, timing and the last observed sector. Completed Assistant emails and PDFs include a static map when the recorded position is usable. Download a PDF, delete a result or clear the separate Assistant history. Up to 25 results are retained. The [Assistant guide](docs/wiki/Parity-Assistant.md) explains comparisons, alerts and recovery.

## CLI

```text
parity.check.plus help
parity.check.plus status
```

| Action | Purpose |
| --- | --- |
| `pause`, `resume` | Request operation pause/resume through plugin checks. |
| `analyze` | Reconcile saved progress into history when eligible. |
| `check` | Start a manual check using the correction preference from Scheduler. |
| `correct`, `nocorrect` | Start an explicitly correcting or non-correcting check when allowed. |
| `cancel` | Cancel an active check. |
| `start`, `stop` | Request array start/stop on supported Unraid versions. |
| `config`, `updatecron` | Log/reload configuration or regenerate plugin cron entries. |
| `defaults` | Replace Plus settings with defaults and regenerate schedules. |
| `partial` | Start a validated partial check from saved assistant settings. |

Dev sends each check start once and waits for a matching active operation. If startup is unconfirmed, inspect Main and `parity.check.plus status` before retrying. The operation may already be running.

On dev, **Check running. Plus could not initialize tracking.** means the native operation started. Leave it running and inspect Main, `parity.check.plus status` and the plugin log. The command returns 0 so automation can avoid submitting another start. Tracking and History may be incomplete.

Status is read-only. Operation commands verify the expected native outcome before reporting success. Exit status `0` indicates success, `1` a blocked or failed request, `2` an unknown command, and `3` an accepted Assistant start awaiting native confirmation. See the [CLI reference](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/wiki/CLI-Reference).

## Languages

Language selection follows Unraid's session locale. Translation is offline after installation; the plugin does not call a translation service at runtime. An empty session locale returns to English.

Dev includes 42 canonical catalogs with 640 messages each, plus native aliases for Danish (`da_DA`), Japanese (`ja_JA`), and Korean (`ko_KO`). Supported variants include Brazilian and European Portuguese, and Simplified and Traditional Chinese. The catalogs cover labels, dialogs, help, CLI descriptions, History, and notification templates.

Paths, IDs, command names, severity codes, configuration keys, and history protocol fields remain stable. Translations are machine authored and structurally/browser validated; native-speaker review remains outstanding. See [Languages and accessibility](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/wiki/Languages-and-Accessibility) for the complete locale table.

## Completion notifications

Plus waits for the terminal result from the last tracked native segment before saving completion History, merging errors, or requesting completion shutdown. A failed History write leaves progress available for a later retry. Cancellations and errors remain alerts.

The native monitor retains its pending finish state. Plus suppresses matching duplicates after confirming a new matching browser-only notice in the native queue. Canceled-increment suppression applies only while the same verified increment remains paused. Terminal events can reach the native notifier when delivery is unverified.

See [notification coordination](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/wiki/Background-Tasks-and-Notifications).

## Email reports on dev

Open **Settings → Scheduler → Parity Check Tuning Plus**. Expand **Email reports** at the bottom, below **History** when available. Choose completion, each confirmed increment pause, both, or **Off** (default). Enter a server, port, sender and one recipient. Use STARTTLS (usually 587) or implicit TLS (usually 465) and an app password where supported. Select **Save email settings**. When the page confirms the save, **Send test email** becomes available. Saving alone sends no mail. A sample works even with automatic reports off. Check the inbox and any enabled PDF after the server accepts it.

An increment report waits for a confirmed native pause time. If another tab changes the saved settings, reload before saving, testing or removing them. A pending report is skipped if its settings change before dispatch. A message already being sent cannot be recalled. Each login field accepts up to 512 UTF-8 bytes.

Use **Preview email and PDF** with sample data before configuring SMTP, or select a compatible record from History. The popup opens on the **Email** tab using your current options. When the attachment is enabled, switch to **PDF** to browse pages, zoom or download the file. The preview uses the same layout as the attachment. Fonts can vary slightly by device. On small screens the preview fills the display. Close it with the × button or Escape to return to the settings. If you tabbed into the email to scroll it, press Shift+Tab to return to the dialog controls first. Collapsing Email reports cancels a pending preview. Previewing saves nothing and sends no email.

Sending the latest completed report requires saved email settings and confirmation. It always uses the latest eligible completion shown when the page loaded, independent of the preview selection. Reload after a new completion.

**Report options** lets you choose summary or detailed email, a one-page or detailed PDF, or no attachment. Detailed email and PDF are the defaults. The server name, custom alias, HTTPS link and individual drive rows are opt-in. Leave the address blank to keep your webGUI hostname private. An optional HTTPS hostname with a port links to Scheduler. Paths, IP literals, credentials and queries are rejected. An alias can use up to 40 ASCII letters, digits, spaces, underscores or hyphens and must begin with a letter or digit.

Increment reports show the pause owner, observed restrictions, remaining work and estimated active time when available. A finish estimate requires a schedule-owned pause with a usable future window and no other observed blocker. It assumes the same speed and no extra interruptions. Manual pauses have no promised resume time. Observed waits can overlap.

The detailed PDF plots active intervals and speed by increment. The email lists up to 10 recent increments. Compare with 3, 5 (default) or 10 earlier full checks of the same action, mode, size and recorded slot layout. A median needs at least three matches. A speed drop of 15% or more prompts a review. This comparison cannot detect a replacement drive of the same size in the same slot.

Temperatures are sampled in Celsius by array slot. First, peak and latest describe observations, which can miss peaks or be interrupted by a reboot. Limits reflect the latest observed heat settings. Enable drive rows for individual readings in a detailed PDF. A dash marks missing data. No serial numbers are needed.

History previews use up to 25 recent compatible Plus results. The last 10 tracked operations retain detailed measurements for up to 128 recent increments each. Older records can lack coverage, temperature, timing or layout data. The plugin keeps the original History rows. Removing email settings does not delete History.

Detailed messages include progress, timing, average speed, errors, trigger, action, versions and native status. The email and printable A4 sheet show the proportion of elapsed time spent running. Elapsed time uses the first start and final finish. The error count preserves the highest observed checkpoint or matching native History count across increments. The localized HTML and plain text share data with an English technical PDF. Completion includes tracked cancellations and failures saved to History. Assistant checks have separate opt-in events and an independent PDF switch under **Report options**. Turning off the full-check schedule leaves any selected Assistant events enabled. This independent channel can coexist with native Unraid notifications.

Use HTTPS for settings. The password is recoverable on the boot device. Protect flash backups and use **Remove email settings** to delete the configuration. See [setup and limitations](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/wiki/Background-Tasks-and-Notifications#email-reports-on-dev).

## Files, backups, and removal

| Item | Location |
| --- | --- |
| Runtime files | `/usr/local/emhttp/plugins/parity.check.tuning.plus/` |
| Configuration/state directory | `/boot/config/plugins/parity.check.tuning.plus/` |
| Configuration | `parity.check.tuning.plus.cfg` in the configuration directory |
| SMTP settings on dev | `parity.check.tuning.plus.smtp.json` in the configuration directory, including credentials |
| Cron, progress, and markers | Plugin-prefixed files in the configuration directory |
| Displayed version | Runtime-directory `parity.check.tuning.plus.version` |
| Native catalogs | `/usr/local/emhttp/languages/<locale>/paritychecktuningplus.txt` |
| Shared Unraid history | `/boot/config/parity-checks.log` |
| Native-hook backups | Original hook path plus `.parity.check.tuning.plus.orig` |

The installer rejects an unrelated CLI path or orphaned native backup. It preserves native backups across updates and restores newly replaced hooks if installation fails. Removal restores Plus-owned hooks, removes Plus configuration and state, and updates cron. A missing required backup stops removal. Save desired configuration before uninstalling.

## Validation and development

```text
python -B scripts/build_i18n.py --check
python -B scripts/build_package.py
python -B scripts/check_branding.py
python -B scripts/check_runtime_references.py
python -B scripts/check_publish_files.py
```

Run the complete Python suite on Linux/WSL:

```text
python3 -B -m unittest discover -s scripts -p 'test_*.py' -v
```

Run browser fixtures:

```text
npm ci --ignore-scripts
npx playwright install chromium
python -B tests/render_fixtures.py
npm run test:ui
```

Install development dependencies with `python -m pip install -r requirements-dev.txt` before discovering the suite. PyYAML is used only for repository issue-form checks. The browser renderer uses official Unraid Markdown and translation parser fixtures. Package checks cover source parity, checksums, ownership and modes, safe extraction, and failure-safe replacement. See [validation evidence and limits](docs/VALIDATION.md) for release-specific counts, package verification, compatibility comparisons, and physical-host acceptance.

The runtime reference check tokenizes owned PHP functions and follows entry-point/callback references, with native parser compatibility functions declared as external roots. It also checks named page JavaScript references. These checks help catch unused functions and complement real-browser/runtime tests; they do not prove every dynamic host path or branch is reachable.

Only product source, licenses, public documentation, reproducible development inputs, and published install artifacts belong in Git. Local agent instructions, editor state, credentials, host diagnostics, and generated output are ignored. After staging explicit reviewed paths, run `scripts/check_publish_files.py`: it inspects the exact index and package contents, including force-added files, and reports only paths/categories. It complements manual review and secret scanning; it cannot prove the absence of every kind of private information. Raw scan reports stay local. See [publication rules](docs/wiki/Packaging-and-Publishing.md).

Completed updates are committed and pushed to `dev` with:

```text
git push --no-verify origin dev
```

`--no-verify` is the maintainer's requested push workflow; required local checks still run beforehand. `main` promotion, history rewriting, and public releases require separate authorization. The wiki has its own Git repository and publication commit.

## Troubleshooting and support

Start with the [troubleshooting guide](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/wiki/Troubleshooting) and [diagnostics guide](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/wiki/Diagnostics-and-Support).

Open the [issue chooser](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/issues/new/choose) for a bug report, feature request, translation problem, documentation correction, or question/troubleshooting report. Each form applies its report-type label and `needs-triage`. Logs and screenshots are optional; relevant settings and operation details are more useful than a full diagnostics archive.

The [label catalog](.github/labels.json) defines report types, investigation status, affected components, priorities, and contribution/closure labels. Component and priority labels are assigned during maintainer triage. `needs-testing` distinguishes a proposed fix awaiting reporter or live-host confirmation from a verified host result. Form/label maintenance and the submission checklist are documented in [Diagnostics and Support](docs/wiki/Diagnostics-and-Support.md).

Include the Plus version, Unraid version, operation category, relevant settings, exact steps, and expected/observed behavior. For a translation report, include the selected language, entry route, and exact untranslated text. For a pause/resume report, include background-task state, temperature conditions, and increment timing.

Sanitize hostnames, disk serials, network addresses, private paths, and unrelated syslog content before publishing diagnostics. Keep relevant timestamps and event order.

## License and attribution

The inherited plugin source is distributed under **GNU GPL version 2**. [LICENSE](LICENSE) is the canonical license text; [NOTICE](NOTICE) records source attribution and Plus changes. The build uses `LICENSE` to supply the installed package's `COPYING` file. Required original copyright and permission notices remain in source headers. Third-party test fixtures retain their own notices.

Required attribution remains in the notices and source headers. Original authorship does not identify the current Plus maintainer or support destination.
