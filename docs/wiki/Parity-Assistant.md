# Parity assistant

> Stable release: **2026.12.22.02** · Stable channel: **main** · Development channel: **dev** · Development release: **2026.12.23.14**

On **dev**, open **Tools → Parity Check Tuning Plus**. Use the Assistant to examine a particular area after reported parity problems. After addressing the cause, run a complete parity check to verify the array.

## Choose a range

1. Check the array status. A start requires an idle, started array with parity, a known size and readable Assistant history. Wait for any pending start, restart or array stop to finish.
2. Enter sector numbers or percentages. Both endpoints must fit the device and the end must exceed the start. The browser keeps the selection when switching units. The server recomputes percentage bounds against current capacity, rounding the start down and the end up.
3. Check the map, size and coverage. The native offset aligns down to a multiple of eight 512-byte sectors. A request from sector 83 to 400 starts at 80 and targets 400. The map and estimated work include the extra three sectors.
4. Leave **Write Corrections to Parity** off for diagnosis. Choosing a correcting run requires a separate confirmation and can change parity. The web form saves the range only after native confirmation, with correction off for next time. The [CLI](CLI-Reference) uses the stored policy, including a previously saved correcting setting.

## Investigate logged sectors

**Show Sector Numbers** opens a dialog. Search entries, filter by P or Q and incorrect or corrected status, or sort by sector, log order or occurrence count. Nearby sectors up to 128 MiB apart are grouped together. Select the sectors to investigate, choose a margin on each side and click **Prepare range**. Review the non-correcting proposal before starting it. This action alone sends no array command.

The scan uses the last 2 MiB of the current syslog, skips lines longer than 4096 bytes and keeps up to 500 matching entries. Older lines may have rotated away. Raw entries are escaped for display and may contain private system details. Only a sample of up to 32 distinct sector numbers within the requested range is kept with a run. It represents earlier log evidence. The error count comes from native observations during the check.

## Read the preview and live status

Historical speed is the median from eligible full checks matching the array layout, size and correction mode. An unavailable estimate means there is insufficient comparable data. Estimated active time excludes pauses and delays before a stop.

During a run the page polls read-only status. Live speed requires two suitable running samples. Review the position, elapsed time, error count and stop status. Refreshing status does not issue an array command. The monitor runs separately and can pass the selected end before it requests a stop.

## Review a result

Expand **Last Assistant result** or an earlier row to see the original request, aligned start, outcome and last observed position. **Plus stop confirmed** indicates a successful stop request and a matching terminal observation. A naturally completed check can finish without it. The elapsed duration includes pauses when start and finish times are known. Unavailable measurements are left unknown.

The Assistant keeps up to 25 results separately from full [History](Parity-History). A comparison uses an earlier retained finished result with the same size, aligned start, end and correction mode. This does not establish that every disk is unchanged. Use **Download PDF** without configuring SMTP. **Delete result** and **Clear Assistant history** require confirmation and affect only these diagnostic results. If history becomes unavailable, preserve the file for investigation before making changes.

For optional event emails and a separate attachment switch, see [Email reports](Background-Tasks-and-Notifications#email-reports-on-dev). All Assistant email options default to off.

## Backend checks

Validation is repeated before creating a running marker or invoking `mdcmd`. Invalid, injected, out-of-range, or incorrectly ordered values do not start a check.

The running `parity.check.tuning.plus.partial` JSON stores `startSector`, `endSector`, `correct`, `kernelStart`, and `size`. Each submission carries its own range and correction policy. The native command wrapper captures the start during serialized dispatch. Plus matches that captured start to the observed size, operation type, correction policy, and position before assigning ownership. The page disables submission on stopped arrays. The monitor uses the original stored endpoint even when saved settings change.

## Timing and interpretation

On dev, Plus records the native action along with the original size, mode and bounds. The first confirmed observation checks the endpoint immediately, including when confirmation arrives late. If the position is zero but the driver still reports activity, Plus keeps monitoring until the state is consistent.

Partial monitoring defaults to once per minute. The operation can pass the requested endpoint before the next observation and stop request. The selected end is not an exact physical I/O cutoff.

A correcting check writes parity corrections. Choose deliberately and understand the array state. Logged sectors alone do not identify whether the cause is a disk, cable, power, memory, or another subsystem.

## Failure and update behavior

Plus only announces a partial start and issues an automatic stop after confirming the captured native ownership. A check with no verifiable start identity may continue under native controls. Once confirmed, monitoring retains ownership when a stop fails or native state is temporarily unavailable, and it verifies the terminal result before announcing completion. An array stop ends the partial check and preserves its diagnostic progress. The Assistant is ready for a fresh bounded request after array start.

## Native pauses on dev

A matching start can first appear paused or already finished. Plus keeps verified partial results separate from full checks. Percentage entries such as `5.` are saved as `5` and can be reused on the next visit.

Plus compares the paused driver identity with the observed resume and retains the validated start, end and correction policy. If continuity cannot be confirmed after a pause, check the native operation and stop it manually if necessary. Plus withholds the automatic stop, full completion report and completion shutdown during this uncertainty. A separately verified new check does not inherit the old stop point.
