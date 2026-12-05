"""Clock-controlled tests of the actual schedule functions."""
import json
from datetime import datetime
import subprocess
import unittest
from build_package import ROOT, PLUGIN


class Schedule(unittest.TestCase):
    def evaluate(self, cases):
        harness=json.dumps((ROOT/'scripts/php_functions.php').as_posix())
        source=json.dumps((ROOT/'source/usr/local/emhttp/plugins'/PLUGIN/f'{PLUGIN}.php').as_posix())
        schedule=json.dumps((ROOT/'source/usr/local/emhttp/plugins'/PLUGIN/f'{PLUGIN}.schedule.php').as_posix())
        helpers=json.dumps((ROOT/'source/usr/local/emhttp/plugins'/PLUGIN/f'{PLUGIN}.helpers.php').as_posix())
        code='namespace ScheduleFixture; require '+harness+';'
        code+='''
        function date($format){return \\date($format,$GLOBALS['timestamp']);}
        function time(){return $GLOBALS['timestamp'];}
        function isRunInIncrements($action){return true;}
        function parityTuningPlusLoggerTesting($message){}
        function is_file($path){return $GLOBALS['marker'];}
        define('PARITY_TUNING_PLUS_INCREMENT_FILE','marker');
        define('PARITY_TUNING_PLUS_RESTART_FILE','restart');
        $parityTuningPlusAction='check P';$parityTuningPlusActive=true;
        '''
        code+='eval("namespace ScheduleFixture;".\\pctFixtureFunctions('+source+',["isActivePeriod"]));'
        code+='eval("namespace ScheduleFixture;".\\pctFixtureFunctions('+schedule+',["pctScheduleWindowOpen","pctScheduleEdges"]));'
        code+='eval("namespace ScheduleFixture;".\\pctFixtureFunctions('+helpers+',["pctCronExpression"]));'
        code+='''$output=[];foreach(json_decode(stream_get_contents(STDIN),true) as $case){
          $timestamp=strtotime($case['time']);$marker=$case['marker']??false;
          $parityTuningPlusCfg=$case['cfg'];$output[]=(bool)isActivePeriod();
        }echo json_encode($output);'''
        result=subprocess.run(['php','-r',code],input=json.dumps(cases),text=True,capture_output=True)
        self.assertEqual((result.returncode,result.stderr),(0,''),result.stdout+result.stderr)
        return json.loads(result.stdout)

    def test_weekly_window_and_overnight_resume_boundary(self):
        cfg={'parityTuningPlusFrequency':'2','parityTuningPlusResumeDay':'0','parityTuningPlusResumeHour':'22','parityTuningPlusResumeMinute':'0','parityTuningPlusPauseDay':'1','parityTuningPlusPauseHour':'2','parityTuningPlusPauseMinute':'0'}
        cases=[{'time':time,'cfg':cfg} for time in ['2026-11-01 22:00','2026-11-01 23:00','2026-11-02 01:00','2026-11-02 02:00','2026-11-03 23:00']]
        self.assertEqual(self.evaluate(cases),[True,True,True,False,False])

    def test_preview_expands_custom_weekdays_ranges_and_sunday_alias(self):
        root = ROOT/'source/usr/local/emhttp/plugins'/PLUGIN
        script = (
            'require ' + json.dumps((ROOT/'scripts/php_functions.php').as_posix()) + ';'
            + 'eval(pctFixtureFunctions(' + json.dumps((root/f'{PLUGIN}.helpers.php').as_posix())
            + ',["pctCronExpression"]));'
            + 'require ' + json.dumps((root/f'{PLUGIN}.schedule.php').as_posix()) + ';'
            + '''$config=['parityTuningPlusScheduled'=>'1','parityTuningPlusFrequency'=>'1',
              'parityTuningPlusResumeCustom'=>'15,45 1-3/2 * dec 7',
              'parityTuningPlusPauseCustom'=>'30 1-3/2 * dec sun'];
              $now=new DateTimeImmutable("2026-12-05 22:00:00",new DateTimeZone("America/New_York"));
              $preview=pctSchedulePreview($config,false,$now);
              echo json_encode([$preview,pctSchedulePreview($config,true,$now)]);'''
        )
        result = subprocess.run(['php','-r',script], capture_output=True, text=True)
        self.assertEqual((result.returncode, result.stderr), (0, ''), result.stdout + result.stderr)
        preview, native = json.loads(result.stdout)
        self.assertEqual(preview['types'], ['Scheduled'])
        self.assertEqual([event['edge'] for event in preview['events'][:4]], ['resume', 'pause', 'resume', 'resume'])
        self.assertEqual(preview['events'][0]['time'], int(datetime.fromisoformat('2026-12-06T01:15:00-05:00').timestamp()))
        self.assertEqual((native['state'], native['events']), ('native', []))
