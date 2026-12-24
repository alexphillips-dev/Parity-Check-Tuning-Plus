#!/usr/bin/env python3
"""Find unreachable owned PHP functions and unreferenced page/view JavaScript functions.

Native parser compatibility entry points are explicit external roots. Tokenization
does not execute Unraid code. This structural check complements behavioral tests;
it is not a proof about every possible dynamic host interaction or code branch.
"""
import argparse
import collections
import json
from pathlib import Path
import re
import subprocess

ROOT = Path(__file__).resolve().parents[1]
PLUGIN = ROOT/'source/usr/local/emhttp/plugins/parity.check.tuning.plus'
HOST_PARSER_API = {'_', 'parse_lang_file', 'parse_help_file', 'parse_text', 'parse_file', 'parse_plugin'}


def runtime_graph(plugin):
    output = subprocess.check_output(['php','-d','short_open_tag=1',str(ROOT/'scripts/runtime_references.php'),str(plugin)])
    return json.loads(output)


def php_references(plugin, graph=None):
    graph = graph or runtime_graph(plugin)
    reachable = set(graph['roots'])
    reachable.update(name for name, definition in graph['definitions'].items()
                     if definition['file'] == 'Legacy.php' and definition['name'] in HOST_PARSER_API)
    pending = list(reachable)
    while pending:
        for callee in graph['edges'].get(pending.pop(), []):
            if callee not in reachable:
                reachable.add(callee)
                pending.append(callee)
    return [definition for name, definition in graph['definitions'].items() if name not in reachable]


def without_js_comments(source):
    # Preserve strings and handler attributes while discarding actual comments.
    result = []; index = 0; quote = None
    source = re.sub(r'<!--.*?-->', lambda match: '\n' * match[0].count('\n'), source, flags=re.S)
    while index < len(source):
        char = source[index]
        if quote:
            result.append(char)
            if char == '\\' and index+1 < len(source):
                index += 1; result.append(source[index])
            elif char == quote: quote = None
        elif char in {'"', "'", '`'}:
            quote = char; result.append(char)
        elif source.startswith('//', index):
            index = source.find('\n', index)
            if index < 0: break
            result.append('\n')
        elif source.startswith('/*', index):
            end = source.find('*/', index+2)
            finish = len(source) if end < 0 else end+2
            result.append('\n' * source[index:finish].count('\n') or ' ')
            index = finish; continue
        else: result.append(char)
        index += 1
    return ''.join(result)


def javascript_references(plugin, graph=None):
    # The page can call helpers defined in included PHP views, and vice versa.
    # Include event attributes and named callbacks alongside script bodies.
    return javascript_issues((graph or runtime_graph(plugin))['views'])


def javascript_issues(views):
    definitions = []
    references = collections.Counter()
    for name, view in views.items():
        source = without_js_comments(view)
        for match in re.finditer(r'\bfunction\s+(\w+)\s*\(', source):
            definitions.append({'file':name,'name':match[1],'line':source[:match.start()].count('\n')+1})
        references.update(re.findall(r'\b\w+\b', re.sub(r'\bfunction\s+\w+\s*\(', '(', source)))
    return [item for item in definitions if not references[item['name']]]


def check(plugin=PLUGIN):
    graph = runtime_graph(plugin)
    issues = php_references(plugin, graph) + javascript_references(plugin, graph)
    for issue in issues:
        print(f"Unreferenced runtime function: {issue['file']}:{issue['line']} {issue['name']}")
    if issues: raise SystemExit(1)
    print('PASS: owned PHP functions reachable from entry points/callbacks; page and view JavaScript functions referenced; native parser API retained.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--plugin', type=Path, default=PLUGIN)
    check(parser.parse_args().plugin)
