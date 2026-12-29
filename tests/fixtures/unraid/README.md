# Official Unraid parser, layout, and monitor fixtures

These files are retained verbatim from the official `unraid/webgui` repository for synthetic host parsing tests. `sources.json` records each source URL and Git blob identifier. Original copyright and license notices remain in the files, including the Markdown library's notices.

The tests use these parsers to exercise Unraid's translation-before-evaluation order and native Markdown form rendering. `default-base.css` exercises the host's responsive definition-list grid in the Settings layout checks. The verbatim `monitor` supplies its parity-notification section to isolated completion tests with captured delivery. They do not constitute a full Unraid host installation.

The SMTP regression runs the POST validation block from Unraid 7.4.1's `local_prepend.php` before dispatching the real handler. The harness supplies an isolated state file and replaces host logging. The original fixture stays byte-identical.

The installation tests invoke Unraid 7.4.1's `StartCommand.php` with a fixed `parity_history` request against a temporary plugin tree. Native include files and configuration are simulated.

The runtime tests redirect the boot paths in a temporary copy of Unraid 7.4.1's CustomMerge.php. The temperature tests compare Plus with a native merge performed after reading the disk and array state, including a second read in the same process.
