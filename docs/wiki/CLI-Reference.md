# CLI reference

> Stable release: **2026.12.22.02** · Stable channel: **main** · Development channel: **dev** · Development release: **2026.12.23.18**

The installer creates `/usr/local/bin/parity.check.plus` as a symlink to the Plus PHP entry point. That command name participates in CLI-mode detection; invoking the PHP file directly is not identical.

```text
parity.check.plus help
parity.check.plus status
```

| Action | Behavior |
| --- | --- |
| `help`, `--help` | Show usage without an unrecognized-option error. |
| `status` | Report state, pause ownership, blockers, next window, and last restart. Add `--json` for the same sanitized support snapshot shown in Scheduler. |
| `pause` | Request and preserve an explicit pause across Plus schedule windows. |
| `resume` | Request resume through plugin checks. |
| `analyze` | Analyze eligible progress and update history. |
| `check` | Start a manual check using the correction setting from Scheduler. |
| `correct` | Explicit correcting-check request when allowed. |
| `nocorrect` | Explicit non-correcting-check request when allowed. |
| `cancel` | Request cancellation. |
| `start`, `stop` | Request array start/stop on supported versions. |
| `config` | Log/reload configuration and regenerate schedules. |
| `updatecron` | Regenerate plugin cron entries. |
| `defaults` | Replace settings, reload defaults, and regenerate schedules. |
| `partial` | Start from saved assistant inputs after backend validation. |

On dev, status reports an operation with positive speed and zero position as unknown until progress is visible. A missing temperature reading that prevents an automatic resume appears as a temperature blocker. Q parity reconstruction is classified as parity sync.

## Operational effects

Both forms of Status leave plugin state untouched. Start, stop, cancel, and correcting commands have operational effects. Use `correct` or `nocorrect` to select a specific mode.

View history through the GUI History control. The former unimplemented `history` CLI placeholder was removed from the command handler and help.

## Testing-mode help

Testing mode exposes descriptions for additional maintenance actions. All 42 catalogs translate those descriptions; action names remain literal. Changing language must not change command syntax.

## Missing command or version

Inspect the CLI symlink and runtime entry point after installation. Do not point the link at another plugin. For `unknown` version, inspect the runtime version file and installation evidence using [troubleshooting](Troubleshooting).

## Confirmed native transitions

`check` maps native `write=NOCORRECT` to a non-correcting request and an empty native write option to a correcting request. A missing preference defaults to non-correcting. Full and partial starts require a started array and a matching active operation. Successful CLI cancellation retains the original operation description.

In dev 2026.12.23.02, Plus checks immediately and then once a second for up to 30 seconds after a successful start request. It sends the command once. The scheduled correction preference printed by `check` does not change its **Manual** trigger. The native scheduler uses the same observation window for a new check.

Plus waits for three consecutive matching observations of the start time, action, size and correction mode. It requires a positive running position within the recorded size. A new check, cancellation, pause or resume supersedes the pending request.

**Check running. Plus could not initialize tracking.** means the check started but Plus could not save all tracking information or activate monitoring. The exit status is 0. Leave the check running, inspect Main and the plugin log, and verify tracking on the next monitor pass.

**Native check command failed** means Plus could not send the request or the native command returned a failure. **Check start unconfirmed** means Plus could not verify a matching running check. Both return exit status 1. Inspect Main and run `parity.check.plus status` before deciding whether to retry. An unconfirmed operation may still be starting. Debug logging gives the failed condition.

| Exit status | Meaning |
| --- | --- |
| `0` | Successful command. For native transitions, Plus observed the requested state. |
| `1` | The request was blocked, invalid, failed, or could not be verified. |
| `2` | Unknown command. |
| `3` | The native wrapper accepted the Assistant start and Plus is awaiting confirmation. Check the Assistant page for the result. |
