"""Negative control for original/current behavioral comparison without a download."""
import contextlib
import io
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

import check_upstream_compatibility as compatibility


class UpstreamComparison(unittest.TestCase):
    def test_detects_changed_setting_binding_without_running_cli_entry_points(self):
        source = (compatibility.CURRENT/f'{compatibility.PLUGIN}.php').read_text()
        with tempfile.TemporaryDirectory(prefix='pct-compare-control-') as temp:
            root = Path(temp)
            old = root/'original'
            current = root/'current'
            old.mkdir()
            current.mkdir()
            # A top-level exception proves that the extractor executes functions only.
            original = '''<?php
throw new Exception("CLI entry point executed");
function configuredAction() { return (bool)isRunInIncrements($GLOBALS['parityTuningAction']); }
function isRunInIncrements($action) {
    global $parityTuningCfg;
    $type = strtok($action, ' ');
    $key = ['check' => ucfirst(strtolower(operationTriggerType())), 'recon' => 'Recon', 'clear' => 'Clear'][$type] ?? '';
    return (int)(($parityTuningCfg['parityTuning'.$key] ?? '0') === '1');
}
'''
            (old/f'{compatibility.ORIGINAL}.php').write_text(original)
            candidate = current/f'{compatibility.PLUGIN}.php'
            candidate.write_text(source)
            schedule_path = current/f'{compatibility.PLUGIN}.schedule.php'
            schedule = (compatibility.CURRENT/schedule_path.name).read_text()
            schedule_path.write_text(schedule)
            with patch.object(compatibility,'CURRENT',current), contextlib.redirect_stdout(io.StringIO()):
                compatibility.check_policies(old)
                needle = "'MANUAL' => 'Manual'"
                self.assertEqual(schedule.count(needle),1)
                schedule_path.write_text(schedule.replace(needle,"'MANUAL' => 'Scheduled'"))
                with self.assertRaises(AssertionError):
                    compatibility.check_policies(old)
