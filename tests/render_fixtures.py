#!/usr/bin/env python3
from pathlib import Path
import json
import os
import shutil
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0,str(ROOT/'scripts'))
from test_runtime import Runtime
from check_runtime_references import javascript_issues

output=ROOT/'build/ui-cases'
output.mkdir(parents=True,exist_ok=True)
fixture=Runtime('test_cli_name_catalog_and_log_brand')
fixture.setUp()
try:
    host=fixture.root/'usr/local/emhttp'
    for source in (ROOT/'tests/fixtures/unraid').glob('*.php'):
        shutil.copyfile(source,host/'webGui/include'/source.name)
    for code in ['en_US']:
        fixture.write(host/f'languages/{code}/helptext.txt','')
    shutil.copytree(ROOT/'source/usr/local/emhttp/languages',host/'languages',dirs_exist_ok=True)
    (host/'webGui/javascript').mkdir(parents=True)
    helpers=host/'webGui/include/Helpers.php'
    text=helpers.read_text().replace("$root = getenv('PCT_PLUS_FIXTURE');", "$root = getenv('PCT_PLUS_FIXTURE');\n    if ($plugin === 'dynamix') return ['display'=>['locale'=>$_SESSION['locale']??'', 'unit'=>'C']];")
    text += r'''
function mk_option($selected,$value,$label){return '<option value="'.htmlspecialchars((string)$value,ENT_QUOTES).'"'.((string)$selected===(string)$value?' selected':'').'>'.htmlspecialchars((string)$label,ENT_QUOTES).'</option>';}
// The weekday selectors call this native host helper directly.
function mk_option_check($selected,$value,$label){return mk_option($selected,$value,$label);}
function autov($path){echo htmlspecialchars($path,ENT_QUOTES);}
function _var($values,$key,$default=''){return $values[$key]??$default;}
function my_explode($separator,$text,$limit){return array_pad(explode($separator,trim($text)),$limit,'');}
function my_scale($value,&$unit,$precision){$unit='B';return (string)round($value,max(0,$precision));}
'''
    helpers.write_text(text)
    var=fixture.root/'var/local/emhttp/var.ini'
    var.write_text(var.read_text().replace('mdState="STOPPED"','mdState="STARTED"'))
    # Existing installations retain their saved 100-sector selection on upgrade.
    with fixture.cfg.open('a') as settings:
        settings.write('parityProblemPlusEndSector="100"\n')
    # Make optional setting groups available to the layout matrix without a live daemon.
    fixture.write(fixture.root/'boot/config/plugins/appdata.backup.plg','fixture')
    fixture.write(fixture.root/'var/log/syslog','Nov 3 kernel: md: recovery thread: P incorrect, sector=432 <script>bad()</script>\n')
    fixture.write(fixture.config/f'{fixture.plugin.name}.partial-result',json.dumps({
        'startSector':8,'endSector':100,'lastSector':104,'correct':False,'stopConfirmed':True,
        'outcome':'finished','errors':0}))
    annotated = '2026 Nov 03 10:00:00|3600|1000000|0|0|check P|1000|7200|2|Scheduled Non-Correcting Parity-Check'
    fixture.write(fixture.config/f'{fixture.plugin.name}.history.overlay',json.dumps({
        'fixture':{'finish':1793700000,'action':'check P','row':annotated,'unraidVersions':['7.2.0','7.3.0'],'waits':{'mover':30,'backup':120}}}))
    fixture.write(fixture.root/'boot/config/parity-checks.log',
                  '2016 Jul 12 03:15:00|14400|72.5 MB/s|0\n'
                  'invalid|fixture\n'
                  '2026 Nov 03 12:00:00|3600|1000000|0|0|check|1000|7200|2|Scheduled Read-Check\n'
                  '2026 Nov 03 14:00:00|3600|1000000|0|2|check P|1000|7200|2|Scheduled Non-Correcting Parity-Check\n'
                  '2026 Nov 03 16:00:00|3600|1000000|-4|0|check P|1000|7200|2|Scheduled Non-Correcting Parity-Check\n')
    metadata=json.loads((fixture.plugin/'locales/locales.json').read_text(encoding='utf-8'))
    cases=[]
    routes=[('settings','Parity.check.tuning.plus.page','/Settings/Scheduler'),
            ('plugins','Parity.check.tuning.plus.page','/Plugins/Parity.check.tuning.plus'),
            ('assistant','Parity.check.tuning.plus.problems.page','/Tools/Parity.check.tuning.plus.problems'),
            ('popup','parity.check.tuning.plus.entries.php','/plugins/parity.check.tuning.plus/parity.check.tuning.plus.entries.php'),
            ('history','parity.check.tuning.plus.history.php','/Main')]
    for code in [*metadata['locales'],*metadata['aliases']]:
        canonical=metadata['aliases'].get(code,code)
        catalog=json.loads((fixture.plugin/'locales'/f'{canonical}.json').read_text(encoding='utf-8'))
        for kind,page,uri in routes:
            result=subprocess.run(['php','-d','short_open_tag=1',str(ROOT/'tests/render_page.php'),code,page,uri],
                                  env=dict(os.environ,PCT_PLUS_FIXTURE=str(fixture.root)),capture_output=True,text=True,encoding='utf-8')
            if result.returncode or result.stderr:raise RuntimeError(f'{code}/{kind}: {result.stdout}\n{result.stderr}')
            name=f'{code}-{kind}.html'
            (output/name).write_text(result.stdout,encoding='utf-8',newline='\n')
            cases.append({'locale':code,'canonical':canonical,'kind':kind,'file':name,
                          'rtl':metadata['locales'][canonical]['rtl'],
                          'expected':{key:catalog[key] for key in ['Start partial check','Done','Do you really want Debug logging mode?','Increment frequency','Method used to specify start and stop points','sector','percent','Action','Scheduled','Non-Correcting','Read-Check',
                                                                  'Parity Operation History','min','Apply','Resume','Yes','No','Start correcting check']}})
    # A separate multi-result Assistant page keeps the original legacy fixture intact.
    history=fixture.config/f'{fixture.plugin.name}.partial-result'
    legacy=history.read_bytes()
    common=dict(startSector=8,endSector=100,lastSector=104,correct=False,stopConfirmed=True,
                outcome='finished',errors=0,size=1000,monitor=1,sectors=[16,24],version='7.2.0',
                startedAt=1793700000,completedAt=1793700100,duration=100,requestedStart=9)
    sample=dict(common,id='a'*32,archive=[
        dict(common,id='b'*32,errors=3,startedAt=1793699000,completedAt=1793699200,duration=200),
        dict(common,id='c'*32,errors=5,size=2000,startedAt=1793698000,completedAt=1793698100,duration=100)])
    history.write_text(json.dumps(sample))
    def render_assistant(name):
        result=subprocess.run(['php','-d','short_open_tag=1',str(ROOT/'tests/render_page.php'),'en_US',
                               'Parity.check.tuning.plus.problems.page','/Tools/Parity.check.tuning.plus.problems'],
                              env=dict(os.environ,PCT_PLUS_FIXTURE=str(fixture.root)),capture_output=True,text=True,encoding='utf-8')
        if result.returncode or result.stderr:raise RuntimeError(result.stdout+result.stderr)
        (output/name).write_text(result.stdout,encoding='utf-8',newline='\n')
    render_assistant('en_US-assistant-history.html')
    history.write_bytes(legacy)
    # A small selection on a multi-terabyte array with a native seven-field row.
    log=fixture.root/'boot/config/parity-checks.log'
    saved_var,saved_log=var.read_bytes(),log.read_bytes()
    var.write_text(var.read_text().replace('mdResyncSize="1000"','mdResyncSize="9766350000"'))
    log.write_text('2024 Sep 02 10:00:00|60000|166.7 MB/s|0|0|check P|9766350000\n'
                   '2024 Oct 02 10:00:00|74355|134.5 MB/s|0|0|check P|9766350000\n'
                   '2024 Nov 02 10:00:00|80000|125 MB/s|0|0|check P|9766350000\n')
    render_assistant('en_US-assistant-native.html')
    log.write_text('')
    render_assistant('en_US-assistant-no-rate.html')
    log.write_text('2024 Nov 02 10:00:00|40000|250 MB/s|0|0|check P|9766350000\n')
    saved_cfg = fixture.cfg.read_bytes()
    with fixture.cfg.open('a') as settings:
        settings.write('parityProblemPlusEndSector="200"\n')
    render_assistant('en_US-assistant-custom.html')
    fixture.cfg.write_bytes(saved_cfg)
    var.write_bytes(saved_var)
    log.write_bytes(saved_log)
    # Render saved integration preferences while the corresponding controls are unavailable.
    fixture.cfg.write_text('parityTuningPlusResumeMinute="17"\nparityTuningPlusBackup="1"\n'
                           'parityTuningPlusRecon="1"\nparityTuningPlusClear="1"\n'
                           'parityTuningPlusScheduled="1"\nparityTuningPlusHeatShutdown="1"\n')
    (fixture.root/'boot/config/plugins/appdata.backup.plg').unlink()
    disks = fixture.root/'var/local/emhttp/disks.ini'
    saved_disks = disks.read_bytes()
    for cumulative in (0,1):
        if cumulative:
            fixture.write(fixture.root/'var/run'/f'{fixture.plugin.name}.settings-failed','1\n')
        disks.write_bytes(saved_disks if cumulative else b'[parity]\nstatus="DISK_NP_DSBL"\n')
        fixture.write(fixture.root/'boot/config/plugins/dynamix/dynamix.cfg',f'[parity]\ncumulative="{cumulative}"\n')
        result=subprocess.run(['php','-d','short_open_tag=1',str(ROOT/'tests/render_page.php'),'en_US',
                               'Parity.check.tuning.plus.page','/Settings/Scheduler'],
                              env=dict(os.environ,PCT_PLUS_FIXTURE=str(fixture.root)),capture_output=True,text=True,encoding='utf-8')
        if result.returncode or result.stderr:raise RuntimeError(result.stdout+result.stderr)
        name=f'en_US-preferences-{cumulative}.html'
        (output/name).write_text(result.stdout,encoding='utf-8',newline='\n')
        cases.append({'locale':'en_US','kind':'preferences','file':name,'cumulative':bool(cumulative)})
    var.write_text(var.read_text().replace('mdState="STARTED"', 'mdState="STOPPED"'))
    result=subprocess.run(['php','-d','short_open_tag=1',str(ROOT/'tests/render_page.php'),'en_US',
                           'Parity.check.tuning.plus.problems.page','/Tools/Parity.check.tuning.plus.problems'],
                          env=dict(os.environ,PCT_PLUS_FIXTURE=str(fixture.root)),capture_output=True,text=True,encoding='utf-8')
    if result.returncode or result.stderr:raise RuntimeError(result.stdout+result.stderr)
    name='en_US-assistant-stopped.html'
    (output/name).write_text(result.stdout,encoding='utf-8',newline='\n')
    cases.append({'locale':'en_US','kind':'assistant-stopped','file':name})
    # Check real assembled pages as well as the static view inventory. All
    # locales share these handlers. Include the stopped and saved-state cases.
    for path in output.glob('en_US-*.html'):
        errors = javascript_issues({path.name: path.read_text(encoding='utf-8')})
        if errors:
            raise AssertionError(f'Unused browser functions in {path.name}: {errors}')
    (output/'cases.json').write_text(json.dumps(cases,ensure_ascii=False,indent=2),encoding='utf-8',newline='\n')
    print(f'Rendered {len(cases)} pages using official Unraid parsers, including native locale aliases.')
finally:
    fixture.doCleanups()
