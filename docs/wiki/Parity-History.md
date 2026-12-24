# Parity history

> Stable release: **2026.12.22.02** · Stable channel: **main** · Development channel: **dev** · Development release: **2026.12.23.20**

Open History on Main or under **Settings > Scheduler**. Plus merges Unraid's `/boot/config/parity-checks.log` with private Plus annotations. The viewer never changes those records or starts array work. Close and reopen the dialog to load newer entries.

On dev, Plus matches terminal records by finish time, action and size when recorded. A different check inside the same time window remains separate. If Unraid later records a higher error count, cancellation or failure for a matching check, reopening History shows the updated result in the table, details and downloads. Previously delivered messages cannot change.

Plus records the finish time and UTC offset for new annotations. When local times repeat at the end of daylight saving time, an ambiguous native record cannot authorize completion shutdown. An inconsistent annotation cannot replace a native row. If a pending write outlives the original disk layout evidence, the comparison shows an unknown layout.

On desktop, the modern History dialog defaults to 90% of the browser width, up to 1440 pixels. Unraid uses your saved width if you have resized a dialog. Drag the right edge to adjust it on versions with a resize handle. Unraid shares that preference with other resizable dialogs.

## Find an operation

The latest entries appear first. Select a column heading to sort, then select it again to reverse the order. Narrow dialogs switch to cards with sorting under **Filters**. Choose 10, 25, 50 or 100 rows per page. History remembers the choice in local browser storage for this server. The default is 10. If storage is unavailable the choice lasts until you close History. Reopening clears search, filters, expanded details and the current page.

Search the visible row fields, choose an outcome and date range, or open **Filters** for operation, trigger, correction mode and increment count. Custom dates include both endpoints in the server's calendar. **Reset filters** returns to all records, newest first. The summary covers all matching records across pages.

- **Passed** means a parity or read check completed with zero recorded errors. **Completed** covers other successful operations. Both count as successful.
- **Completed with errors** means status zero with a positive error count. Canceled and failed operations remain distinct even when errors were recorded.
- A cancellation has native status `-4`. An aborted run with `-5` appears as failed. Unrecognized codes or incomplete results can appear as unknown. Expand a record to review its native status. Totals include all outcomes, including failed and unknown rows.

In dev 2026.12.23.02, choose **Size** and **Unraid version** in the toolbar even when trends are closed. Both narrow the table, summaries, chart and matching CSV together. Changing a filter returns to the first page. **All sizes** includes records without a size. Choose **Unknown size** to isolate them. Four-field records have no recorded size.

## Early records and missing details

History reads dated four-field Unraid records alongside later layouts. Look for the **Legacy** badge or search for the badge text. These entries support search, sorting, filtering and local downloads. Status zero means **Completed**. The log supplies no error count or action, so the viewer uses an empty CSV field or JSON null for errors and excludes these rows from full-check trends and the last passed check.

**Not recorded** means the saved record lacks a recognized trigger or correction mode. A monthly schedule cannot establish how an older operation started. Plus records **Scheduled** when it observes a native check start from the cron daemon, including a direct launch or a launch through a shell. Existing records keep their saved information.

If rows are skipped, expand **Records skipped** for counts of unsupported layouts, invalid timestamps and malformed records. The counts apply to the loaded history before filters. The viewer leaves the original log intact.

## Read the timing details

On dev, canceling a paused check or observing a failure during the pause preserves the measured active interval. For example, ten minutes running followed by fifty minutes paused gives one hour elapsed, ten minutes active and fifty minutes inactive. Later native failures take precedence over cancellation for the same operation.

Select a row or focus the operation button and press Enter or Space. The details show available size, increments, correction mode, trigger and native result. Runtime counts active work. Elapsed time includes pauses. If both are available and consistent, the bar shows the active share and the rest of the elapsed time.

**Observed wait times** compares the recorded reasons with the longest observed wait. These samples can overlap. Adding them together can overstate inactive time. A dash indicates an unavailable value.

On dev, all row formats require valid calendar dates. An unknown check suffix remains visible as an unknown operation. The Assistant records a private annotation for a matching native finish, action and compatible size. The native row can arrive later and still appear as partial. This leaves the original Unraid log intact.

## Compare parity checks

