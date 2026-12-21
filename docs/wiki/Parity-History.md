# Parity history

> Stable release: **2026.12.15.02** · Stable channel: **main** · Development channel: **dev** · Development release: **2026.12.21.01**

The History view merges native `/boot/config/parity-checks.log` records with Plus completion annotations kept in the plugin state directory. Unraid retains ownership of its log and can append to it independently. The view incorporates prior extended history layouts and hides a precisely matched restart cancellation. The renderer exposes operation, date, size, runtime, speed, status, and errors, with elapsed-time/increment columns when extended layouts are handled.

## Runtime and elapsed time

Runtime is time actually running. Elapsed time includes pauses between increments. Thirty hours of work spread across days should not be interpreted as continuous running for the full calendar duration.

Use **Outcome** to show all rows, successful checks without errors, rows with errors, or canceled operations. For a newer row with recorded waits, open **Observed wait times** under elapsed time. Wait estimates are based on observations and can overlap when several blockers are active. Older history rows retain their original timing detail.

## Stable storage

Machine action tokens such as `check P`, trigger names, and stored extended descriptions remain English. Presentation translates separately, allowing history written under one GUI language to be read after switching languages.

The completed-history regression creates actual synthetic progress under Japanese, runs analysis, and checks that stored fields remain parseable English protocol values.

## Older layouts

Several historical Unraid/plugin field layouts are accepted. Missing extended values can show blank extra fields. Very old unsupported or malformed layouts may be skipped rather than guessed.

The renderer is integrated through a native hook with a Plus-owned backup. See [installation hooks](Installation-Hooks-and-Removal).

## History displays only 0

On Unraid 7.4.1, the previous Plus link can prevent the history command from running. Development release `2026.12.21.01` corrects the installation. Review [channel switching and downgrade limits](Installation-and-Migration) before testing. Open History again from Main and Scheduler. Existing entries or the empty-history message should appear. Keep `/boot/config/parity-checks.log` intact. No new check is needed.

## Diagnose unexpected rows

Preserve relevant shared history rows and Plus progress information before refreshing, reinstalling, or removing files. Include starts, pauses, resumes, completion/cancellation, reboots, disk-assignment changes, and language changes.

The `analyze` CLI command saves eligible completion annotations and can apply completion shutdown policy. The History page is read-only.

## Input and accounting safeguards

Supported five- through ten-field rows remain readable together. Very old four-field rows are ignored. Malformed duration/size/date rows are skipped, and displayed text is escaped. Duplicate pause/stop/restart observations count each kernel segment only once; duplicate resume observations do not add increments. The initial correction policy is retained if terminal metadata clears its flag. Corrupt progress is preserved for diagnosis and cannot take ownership of native finish notifications.

Valid older progress annotations remain compatible. Partial-check diagnostic records are kept separate from full-check history even if a running marker has been lost: analysis saves those records for diagnosis without claiming a full-array completion or invoking completion shutdown.

If Plus cannot save a verified completion, it retains the journal for automatic retry. A later run can use its own journal while the earlier confirmed result waits for History persistence.
