# Compatibility and limitations

> Stable release: **2026.12.22.02** · Stable channel: **main** · Development channel: **dev** · Development release: **2026.12.23.16**

## Declared platform

The manifest declares Unraid `6.9.2` or later and supports current/legacy history hook locations. Source support does not establish acceptance on every Unraid version, controller, disk, theme, or plugin combination.

## Current evidence

Local source, synthetic filesystem/runtime, browser, catalog, package-integrity, and Windows/Linux reproducibility checks are available. Official parser fixtures include source blob identifiers.

Stable 2026.12.22.02 uses the reviewed 2026.12.22.01 runtime source. Live qualification of Unraid package operations, array transitions, reboots, mover and backup activity, disk temperatures, and shutdown remains separate from fixture results. The November 4, 2026 owner-reported host checks applied to an earlier runtime. See the [validation record](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/blob/main/docs/VALIDATION.md) for release-specific results.

## Inherited areas needing focused qualification

- Restart attempts after array stop/start, shutdown, or reboot.
- Complex cron and active-window boundary behavior.
- DST/time-zone transitions.
- Native notification/lifecycle timing.
- Additional mover/backup variants and hook combinations.
- Spun-down disk temperature assumptions.

## Assistant timing

The assistant is a diagnostic workflow and stops through periodic monitoring rather than an exact endpoint interrupt. It does not replace a complete parity check after the underlying problem is addressed.

## Retired surfaces

The unfinished Docker/container controls, unimplemented CLI history command, inert button-refresh page, and nine event dispatchers without operational handlers were removed in `2026.11.04.01`. Existing retired preference values are preserved by a normal update but ignored. Native history dialogs and parser compatibility remain because they have active callers or host entry points. See [release notes](Release-Notes) and [architecture](Architecture).

## Localization

All 42 catalogs are bundled and checked, with three aliases. Machine-authored wording has not received native-speaker review. Coverage/browser success and wording quality are distinct.

## Channels

Stable version 2026.12.22.02 is published on `main`. Development updates publish on `dev`. The installed manifest selects the channel for both future updates and package downloads. See [installation and channel switching](Installation-and-Migration).

## Original-plugin comparison

The [original-plugin review](https://github.com/alexphillips-dev/Parity-Check-Tuning-Plus/blob/main/docs/UPSTREAM-COMPATIBILITY.md) compares the pinned 2026.04.24 distribution with current source. It documents retained behavior, independent configuration/migration, intentional bug fixes, and synthetic comparison limits. Version-branch fixtures do not establish installation on every physical Unraid release.
