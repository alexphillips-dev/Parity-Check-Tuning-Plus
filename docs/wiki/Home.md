# Parity Check Tuning Plus

> Stable release: **2026.12.23.21** · Stable channel: **main** · Development channel: **dev** · Development release: **2026.12.29.01** · Maintainer: **alexphillips-dev**

Parity Check Tuning Plus manages the execution of long-running Unraid array operations. It can apply scheduled increments, coordinate pauses around mover/backup activity, monitor temperature conditions, and extend operation history. The assistant can investigate a selected range after parity-error sectors have been identified.

Support and troubleshooting: [Unraid forum thread](https://forums.unraid.net/topic/201158-plugin-parity-check-tuning-plus/). Structured bugs and feature requests: [GitHub Issues](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/issues).

The [latest stable release](Release-Notes#2026122321-stable) adds [History filters by size and Unraid version](Parity-History), optional [email and PDF reports](Background-Tasks-and-Notifications#email-reports) and an [interactive sector map](Parity-Assistant). It also improves check startup, scheduling, restart recovery and shutdown safeguards.

[Development build 2026.12.29.01](Release-Notes#2026122901-development) corrects Scheduler saves and per-disk temperature limits on hosts with custom SMART settings.

## Start here

1. [Installation and migration](Installation-and-Migration): install the stable channel and understand the independent namespace.
2. [Getting started](Getting-Started): review defaults before relying on schedules.
3. [Scheduling](Scheduling): connect Unraid's start schedule with the plugin's execution windows.
4. [Settings reference](Settings-Reference): every raw default and its purpose.
5. [Compatibility and limitations](Compatibility-and-Limitations): distinguish implemented code from live-host acceptance.

## User guides

- [Background tasks and notifications](Background-Tasks-and-Notifications)
- [Temperature management](Temperature-Management)
- [Parity assistant](Parity-Assistant)
- [Parity history](Parity-History)
- [CLI reference](CLI-Reference)
- [Languages and accessibility](Languages-and-Accessibility)
- [Troubleshooting](Troubleshooting)
- [Diagnostics and support](Diagnostics-and-Support)

## Maintenance and development

- [Configuration and state](Configuration-and-State)
- [Installation hooks and removal](Installation-Hooks-and-Removal)
- [Architecture](Architecture)
- [Development and testing](Development-and-Testing)
- [Packaging and publishing](Packaging-and-Publishing)
- [Issue remediation](Issue-Remediation)
- [Release notes](Release-Notes)
- [FAQ](FAQ)

Stable installations follow `main` and development installations follow `dev`. Read the [full release notes](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/blob/main/docs/releases/2026.12.23.21.md) for the changes since the previous stable version.

The [release validation record](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/blob/main/docs/VALIDATION.md) records fixture, browser, package, and live-host evidence by version.

The `2026.11.04.01` [runtime cleanup](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/blob/main/docs/CLEANUP-2026.11.04.md) removes unimplemented controls and unused integration files while retaining native compatibility, operational lifecycle hooks, and language-neutral progress/history fields. See [release notes](Release-Notes) for upgrade behavior and retired preferences.

The [original-plugin compatibility review](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/blob/main/docs/UPSTREAM-COMPATIBILITY.md) records the checked baseline, compatibility evidence, Settings reset fix, and live acceptance boundary.