The average speed, last passed check and trends use completed, identifiable full parity checks in the filtered history with positive runtime. Full checks that completed with errors contribute to averages. Only passed checks count for the last pass. Read checks, partial operations, rebuilds, syncs, clears, cancellations and older entries without an action are excluded. Missing measurements are omitted from each average.

In dev 2026.12.23.02, start with **All sizes** or select one array size for a like-for-like comparison. Connecting lines and the latest change require adjacent measurements with the same known size. Stable 2026.12.22.02 applies its size selector only to the chart.

Each new operation tracked by dev shows the Unraid versions observed during active work. A check that continues across an upgrade can show more than one version and matches either version filter. **Not recorded** covers missing or invalid version information. Plus never assigns the current release to old rows.

Dev keeps your selected measurement when you open filters or toggle markers. If a filter removes that measurement, the chart selects the latest remaining point. Reset returns to the latest point.

Measurements include the size and version. **Mark Unraid version changes** toggles dashed lines for recorded changes between consecutive measurements or within a check. These marks show where a change was observed. The exact upgrade time may differ. Compare similar workloads before drawing conclusions about a version change.

Expand **Parity check trends** for average runtime and increments. The chart groups records by saved array size. Choose speed, runtime, elapsed time, errors or increments. Measurements run from oldest to newest at equal intervals. Select a point or use the measurements list for its exact value. The latest change compares the last two available measurements at that size. A percentage requires a nonzero previous value. Unknown sizes have individual points without a comparison. Speed changes alone do not diagnose disk health.

## Download records

Export all rows or all filtered matches as CSV, including matches beyond the current page. Expand one operation to download its JSON. The browser generates files locally with fixed English field names and values, server-local date and time, size in KiB, durations in seconds and speed in bytes per second. Missing values are blank in CSV or null in JSON. Raw log strings, identifiers, paths and hostnames are excluded. Dev adds an `unraidVersions` field with an ordered JSON array or a CSV list separated by ` -> `. Review operation times, sizes and software versions before sharing.

## Stable storage

Machine action tokens such as `check P`, trigger names, and stored extended descriptions remain English. Presentation translates separately, allowing history written under one GUI language to be read after switching languages.

The completed-history regression creates actual synthetic progress under Japanese, runs analysis, and checks that stored fields remain parseable English protocol values.

## Older layouts

Several historical Unraid/plugin field layouts are accepted. Missing extended values appear as unavailable. Very old unsupported or malformed layouts may be skipped rather than guessed.

The renderer is integrated through a native hook with a Plus-owned backup. See [installation hooks](Installation-Hooks-and-Removal).

## History displays only 0

On Unraid 7.4.1, the previous Plus link can prevent the history command from running. Update to stable `2026.12.21.04` or later and hard-refresh the webGUI. Open History again from Main and Scheduler. Existing entries or the empty-history message should appear. Keep `/boot/config/parity-checks.log` intact. No new check is needed.

## Diagnose unexpected rows

Preserve relevant shared history rows and Plus progress information before refreshing, reinstalling, or removing files. Include starts, pauses, resumes, completion/cancellation, reboots, disk-assignment changes, and language changes.

The `analyze` CLI command saves eligible completion annotations and can apply completion shutdown policy. The History page is read-only.

## Input and accounting safeguards

Stable `2026.12.22.02` supports four- through ten-field rows. Four-field rows require a valid year and timestamp. Malformed duration/size/date rows are skipped, and displayed text is escaped. Duplicate pause/stop/restart observations count each kernel segment only once; duplicate resume observations do not add increments. The initial correction policy is retained if terminal metadata clears its flag. Corrupt progress is preserved for diagnosis and cannot take ownership of native finish notifications.

Valid older progress annotations remain compatible. Partial-check diagnostic records are kept separate from full-check history even if a running marker has been lost: analysis saves those records for diagnosis without claiming a full-array completion or invoking completion shutdown.

If Plus cannot save a verified completion, it retains the journal for automatic retry. A later run can use its own journal while the earlier confirmed result waits for History persistence.

In dev, an unreadable or damaged private History file prevents new annotations until the file is readable again. Plus preserves the file and keeps the completion journal for retry. The viewer can still show native rows. Preserve both files before recovery and check the plugin log. A successful operation can use the last recorded active size for speed when the terminal size clears. A canceled operation never assumes the full array was checked.
