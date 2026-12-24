# Complete settings reference

> Stable release: **2026.12.22.02** · Stable channel: **main** · Development channel: **dev** · Development release: **2026.12.23.20**

## Email reports on dev

Expand **Email reports** below **History** or, on a fresh installation, below the settings buttons. The [SMTP panel](Background-Tasks-and-Notifications#email-reports-on-dev) saves its own settings. Delivery defaults to **Off**. Choose completion, increment pauses or both. Enter the server, security mode, port, optional username and password, sender and one recipient. **Save email settings** enables **Send test email**. Changes require another save. Scheduler Apply and Defaults leave this panel alone. **Remove email settings** clears it.

Expand **Report options** to choose the email format, PDF, server identification, history depth, wait and increment details, estimates, temperature summary, drive rows, technical notes and optional HTTPS link. Preview works with unsaved options. Detailed PDF and temperature summary must both be enabled for drive rows.

## Scheduler settings

The table is derived from checked `default.cfg`. Raw values do not imply that every field is visible or fully host-qualified. Prefer the UI for normal configuration.

| Raw key | Default | Meaning |
| --- | --- | --- |
| `parityTuningPlusScheduled` | `1` | Scheduled checks use increments. |
| `parityTuningPlusManual` | `0` | Manual checks use increments. |
| `parityTuningPlusAutomatic` | `0` | Automatic checks use increments. |
| `parityTuningPlusFrequency` | `0` | 0 daily, 1 custom, 2 weekly. |
| `parityTuningPlusResumeCustom` | `5,15,25,35,45,55 * * * *` | Five-field custom resume cron entry. |
| `parityTuningPlusResumeDay` | `0` | Resume weekday; Sunday is 0. |
| `parityTuningPlusResumeHour` | `0` | Resume hour in server time. |
| `parityTuningPlusResumeMinute` | `15` | Resume minute. |
| `parityTuningPlusPauseCustom` | `0,10,20,30,40,50 * * * *` | Five-field custom pause cron entry. |
| `parityTuningPlusPauseDay` | `0` | Pause weekday; Sunday is 0. |
| `parityTuningPlusPauseHour` | `7` | Pause hour in server time. |
| `parityTuningPlusPauseMinute` | `30` | Pause minute. |
| `parityTuningPlusNotify` | `1` | Increment pause/resume notification preference. |
| `parityTuningPlusRecon` | `0` | Optional parity-sync/data-rebuild increment handling. |
| `parityTuningPlusClear` | `0` | Optional disk-clear increment handling. |
| `parityTuningPlusRestart` | `0` | Plus attempts a matching full parity/read check after a clean array stop. |
| `parityTuningPlusShutdown` | `0` | Request shutdown after the tracked operation succeeds and its history is saved. |
| `parityTuningPlusMover` | `1` | Pause around recognized mover activity. |
| `parityTuningPlusBackup` | `1` | Pause around supported backup/restore activity. |
| `parityTuningPlusBackground` | `0` | Informational task notification preference, independent of pause behavior. |
| `parityTuningPlusHeat` | `0` | Temperature pause/resume policy. |
| `parityTuningPlusHeatHigh` | `3` | Pause offset below warning limit, Celsius. |
| `parityTuningPlusHeatLow` | `8` | Resume offset below warning limit; should exceed pause offset. |
| `parityTuningPlusHeatNotify` | `1` | Temperature notification preference. |
| `parityTuningPlusHeatShutdown` | `0` | Separate critical-temperature shutdown policy. |
| `parityTuningPlusHeatCritical` | `2` | Shutdown offset below critical limit. |
| `parityTuningPlusHeatTooLong` | `30` | Minutes for excessive heat-pause notification handling. |
| `parityTuningPlusLogging` | `0` | 0 Basic, 1 Debug, 2 Testing. |
| `parityTuningPlusLogTarget` | `0` | 0 syslog, 1 syslog and flash, 2 flash only. Applies to every logging level. |
| `parityTuningPlusMonitorDefault` | `17` | Idle monitor interval, minutes. |
| `parityTuningPlusMonitorHeat` | `7` | Temperature-oriented monitor interval, minutes. |
| `parityTuningPlusMonitorBusy` | `6` | Active-operation monitor interval, minutes. |
| `parityTuningPlusMonitorPartial` | `1` | Fallback partial monitor interval in minutes. The temporary endpoint watcher operates separately. |
| `parityProblemPlusType` | `sector` | Saved method is sector or percent. Capacity entries convert to sectors. |
| `parityProblemPlusStartSector` | `0` | Saved sector start. |
| `parityProblemPlusStartPercent` | `0` | Saved percentage start. |
| `parityProblemPlusEndSector` | `20971520` | Saved sector end. The fresh default spans 10 GiB from zero. |
| `parityProblemPlusEndPercent` | `0` | Saved percentage end. |
| `parityProblemPlusCorrect` | `0` | CLI policy with 0 for non-correcting and 1 for correcting. On dev the web form confirms corrections per run and saves 0 after a confirmed start. |

## Important distinctions

- Fresh informational background messages default off; mover/backup pauses default on.
- Updates preserve saved settings rather than forcibly applying these defaults.
- Defaults replaces saved values, reloads them, and regenerates schedules.
- Fresh installations and Defaults use syslog. Updates preserve the saved destination. Check the target before using flash logging.
- Monitor fields control periodic cron observations, not instantaneous subscriptions.
- Percentage and sector fields are separate; backend validation derives the selected method's authoritative running range.
- Retired Docker/container keys can remain in saved configurations after a normal update, but current runtime code ignores them. Defaults intentionally replaces the saved file with the current defaults.

Read [scheduling](Scheduling), [background tasks](Background-Tasks-and-Notifications), [temperature management](Temperature-Management), and [assistant](Parity-Assistant) before changing policies.

## Apply and Defaults

On dev, cumulative mode and unavailable integrations hide controls without resetting their saved preferences. Daily and weekly schedules offer minutes 00 through 59. Turning off either thermal policy ignores edits to its hidden offsets. Only a saved value of 1 enables shutdown. Completion shutdown requires a successful result with zero recorded errors, and Plus checks the policy, native state and matching History again after the warning.

Apply validates enabled increment schedules before saving. Defaults restores the shipped configuration even when the edited schedule is invalid. Each submission derives its command from the button used; a canceled Defaults submission cannot leave a reset selected for a later Apply. Defaults deliberately replaces saved preferences, while ordinary updates preserve them.
