# Configuration and state

> Stable release: **2026.12.22.02** · Stable channel: **main** · Development channel: **dev** · Development release: **2026.12.23.18**

## Locations

| Item | Location |
| --- | --- |
| Runtime | `/usr/local/emhttp/plugins/parity.check.tuning.plus/` |
| Persistent configuration/state | `/boot/config/plugins/parity.check.tuning.plus/` |
| Configuration | State-directory `parity.check.tuning.plus.cfg` |
| Optional SMTP on dev | State-directory `parity.check.tuning.plus.smtp.json` includes the recoverable password. Protect backups and exclude this file from diagnostics. |
| Displayed version | Runtime-directory `parity.check.tuning.plus.version` |
| Shared history | `/boot/config/parity-checks.log` |
| Plus history | `parity.check.tuning.plus.history.overlay` in the plugin state directory. On dev, the latest 10 tracked results can include report measurements for up to 128 recent increments each. |
| Temporary report observations on dev | /var/run/parity.check.tuning.plus.trace holds one operation’s sampled drive temperatures by slot and recent pause reasons. A reboot clears this file. |
| Native catalogs | `/usr/local/emhttp/languages/<locale>/paritychecktuningplus.txt` |
| Bundled catalog data | Runtime `locales/` directory |

## State suffixes

These use the `parity.check.tuning.plus.` prefix in the state directory.

| Suffix | Purpose |
| --- | --- |
| `cfg` | Saved settings. |
| `cron` | Generated schedules. |
| `progress`, `progress.save` | Active observations and the most recently archived analysis input. |
| `progress.pending.*` | Confirmed terminal journals waiting for History persistence after a newer run begins. |
| `progress.damaged` | The last unreadable progress journal retained when a verified new run starts. |
| `restart`, `disks` | Restart information and disk-identity snapshot. |
| `scheduled`, `manual`, `automatic` | Trigger classification. |
| `increment`, `window-edge` | Custom window state and the most recently applied schedule edge. |
| `manual-pause`, `window-pause` | Explicit and window pause ownership tied to the observed native operation. |
| `settings-pending` | Schedule recovery receipt for an interrupted Apply or Defaults. |
| `settings-damaged` | Last invalid journal retained after schedule recovery. |
| `mover`, `backup` | Background observation/pause-ownership JSON. |
| `background.lock` | Serializes background-state handling. |
| `completion.lock` | Serializes history/notification analysis and matching native finish requests. |
| `completion.json` | Confirmed browser-summary receipt with native start, end, status, category, reported errors, and creation time. |
| `partial` | Validated running range, native ownership, monitor interval and observed error and position checkpoints. The temporary request receipt lives in `/var/run/parity.check.tuning.plus.assistant-request`. The running watcher holds a lock at `/var/run/parity.check.tuning.plus.partial-watch`. Only a held lock with the matching run identifier indicates an active watcher. |
| `partial-result` | Up to 25 Assistant results in 64 KiB. The latest result remains at the top level. Previous results are in `archive`. |
| `restart-result`, `waits` | Latest restart outcome and observed wait times for the matching journal. |
| `hot`, `critical` | Temperature state. The heat pause records its kernel identity. |
| `stopping`, `tidy` | Lifecycle observations. |
| `shutdown` | Completion shutdown policy marker. Plus binds it to the first progress record of the operation. |
| `log`, `log.1` | Flash-target log and its previous generation, rotated at 4 MiB. |
| `history` and diagnostic suffixes | Copies/evidence around history processing. |

## Preserve relationships

On dev, Plus checks the recorded trigger, stopped phase and pause ownership before restarting. A saved automatic pause needs matching evidence. An older pause with no owner remains a manual hold. The array lifecycle owns the clean-start marker, so an idle monitor cannot erase it. When trigger markers conflict, a matching active journal takes precedence. Status reads leave markers untouched.

Plus rejects saved restart positions beyond the last recorded active position or following a terminal journal entry. If the saved data conflicts, review the restart result and plan a fresh full check.

On dev, repeated stop events after the array goes idle preserve an existing restart checkpoint. Plus verifies the complete checkpoint write before announcing a restart attempt. A write failure produces an alert. Check the system log and boot device before relying on automatic restart.

Markers express decisions from different lifecycle stages. Removing one can discard ownership or evidence. Progress, restart information, and disk snapshots must describe the same operation. Do not copy markers from another installation or use deletion to force resume.

Use the UI for settings and collect evidence before changing state. Updates preserve configuration; Defaults replaces it and regenerates schedules; removal deletes the state directory.

The current defaults omit retired Docker/container settings. A normal installer update preserves existing configuration bytes; obsolete values are ignored by the runtime. Defaults deliberately resets the complete saved file to current defaults. The old `starting` and disk-spinup marker constants had no producer and are no longer part of the active runtime state surface.

## Language boundary

Keys, state identity, filenames, and protocol values are stable. Locale changes affect presentation. An empty Unraid session locale selects English.

## Validation and ownership

In dev, `/var/run/parity.check.tuning.plus.mdcmd.lock` identifies the last successful check transition. An observer checks it again under the native command lock before writing the trigger. A separate `.observing` lock lets the monitor wait for startup without blocking pause or cancel. Critical temperature protection runs before this wait. Both locks are temporary runtime state.

Kernel numeric fields must fit the host integer range; unavailable, incomplete, or corrupt state cannot create an active-operation claim. Reloading state refreshes displayed descriptions. Explicit scheduled/manual/automatic trigger markers are mutually exclusive. Restart state validates action, bounds, integer overflow, and correction flag; removed, added, or replaced array assignments prevent offset restart. Pool-only assignment changes do not invalidate the array snapshot. Partial checks, rebuilds, and clears are ineligible for Plus offset restart. Legacy pause markers without kernel identity cannot authorize automatic resume. A saved automatic owner can follow a verified restart and confirmed pause to its new kernel identity. A manual pause stays paused until an explicit action. Canceled-history cleanup must match the saved operation, never just the latest canceled row.

## Progress record protocol

The progress writer stores a header followed by pipe-separated observations in this order:

```text
type|date|time|sbSynced|sbSynced2|sbSyncErrs|sbSyncExit|mdState|mdResync|mdResyncPos|mdResyncSize|mdResyncCorr|mdResyncAction|Description
```

Data rows retain the existing trailing separator. `date` is a human-readable timestamp and `time` is Unix epoch seconds. `sbSynced` identifies the native increment start and `sbSynced2` is its finish time when available; zero means no published finish. Runtime accounting uses segment timing and kernel-start identity. `sbSyncErrs` stores the error count, and `sbSyncExit` carries native status, including success `0` and cancellation `-4`. The writer preserves every field even when a particular reader does not bind an otherwise unused column.

In dev 2026.12.23.02, active observations can append a validated version such as `[Unraid 7.4.1]` inside the Description field. Field order and delimiters stay unchanged. Plus records observed versions in order in the private History overlay. Replay uses the saved observations, including after a restart, and leaves older records without version data unassigned.

Operation types, field names, action tokens, and stored descriptions remain English protocol values. The history renderer translates presentation without rewriting those values. Older temperature/restart annotations remain accepted. Recognized `PARTIAL`/`PARTIAL STOP` diagnostics do not establish a full-array completion: if their running marker is missing, analysis saves the progress as diagnostic evidence rather than generating a full-check history row, summary, or completion-shutdown action.
