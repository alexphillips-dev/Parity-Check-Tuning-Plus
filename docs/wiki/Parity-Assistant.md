# Parity assistant

> Stable release: **2026.11.04.05** · Stable channel: **main** · Development channel: **dev** · Development release: **2026.12.05.03**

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

The running `parity.check.tuning.plus.partial` JSON stores `startSector`, `endSector`, `correct`, `kernelStart`, and `size`. Each form submission carries its own range and correction policy. Starts are serialized, and a pending marker protects the request until Plus can verify the observed kernel run, size, operation type, correction policy and position. The page disables submission when the array is stopped, including when Unraid still reports a positive size. The monitor uses that stored end bound; later settings edits cannot silently move it.

## Timing and interpretation

Partial monitoring defaults to once per minute. The operation can pass the requested endpoint before the next observation and stop request. The selected end is not an exact physical I/O cutoff.

A correcting check writes parity corrections. Choose deliberately and understand the array state. Logged sectors alone do not identify whether the cause is a disk, cable, power, memory, or another subsystem.

## Popup

Kernel messages are escaped literal text, with machine values kept LTR where appropriate. HTML-looking log text cannot execute as markup. A blocked popup should not crash the assistant.

## Failure and update behavior

A native command must succeed and become active within the requested operation constraints before Plus announces a partial start. Monitoring retains ownership when a stop fails or native state is unavailable. The Assistant verifies terminal timing and identity before announcing completion, cancellation, or error. Malformed, stale and legacy markers are detached from unrelated operations. Their partial progress is kept separate from the next full run. An already-running partial check created by an older build can therefore continue as a normal native check after updating; cancel it deliberately through native controls if needed. Changing assistant fields does not change the running range or correction label. In dev, an array stop ends the partial check, keeps the progress for diagnostics, and leaves the Assistant available for a fresh bounded check after array start. The UI retains the native grid on desktop/mobile and with translated help.
