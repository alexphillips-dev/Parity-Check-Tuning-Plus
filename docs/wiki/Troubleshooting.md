# Troubleshooting

> Stable release: **2026.12.29.02** · Stable channel: **main** · Development channel: **dev** · Development release: **2026.12.29.01**

## Scheduler settings return to their previous values

On a fresh installation, Plus starts with its own defaults. On earlier builds a save could also fail when enabling temperature pausing or critical shutdown on a host with custom SMART settings. The fix is in stable release 2026.12.29.02. Leave the native SMART files in place. Use one settings tab and wait for each save to finish. Overlapping requests can finish out of order.

After updating, hard-refresh and reopen **Settings → Scheduler**. Re-enter any unsaved changes and check the values again after Apply. A failed activation leaves a warning until the next successful Apply or Defaults, or a reboot. The warning is shared across browser sessions and contains no settings. Rebooting clears the warning without saving changes.

If the warning appears, review the schedule, [temperature limits](Temperature-Management) and relevant system log entries. Record the affected fields and versions before another attempt. Avoid Defaults or reinstalling while troubleshooting. No array operation is needed.

## SMTP reports

If **Save email settings** failed on an earlier dev version, update to the current stable release and hard-refresh the webGUI. Re-enter any unsaved values. A successful save enables **Send test email**. If you see HTTP 403, reopen the authenticated webGUI and try saving again. Save checks the settings locally. Preview works without SMTP. Test, confirmed manual sends and automatic deliveries connect to the server. If there is no download link, check the PDF attachment setting. If the latest result changed, reload the page before sending again.

After updating, hard-refresh the page. If the settings have changed in another tab, reload to review the current values. A busy message means another request holds the settings lock. For a storage error check that the boot device is writable. The username and password each allow 512 UTF-8 bytes. Some characters use more than one byte.

If the test fails after a successful save, verify the SMTP host, matching TLS mode, port, certificate trust, sender permissions and app password. Reopen the webGUI if the session expired. A successful test means the server accepted the message. Check spam filtering and attachment policies if it is missing. For automatic reports check the [event selection](Background-Tasks-and-Notifications#email-reports), History and the plugin log. A `transport` result means the local mail process could not start or prepare the message. Check PHP process support and the system curl installation. Keep credentials and mail contents private.

## Version shows unknown

Inspect `/usr/local/emhttp/plugins/parity.check.tuning.plus/parity.check.tuning.plus.version`. The installer and helper use that same runtime path. Missing, empty, or malformed contents produce plain `unknown`; HTML-looking values are not version markup.

Preserve installer messages and verify package integrity before reinstalling. Do not manufacture a version file to hide an incomplete installation.

## Installation is rejected

Read preflight output. Check the previous tuning plugin and foreign native-hook ownership. Do not delete the native command or backups indiscriminately. See [hook ownership](Installation-Hooks-and-Removal).

## An expected pause/resume did not happen

Record operation category, increment preferences, server clock/time zone, pause/resume times, and Unraid cumulative mode. Include background activity and temperature state. Polling can miss a short task occurring entirely between observations.

## A paused operation remains paused

Check whether its pause was manual, background-owned, temperature-related, outside a window, partial, or associated with pending restart. One finished task is insufficient when another blocker remains. Preserve state before changes.

## Unexpected notifications

Check Unraid delivery settings and the separate increment, heat, and background controls. Fresh informational background messages default off, but an existing saved preference can remain on. A paused operation still exists and participates in background observations.

For completion followed by a native canceled notification, update to `2026.11.03.06` or later. If it recurs, preserve history/progress-save, the completion receipt, kernel operation identity, both notification sources/timestamps, and Unraid version. See [completion coordination](Background-Tasks-and-Notifications).

## Mover detection mismatch

Record the PID file, referenced process arguments, Unraid version, and mover-plugin version. An unrelated process merely mentioning mover should not count. A custom implementation using another identity can require explicit compatibility work.

## Assistant Check is disabled

Check array state, size reporting, another active operation, mode, endpoint syntax, bounds, and ordering. Percentages must be within 0–100. Unknown/zero size is rejected. Validation is repeated by the backend.

## Popup failure

Allow the expected local popup and record its URL/error. The endpoint is Plus `parity.check.tuning.plus.entries.php`. A popup blocker should not crash the assistant itself.

## English or incorrect text

Record locale, entry route (Settings, Plugins, Tools, popup, CLI), exact phrase, and version. Missing translation and poor wording are separate problems. Include proposed wording where possible.

## Check start unconfirmed

Check Main and run `parity.check.plus status` before retrying. If a check is already running, leave it running. Note the command, time, correction mode and when progress appeared. Save the sanitized status and relevant debug lines before the state changes. See [CLI behavior](CLI-Reference#confirmed-native-transitions).

## Unexpected history

For missing older entries, review [early records and missing details](Parity-History#early-records-and-missing-details). If the close control disappears after paging, capture a sanitized screenshot and note the browser, theme, zoom level and page size. Escape can close the dialog.

If the dialog shows only `0`, see the [History display fix](Parity-History#history-displays-only-0). Preserve the native log and avoid starting another check for this symptom.

Preserve relevant shared history and progress/progress-save records. Include event order, cancellations, restarts, disk-assignment changes, and language changes. Do not erase the evidence before reporting.

## Check running with a tracking warning

Do not start another check. Check Main and the plugin log for a failed marker, progress write or schedule update. Verify the boot device is writable and the monitor runs again. Missing progress can be detected on a later monitor pass. If the log reports an unreadable History overlay, preserve the overlay and journals before repair. See [History safeguards](Parity-History#input-and-accounting-safeguards).
