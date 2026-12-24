# Scheduling

> Stable release: **2026.12.22.02** · Stable channel: **main** · Development channel: **dev** · Development release: **2026.12.23.20**

## Two schedules with different jobs

Unraid's Scheduler starts normal scheduled parity checks. Plus controls pause/resume windows after an operation exists. Plus does not normally generate the monthly parity-check start event.

Scheduled, manual, automatic, parity-sync/data-rebuild, and disk-clear categories are configured independently. Extending rebuild/sync or clear work also extends the time before that operation finishes; those choices default off.

Plus skips its scheduled pause/resume commands when native cumulative mode is enabled. On dev, the preview and generated jobs exclude unavailable operation types. Saved choices remain available if parity returns. Regenerating cron omits those jobs and keeps Plus monitoring active. Switching from an invalid Custom schedule to a valid Daily or Weekly schedule restores Apply.

## Daily increments

Set resume and pause times. Raw defaults are `00:15` and `07:30`. For three-hour windows, use `00:15` and `03:15`. A 30-hour operation may then span about ten windows, before other pauses and interruptions.

Times use the server's configuration. Windows can span midnight. Editing a schedule does not itself create a new monthly check.

## Weekly increments

Select days as well as clock times. Cron uses Sunday as day `0`. Active-window evaluation uses days and minutes within the week, including Sunday/Monday crossings. Resume is inclusive and pause is exclusive. Clock-controlled regressions cover the boundary; actual cron execution and DST remain host acceptance work.

## Custom increments

Use five fields:

```text
minute hour day-of-month month day-of-week
```

For example, `15 0 * * *` represents a daily `00:15` event. Pause/resume entries must not be identical. The UI and backend validate field bounds, lists, ascending ranges, positive steps on stars/ranges, and three-letter month/day names. Command text, newlines, zero steps, out-of-range values, and identical normalized schedules are rejected. Monitor minute intervals must be whole numbers from 1 through 59.

Custom schedules use a five-field subset of cron. Lists, ranges, steps, name aliases, and both Sunday numbers are supported. When both day fields are restricted, either field can match. Plus emits separate native jobs for those two date rules so the installed calendar matches the preview across cron implementations. Extensions such as `L`, `#`, `?`, and macros are unsupported. [crontab(5)](https://www.man7.org/linux/man-pages/man5/crontab.5.html)

Settings reject pause and resume expressions that can occur in the same minute. For already-saved overlaps, pause wins the tie. Cron and monitoring record observed edges, and monitoring reconciles missed edges and retries failed native transitions. A normal check can begin its first increment before the first Plus closing edge. Once a pause is Plus-owned, turning off the associated policy releases it when the remaining blockers clear.

On dev, both edges must be possible. February 29 is valid. February 31 by itself is invalid. A restricted day of month and a restricted weekday use cron's either-day rule, so a matching weekday can still make an expression valid. Preview and Apply check expanded lists and ranges for overlap. Invalid submissions leave the last working schedule intact.

In custom expressions, use whole month and weekday names such as `jan-mar` and `mon,wed`. Adjacent names without a comma or range separator are invalid. A corrupted monitor interval falls back to its shipped value in memory.

On dev, a step wider than its range selects just the first value. For example, `1-2/5 * * * *` selects minute 1 each hour. When all increment types are off, Apply keeps the saved custom expressions and ignores hidden edits. Re-enable a type to review and validate those fields.

Manual CLI actions preserve the Custom window. A successful change to the pause or resume jobs clears the recorded window, while a cadence-only change preserves it. A failed activation restores the previous job file. Preview, status, and recovery read the configured Unraid time zone from the system zone link when available. Custom time-zone files and DST behavior still need live-host testing.

## Other pause conditions

Background activity, temperature, manual requests, and restart state affect execution. A background task finishing does not justify resuming a pause that Plus did not own.

## Inspecting schedules

Choose **Preview schedule** in Scheduler to inspect draft settings before applying them. The preview lists the selected operation categories, the next resume and pause times in the server timezone, and the native scheduled check when its cron entry is available. It also shows whether native cumulative scheduling controls increments. The preview uses cron clock times. Verify clock changes and DST behavior on the host.

Apply and Defaults commit settings after native cron activation succeeds. Failed activation preserves the previous settings and restores the previous cron file. If the process is interrupted, the next schedule reconciliation uses the saved settings to determine whether to keep or roll back the proposed jobs. Use the progress dialog result and Scheduler status to confirm what took effect.

On dev, each generated pause and resume command includes a revision derived from the enabled operation types and schedule. A queued command from a superseded schedule cannot reopen or close the window. Daily and Weekly modes preserve the saved Custom expressions. Preview checks the schedule independently of temperature settings.

Plus generates `parity.check.tuning.plus.cron` in its configuration directory and invokes Unraid's `update_cron`. Inspect that file during diagnosis. Explicit pauses stay held when a Plus window opens. An eligible schedule-owned pause can resume when its window opens and the other blockers clear.
