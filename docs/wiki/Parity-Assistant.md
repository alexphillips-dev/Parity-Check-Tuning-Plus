# Parity assistant

> Stable release: **2026.12.22.02** · Stable channel: **main** · Development channel: **dev** · Development release: **2026.12.23.13**

Find the assistant under **Tools > Parity Check Tuning Plus**. Use it to investigate a selected range after parity/read-check problems have been reported. It does not replace a complete parity check after the underlying problem is addressed.

## Controls

| Control | Purpose |
| --- | --- |
| Method | Sector numbers or percentages, saved independently of correction choice. |
| Start point | Beginning of the requested range. |
| End point | Must exceed the start and remain within the reported size. |
| Write corrections | Choose correcting or non-correcting operation. |
| Show Sector Numbers | Open matching kernel parity entries from syslog. |
| Check | Submit when client validation permits it. |

The array must be eligible and started, another array operation must not be active, and a usable size must be reported. Missing size is rejected rather than guessed.

Review the aligned start sector, requested end sector, and correction mode in the form before choosing **Check**. After the run, open **Last Assistant result** to see the requested range, outcome, errors when available, and the last observed sector. **Plus stop confirmed** means the stop command succeeded and the matching native operation became terminal. A naturally completed, canceled, or interrupted run can have a different outcome.

## Sector mode

Endpoints are non-negative whole numbers within bounds. The starting offset aligns down to a multiple of eight 512-byte sectors. Starting at sector 9 therefore uses aligned sector 8.

## Percentage mode

Use valid numbers between 0 and 100, with end greater than start. The backend computes actual bounds from array size rather than trusting stale browser-converted sector fields.

## Backend checks

Validation is repeated before creating a running marker or invoking `mdcmd`. Invalid, injected, out-of-range, or incorrectly ordered values do not start a check.

The running `parity.check.tuning.plus.partial` JSON stores `startSector`, `endSector`, `correct`, `kernelStart`, and `size`. Each submission carries its own range and correction policy. The native command wrapper captures the start during serialized dispatch. Plus matches that captured start to the observed size, operation type, correction policy, and position before assigning ownership. The page disables submission on stopped arrays. The monitor uses the original stored endpoint even when saved settings change.

## Timing and interpretation

On dev, Plus records the native action along with the original size, mode and bounds. The first confirmed observation checks the endpoint immediately, including when confirmation arrives late. If the position is zero but the driver still reports activity, Plus keeps monitoring until the state is consistent.

Partial monitoring defaults to once per minute. The operation can pass the requested endpoint before the next observation and stop request. The selected end is not an exact physical I/O cutoff.

A correcting check writes parity corrections. Choose deliberately and understand the array state. Logged sectors alone do not identify whether the cause is a disk, cable, power, memory, or another subsystem.

## Popup

Kernel messages are escaped literal text, with machine values kept LTR where appropriate. HTML-looking log text cannot execute as markup. A blocked popup should not crash the assistant.

## Failure and update behavior

Plus only announces a partial start and issues an automatic stop after confirming the captured native ownership. A check with no verifiable start identity may continue under native controls. Once confirmed, monitoring retains ownership when a stop fails or native state is temporarily unavailable, and it verifies the terminal result before announcing completion. An array stop ends the partial check and preserves its diagnostic progress. The Assistant is ready for a fresh bounded request after array start.

## Native pauses on dev

A matching start can first appear paused or already finished. Plus keeps verified partial results separate from full checks. Percentage entries such as `5.` are saved as `5` and can be reused on the next visit.

Plus compares the paused driver identity with the observed resume and retains the validated start, end and correction policy. If continuity cannot be confirmed after a pause, check the native operation and stop it manually if necessary. Plus withholds the automatic stop, full completion report and completion shutdown during this uncertainty. A separately verified new check does not inherit the old stop point.
