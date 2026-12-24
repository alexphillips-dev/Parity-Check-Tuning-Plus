# Temperature management

> Stable release: **2026.12.22.02** · Stable channel: **main** · Development channel: **dev** · Development release: **2026.12.23.13**

## Relative thresholds

Settings are offsets from Unraid warning/critical limits, not absolute temperatures. With a warning limit of `45°C`:

| Setting | Offset | Result |
| --- | --- | --- |
| Pause | 3 | `42°C` |
| Resume | 8 | `37°C` |

Plus labels all three offsets in Celsius, including on Fahrenheit hosts. With heat pausing enabled, Apply requires the resume offset to be at least one degree Celsius greater than the pause offset. The resulting gap prevents repeated transitions near one threshold. Dev accepts exact decimal gaps such as `3.1` and `4.1`.

Explicit nonnegative per-drive limits take precedence. Zero disables that limit. Negative per-drive values inherit native NVMe-reported limits, SSD overrides, or general Unraid limits. Malformed offsets use shipped defaults in memory, and overlapping saved offsets use a safer resume threshold. Valid drive entries remain eligible for critical checks when another record is malformed.

## Pause/resume

Monitoring is disabled by default. When enabled, the heat marker identifies a temperature pause. Cooling must satisfy configured resume conditions and the relevant operation increment window. Native command status and observed state must confirm pause/resume before success notices or marker removal. Failed eligible resumes retain the heat marker for retry. If a disk reaches the pause threshold while mover or a backup already holds a Plus pause, it must cool to the resume threshold before work can continue. Other active blockers still apply.

Plus allows the inherited spun-down reading. Missing readings for an otherwise eligible array disk defer automatic heat resume. Disabling heat pausing allows Plus to release its own heat pause when the remaining blockers clear.

## Critical shutdown

This is separate and disabled by default. Critical monitoring covers available array and pool disks even while idle, stopped, restarting, or running an Assistant check. After the notification delay, Plus rereads the saved policy, native temperature readings, and effective limits. Shutdown is aborted when the policy is disabled or no available disk reading still confirms the critical condition. The default offset of 2 yields a shutdown threshold of `53°C` for a `55°C` critical limit.

On dev, Apply rejects an offset at or above any enabled critical limit. When a disk limit changes and an old offset would produce a threshold of zero or less, that disk uses its native limit. A zero native limit stays disabled. Only an accepted critical shutdown command creates a new startup record.

Shutdown affects more than parity performance. Review built-in help and validate the intended policy on a test host before enabling it.

## Excessive pause notification

The raw `parityTuningPlusHeatTooLong` default is 30 minutes. A heat pause remaining above the resume threshold can produce the corresponding notification when heat notifications are enabled.

## Reporting

Include native warning/critical limits, per-drive overrides, Plus offsets, temperature units, observed disk temperatures, and pause/background/cooling order. One later temperature screenshot does not establish the state during an earlier transition.
