# Parity assistant

> Stable release: **2026.12.22.02** · Stable channel: **main** · Development channel: **dev** · Development release: **2026.12.23.20**

On **dev**, open **Tools → Parity Check Tuning Plus**. Use the Assistant to examine a particular area after reported parity problems. After addressing the cause, run a complete parity check to verify the array.

## Choose a range

1. Check the array status. A start requires an idle, started array with parity, a known size and readable Assistant history. Wait for any pending start, restart or array stop to finish.
2. Choose sectors, percentages, MB, GB, TB, MiB, GiB or TiB. Decimal units use powers of 1,000 and binary units use powers of 1,024. Both endpoints must fit the device and the end must exceed the start. Capacity entries convert to sectors with the start rounded down and the end rounded up. The server checks the bounds and current size and recomputes percentage requests.
3. Check the map, size and coverage. The native offset aligns down to a multiple of eight 512-byte sectors. A request from sector 83 to 400 starts at 80 and targets 400. The map and estimated work include the extra three sectors.
4. Leave **Write Corrections to Parity** off for diagnosis. Choosing a correcting run requires a separate confirmation and can change parity. The web form saves the range only after native confirmation, with correction off for next time. The [CLI](CLI-Reference) uses the stored policy, including a previously saved correcting setting.

On a fresh configuration the selection runs from sector zero to 20,971,520 (10 GiB). An update preserves your saved selection. If you still see 100 sectors, select **10 GiB** to prepare a larger range. You can also select **1 GiB**, **50 GiB** or **100 GiB**. Each shortcut uses the start point you entered and turns off corrections. Shortcuts that exceed the remaining capacity are disabled. Choosing a shortcut sends no command.

### Choose a suitable duration

If your saved non-correcting sector range is exactly 0 to 100, the Assistant recognizes the previous default. It offers a 10 GiB preview when that fits. With usable History, **Use recommended range** can also offer a larger preset. Choosing either action keeps your starting sector, turns corrections off and lets you review the proposal before starting.

The rating compares estimated active time with the configured fallback monitor interval. With the default one-minute interval, the labels mean the following.

| Range | Estimated active time |
| --- | --- |
| Very small | Under one second |
| Short | At least one second and under one minute |
| Recommended | One to five minutes |
| Extended | More than five minutes |

For short ranges, the suggested preset is the smallest larger option that fits and is expected to take between one and five fallback intervals at the historical non-correcting speed. For the saved former default, suggestions start at 10 GiB. The rating describes timing only. A particular error can require checking different bounds. If no preset qualifies, you can choose a range manually. Without a compatible speed the preview omits the rating and timing estimates.

## Investigate logged sectors

**Show Sector Numbers** opens a dialog. Search entries, filter by P or Q and incorrect or corrected status, or sort by sector, log order or occurrence count. Nearby sectors up to 128 MiB apart are grouped together. Select the sectors to investigate, choose a margin on each side and click **Prepare range**. Review the non-correcting proposal before starting it. This action alone sends no array command.

The scan uses the last 2 MiB of the current syslog, skips lines longer than 4096 bytes and keeps up to 500 matching entries. Older lines may have rotated away. Raw entries are escaped for display and may contain private system details. Only a sample of up to 32 distinct sector numbers within the requested range is kept with a run. It represents earlier log evidence. The error count comes from native observations during the check.

## Explore the array sector map

On dev, enter a valid range. **Technical sector information** appears automatically below the timing summary in the check preview. The aligned start, requested end and correction mode appear above the map. The overview above it always shows the full array. The map opens with nearby context on either side, clipped at the device limits. For example, a start of 0 and an exclusive end of 100 selects sectors 0–99. The initial window shows 0–199, so exactly half the visible blocks are selected. On a 10 TB device that is 51.2 kB and less than 0.001% of the array.

