# Background tasks and notifications

> Stable release: **2026.12.22.02** · Stable channel: **main** · Development channel: **dev** · Development release: **2026.12.23.19**

## Email reports on dev

1. Use HTTPS to open **Settings → Scheduler → Parity Check Tuning Plus**. Expand **Email reports** at the bottom, below **History** when available. You can leave automatic delivery **Off** while testing.
2. Enter the SMTP host and select required STARTTLS (usually port 587) or implicit TLS (usually 465). Custom ports are supported. Use a trusted certificate matching the host. Enter your username and an app password, or leave both empty for a relay that accepts unauthenticated mail over TLS.
3. Enter one sender and one recipient. The buttons and messages are centered below the recipient field. Select **Save email settings** and wait for confirmation. Saving sends no mail. Select **Send test email** once it becomes available. Check the inbox for a labeled sample and, if enabled, an English PDF. This test uses saved values and starts no array operation.
4. Select a delivery schedule and save again. A blank password keeps the existing secret for the same server, port, security mode and username. **Off** retains the configuration. **Remove email settings** deletes it. The password is recoverable from the boot device. Keep flash backups private.

If another tab saves or removes the settings, reload this page to review the current recipient before continuing. Each save creates a new revision. Plus skips reports waiting for dispatch if that revision changes. Delivery already in progress uses the original destination.

**On completion** sends the result after Plus saves a tracked operation to History, including cancellations and recorded failures. **At each increment pause** sends cumulative progress when Plus observes a running segment become paused, including manual pauses. **Both** enables both events. Resume, restart bookkeeping and partial Assistant checks do not trigger those full-operation reports. Native Unraid notifications remain independent and can arrive alongside these emails.

