# Parity Check Tuning Plus

> Stable release: **2026.12.22.02** · Stable channel: **main** · Development channel: **dev** · Development release: **2026.12.23.18** · Maintainer: **alexphillips-dev**

Parity Check Tuning Plus manages the execution of long-running Unraid array operations. It can apply scheduled increments, coordinate pauses around mover/backup activity, monitor temperature conditions, and extend operation history. The assistant can investigate a selected range after parity-error sectors have been identified.

Support and troubleshooting: [Unraid forum thread](https://forums.unraid.net/topic/201158-plugin-parity-check-tuning-plus/). Structured bugs and feature requests: [GitHub Issues](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/issues).

Development build [2026.12.23.18](Release-Notes#2026122318-development) adds the [array sector map](Parity-Assistant#explore-the-array-sector-map). Inspect logged sectors, prepare a range and follow progress. Completed reports include a static map when the saved data supports it.

Development build [2026.12.23.17](Release-Notes#2026122317-development) adds [Assistant](Parity-Assistant) range suggestions, plain-language times and a comparison of requested size, possible total data scanned and extra work.

Development build [2026.12.23.16](Release-Notes#2026122316-development) adds capacity units and presets to the [Assistant](Parity-Assistant). Review the individual checks behind the speed estimate and see how far the operation might run past your target.

Development build [2026.12.23.15](Release-Notes#2026122315-development) makes the [Assistant](Parity-Assistant) follow Black, White, Gray and Azure. The preview labels both scales and explains the History behind the estimated time.

Development build [2026.12.23.14](Release-Notes#2026122314-development) adds range previews, searchable sector records, live status, saved results and optional email reports to the [Assistant](Parity-Assistant).

Development build [2026.12.23.13](Release-Notes#2026122313-development) protects partial checks, honors cooling requirements after backup or mover activity, and improves restart and completion reporting.

Development build [2026.12.23.12](Release-Notes#2026122312-development) opens [email and PDF previews](Background-Tasks-and-Notifications#email-reports-on-dev) in a popup with page controls, zoom and a PDF download.

Development build [2026.12.23.07](Release-Notes#2026122307-development) protects Assistant ranges after native resumes, checks errors before completion shutdown and improves [schedules](Scheduling) and reports.

Development build [2026.12.23.06](Release-Notes#2026122306-development) protects scheduled pauses during email delivery and improves restart checks, Assistant stopping, [History](Parity-History) and schedule previews.

The [latest stable release](Release-Notes#2026122202-stable) brings early records into [Parity History](Parity-History), remembers page size and improves detection of scheduled checks.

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

Stable installations follow `main` and development installations follow `dev`. Read the [full release notes](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/blob/main/docs/releases/2026.12.22.02.md) for the changes since the previous stable version.

The [release validation record](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/blob/main/docs/VALIDATION.md) records fixture, browser, package, and live-host evidence by version.

The `2026.11.04.01` [runtime cleanup](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/blob/main/docs/CLEANUP-2026.11.04.md) removes unimplemented controls and unused integration files while retaining native compatibility, operational lifecycle hooks, and language-neutral progress/history fields. See [release notes](Release-Notes) for upgrade behavior and retired preferences.

The [original-plugin compatibility review](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/blob/main/docs/UPSTREAM-COMPATIBILITY.md) records the checked baseline, compatibility evidence, Settings reset fix, and live acceptance boundary.