- **Inspect** a block with a click, tap or arrow key. Hover shows its tooltip. The detail panel follows the chosen block. Row labels show the first sector. Each sector is 512 bytes. The map groups larger ranges into at most 320 blocks and the last block may be smaller.
- **Navigate** with zoom, **Fit selection**, **Full array**, **Reset view** or **Jump to sector**. Jumping opens a single-sector view around the number. **Expand map** opens a larger dialog. Escape or Close returns to the same view.
- **Load log evidence** with **Show Sector Numbers**. Once loaded, previous and next controls visit the reported sectors in order. An exclamation mark means a previous incorrect entry, a check mark means a corrected entry and a combined symbol means both occur in the block. Inspect the block for P/Q and occurrence information. The map keeps only parsed values after the log dialog closes. Current log filters apply inside that dialog.
- **Select** by dragging across blocks, dragging the start or end handle, or holding Shift while moving with the arrow keys. **Set start** and **Set end** use the limits of the inspected block. **Prepare range** adds the chosen margin on each side of that block. Zoom to a single sector for exact selection. All map edits turn corrections off. Review the fields and aligned bounds before pressing Start.

The legend identifies partially selected blocks, sectors added for eight-sector alignment and the previous result when the latest retained size matches. These are logical array positions. Use disk diagnostics to investigate physical health.

## Read the preview and live status

The Assistant follows Black, White, Gray and Azure. During a verified Assistant check the map becomes read-only. It shows the observed portion of the aligned range, requested end, latest position and any extra sectors traversed. A diamond marks a sector in the saved pre-start log sample. The error count comes from Unraid and cannot locate individual errors. The map follows the page's status refreshes. It clears when ownership or capacity cannot be verified. Use **Reset view** to return to automatic framing after zooming.

**Historical speed** is the median of up to 25 recent completed full checks from the first available group below. The Assistant uses the recorded size and active runtime, and shows the number of checks used.

1. Plus History with matching size, layout and correction mode.
2. Matching size and correction mode with no recorded layout.
3. Native Unraid parity checks with matching size. These records omit correction mode, so the estimate is approximate.

The preview skips known layout or correction conflicts, incomplete or partial checks, and records without a usable size, full parity action or runtime. Older rows can remain visible in [History](Parity-History) without enough evidence to estimate speed. The preview reads these records without changing them. Email and PDF comparisons retain their existing requirements.

Expand **How this estimate was calculated** to see each contributing date, active runtime, speed and error count. **Estimated active time** divides the selected size by the median speed. It excludes startup, pauses and stop delays. A 100-sector span at 134.5 MB/s shows **Under 1 second** with **0.381 ms** underneath. A 10 GiB selection at the same speed shows about 1 minute 20 seconds. This calculation describes data transfer at the historical rate. A native check can take much longer.

**Endpoint watch** shows the estimated time to stop, the possible total scanned and the extra data for one sampling interval. Expand **Advanced monitoring and fallback estimates** to see the scheduled monitor separately. The possible total adds the estimated extra data to the aligned selection. For example, at 134.5 MB/s the check could cover another 134.5 MB in one second or 8.07 GB in a minute. The preview limits that figure to the remaining device capacity. Native updates can lag, and a stop request takes time to take effect. The figures are estimates for one interval, so actual overrun can be larger. A short-range warning highlights targets the operation may pass between observations.

During a run the page polls read-only status. Live speed requires two suitable running samples. Review the position, elapsed time, error count, monitoring method and stop status. Refreshing the page sends no array command. Both monitoring methods work with the browser closed.

## Review a result

Expand **Last Assistant result** or an earlier row to see the original request, aligned start, outcome and last observed position. **Plus stop confirmed** indicates a successful stop request and a matching terminal observation. A naturally completed check can finish without it. The elapsed duration includes pauses when start and finish times are known. Unavailable measurements are left unknown.