Under **Report options**, the [Assistant](Parity-Assistant) has separate switches for completed runs, errors, interruptions or cancellations, rejected starts and unconfirmed automatic stops. Each defaults to off. **Attach Assistant PDF** controls only these messages. A completed run with errors sends a single report when either matching option is enabled. The full-operation schedule can remain **Off** while these alerts are enabled. Disable all five event switches to stop Assistant emails while keeping the SMTP configuration. Reports exclude raw syslog text. Completed Assistant HTML and PDF reports can show an [array sector map](Parity-Assistant#review-a-result) based on the recorded position and up to 32 historical sector numbers.

On dev, verified native pauses and resumes are recorded regardless of the parent process. When the first observation is already paused, a coherent native start and pause contribute to the final duration and error count. An increment email requires an observed running segment and a native finish time later than its start. A later confirmed pause takes precedence over the initial observation time when calculating runtime.

Plus records a running segment before a backup or mover can pause it on first detection. A verified native abort (exit code `-5`) qualifies for a failure report. Internal restart bookkeeping does not. Elapsed time spans the first segment start through the final finish. Errors show the highest verified count observed while running, paused, stopped or finished, including the matching native History result. Adding counts across segments could count the same errors twice.

The HTML and plain-text versions use the configured language. The printable A4 PDF uses English technical labels and a progress gauge. The time breakdown shows active time as a share of elapsed time. The details include the recorded trigger and native status. Compare active and elapsed time to see time spent inactive. Average speed uses bytes processed per active second in decimal MB/s. Position and size are in KiB, with decimal TB for capacity. A dash means the value is unavailable. Canceled operations do not claim full coverage. Reports include operation timing, errors, native action, exit status and versions. No disk serials or raw logs are attached.

Use **Preview email and PDF** with sample data before configuring SMTP, or select a compatible record from History. The popup opens on the **Email** tab using your current options. When the attachment is enabled, switch to **PDF** to browse pages, zoom or download the file. The preview uses the same layout as the attachment. Fonts can vary slightly by device. On small screens the preview fills the display. Close it with the × button or Escape to return to the settings. If you tabbed into the email to scroll it, press Shift+Tab to return to the dialog controls first. Collapsing Email reports cancels a pending preview. Previewing saves nothing and sends no email.

Sending the latest completed report requires saved email settings and confirmation. It always uses the latest eligible completion shown when the page loaded, independent of the preview selection. Reload after a new completion.

**Report options** lets you choose summary or detailed email, a one-page or detailed PDF, or no attachment. Detailed email and PDF are the defaults. The server name, custom alias, HTTPS link and individual drive rows are opt-in. Leave the address blank to keep your webGUI hostname private. An optional HTTPS hostname with a port links to Scheduler. Paths, IP literals, credentials and queries are rejected. An alias can use up to 40 ASCII letters, digits, spaces, underscores or hyphens and must begin with a letter or digit.

Increment reports show the pause owner, observed restrictions, remaining work and estimated active time when available. A finish estimate requires a schedule-owned pause with a usable future window and no other observed blocker. It assumes the same speed and no extra interruptions. Manual pauses have no promised resume time. Observed waits can overlap.

The detailed PDF plots active intervals and speed by increment. The email lists up to 10 recent increments. Compare with 3, 5 (default) or 10 earlier full checks of the same action, mode, size and recorded slot layout. A median needs at least three matches. A speed drop of 15% or more prompts a review. This comparison cannot detect a replacement drive of the same size in the same slot.

Temperatures are sampled in Celsius by array slot. First, peak and latest describe observations, which can miss peaks or be interrupted by a reboot. Limits reflect the latest observed heat settings. Enable drive rows for individual readings in a detailed PDF. A dash marks missing data. No serial numbers are needed.

For older Unraid layouts without a size column, report comparisons can use the matching Plus annotation or its saved measurements. An unknown or conflicting size excludes the result from comparisons.

History previews use up to 25 recent compatible Plus results. The last 10 tracked operations retain detailed measurements for up to 128 recent increments each. Older records can lack coverage, temperature, timing or layout data. The plugin keeps the original History rows. Removing email settings does not delete History.

Delivery uses PHP process support and `/usr/bin/curl` with SMTP and TLS 1.2 or later. Each attempt has a 15-second limit. Failed messages are logged by category without automatic resend. See [troubleshooting](Troubleshooting#smtp-reports-on-dev).

## Detection

Mover detection validates `/var/run/mover.pid`, reads `/proc/<pid>/cmdline`, checks executable/script identity, and rechecks PID-file ownership. It recognizes native `mover`, the older mover script identity, and known `age_mover`/`share_mover` script names.

An unrelated grep, editor, Python command, or shell command string mentioning mover is insufficient. Missing, malformed, overflowing, stale, or unrelated PIDs are rejected.

Plus checks the installed integration, its task marker, and the process command line for supported Appdata Backup and CA Backup workers. The legacy plugin may report its archive-copy child PID, so Plus also checks for the corresponding PHP worker. The sanitized support snapshot reports `backup_task` as `running`, `idle`, `stale`, `unavailable`, or `not_installed`.

## Polling

Default intervals are 17 minutes for idle monitoring, 6 for active operations, 7 for temperature-oriented monitoring, and 1 for partial checks. A short task beginning and ending between observations may not produce a transition.

## Pause ownership

Background markers store JSON:

| Field | Meaning |
| --- | --- |
| `paused` | The kernel start, action, size, and correction mode of a Plus-owned pause, or false. |
| `pausedAt` | The native pause timestamp when available. |
| `notified` | Plus sent the start notification. |

Mover and backup are observed together under a background-state lock. Ownership can transfer through overlapping tasks. Finishing mover while backup remains active cannot cause an early resume.

When a native pause time arrives late, Plus checks the command, operation and paused position before accepting the timestamp. Older delivery receipts may lack enough operation details to suppress a native notification after updating.

Manual pauses retain priority while mover, backup, and heat conditions are tracked. Before resuming, Plus checks the same pause identity, live background tasks, temperature, partial-check or restart ownership, and the increment window. Hot disks can transfer a Plus-owned pause to temperature handling.

## Notifications

Fresh informational background notifications default to **No**. Pause preferences remain independent. Updates preserve an existing saved choice.

Enabled task start/finish messages are paired through recorded state, avoiding repeated announcements on each poll. Unraid system notifications must also allow delivery.

Increment, heat, and informational background notifications are separate controls. Turning off delivery is not a way to disable the underlying pause policy.

## Completion coordination

Plus uses a terminal result only when it matches the last tracked native segment. It saves the corresponding History annotation and merges errors before delivering the summary. If the write fails, it retains progress for retry. Unraid owns the shared history and monitor state.

Only recognized native array **finished** messages enter coordination. A shared completion lock serializes analysis and matching native notices. Paused-increment suppression requires proof the same increment remains paused. Completion suppression requires a new matching browser-only notice in Unraid's unread queue. The resulting `completion.json` records the operation and terminal status, reported errors, and creation time.

A new run, changed kernel result, higher error count, invalid receipt, unknown state, lock failure, or unverified delivery leaves native fallback available. Mail and notification agents lack equivalent delivery evidence, so their native alerts remain eligible. The installer restores the original notifier on removal.

## Diagnose a mismatch

Record task states, whether the operation was already paused, the increment window, and temperature conditions. Preserve state before changes; do not delete ownership markers to force resume. See [diagnostics](Diagnostics-and-Support).
