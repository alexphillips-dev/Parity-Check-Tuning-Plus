# Background tasks and notifications

> Stable release: **2026.12.15.02** · Stable channel: **main** · Development channel: **dev** · Development release: **2026.12.21.02**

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