The Assistant keeps up to 25 results separately from full [History](Parity-History). A comparison uses an earlier retained finished result with the same size, aligned start, end and correction mode. This does not establish that every disk is unchanged. Use **Download PDF** without configuring SMTP. **Delete result** and **Clear Assistant history** require confirmation and affect only these diagnostic results. If history becomes unavailable, preserve the file for investigation before making changes.

Completed HTML emails and PDF reports include a static strip of up to 24 blocks when the aligned bounds and last observed position are available. Colors distinguish observed, partly traversed and unobserved blocks. Purple marks blocks containing a pre-start log sample. The report shows extra sectors separately and never assumes full coverage from a completion message. Older results may lack these measurements.

For optional event emails and a separate attachment switch, see [Email reports](Background-Tasks-and-Notifications#email-reports-on-dev). All Assistant email options default to off.

## Backend checks

Validation is repeated before creating a running marker or invoking `mdcmd`. Invalid, injected, out-of-range, or incorrectly ordered values do not start a check.

The running `parity.check.tuning.plus.partial` JSON stores `startSector`, `endSector`, `correct`, `kernelStart`, and `size`. Each submission carries its own range and correction policy. The native command wrapper captures the start during serialized dispatch. Plus matches that captured start to the observed size, operation type, correction policy, and position before assigning ownership. The page disables submission on stopped arrays. The monitor uses the original stored endpoint even when saved settings change.

The Assistant tracks up to 64 submission results in memory for five minutes. Each browser request checks its own result. If a request remains unconfirmed, inspect **Main** before retrying. Progress stays below 100% until the observed position reaches the requested end. If the array capacity changes, the page hides incompatible measurements.

On dev, Plus converts decimal percentages exactly, rounding the start down and the end up to whole sectors before start alignment. Switching units keeps a reversed range invalid until you edit it. The aligned start can precede the requested start by up to seven sectors.

If Plus cannot verify the start or loses trustworthy bounds, inspect **Main**. A pending guard blocks a new Plus start, full-check reporting and completion shutdown until a verified replacement, terminal state or array stop clears it. Untrusted bounds cannot authorize a stop. An equal start and finish time is sufficient for a bounded stop only with an accepted stop at the target and native cancellation evidence.

For hand-edited CLI settings, use the literal `1` to enable corrections or `0` to disable them. Values such as `yes` or `on` are invalid. Web confirmation remains specific to one request.

## Timing and interpretation

On dev, Plus records the native action along with the original size, mode and bounds. The first confirmed observation checks the endpoint immediately, including when confirmation arrives late. If the position is zero but the driver still reports activity, Plus keeps monitoring until the state is consistent.

**Endpoint watch** checks native progress about once per second during a verified run. It exits if the operation pauses, ownership changes, the plugin is removed or updated, or the array starts stopping. **Fallback monitor** uses the configured partial interval, one minute by default. It handles recovery and can start another watcher for an eligible run. The selected end is a target. Check **Main** if the Assistant cannot confirm a stop.

A correcting check writes parity corrections. Choose deliberately and understand the array state. Logged sectors alone do not identify whether the cause is a disk, cable, power, memory, or another subsystem.

## Failure and update behavior

Plus only announces a partial start and issues an automatic stop after confirming the captured native ownership. A check with no verifiable start identity may continue under native controls. Once confirmed, monitoring retains ownership when a stop fails or native state is temporarily unavailable, and it verifies the terminal result before announcing completion. An array stop ends the partial check and preserves its diagnostic progress. The Assistant is ready for a fresh bounded request after array start.

## Native pauses on dev

A matching start can first appear paused or already finished. Plus keeps verified partial results separate from full checks. Percentage entries such as `5.` are saved as `5` and can be reused on the next visit.

Plus compares the paused driver identity with the observed resume and retains the validated start, end and correction policy. If continuity cannot be confirmed after a pause, check the native operation and stop it manually if necessary. Plus withholds the automatic stop, full completion report and completion shutdown during this uncertainty. A separately verified new check does not inherit the old stop point.
