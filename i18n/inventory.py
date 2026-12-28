#!/usr/bin/env python3
"""AiELN i18n string inventory (I18N_PLAN.md backlog item 1).

Scans the maintained source (custom modules, patched contrib modules, the
subtheme) and writes inventory.csv: one row per source line that holds
CJK text, with the file, line, file type, whether the line already passes the
text through a translation API, and the text. Re-run after each refactor.
"""
import csv, os, re, sys
from collections import Counter

ROOT = os.path.join(os.path.dirname(__file__), '..', 'migration-package', 'drupal11-site', 'web')
SCAN = [
    'modules/custom',
    'modules/contrib/ai/modules/ai_chatbot',
    'modules/contrib/ai_vdb_provider_mysql',
    'themes/contrib/solo/solo_subtheme',
]
EXT = {'.php': 'php', '.module': 'php', '.install': 'php', '.inc': 'php', '.theme': 'php',
       '.twig': 'twig', '.js': 'js', '.yml': 'yml'}
SKIP_DIR = re.compile(r'/(tests?|vendor|node_modules|dist|build|libraries)(/|$)')
SKIP_FILE = re.compile(r'\.min\.js$|\.bundle\.js$')
CJK = re.compile(r'[぀-ヿ㐀-䶿一-鿿豈-﫿＀-￯]')
WRAPPED = {
    'php': re.compile(r'(\$this->t\(|\bt\(|new TranslatableMarkup\(|->translate\(|formatPlural\()'),
    'js': re.compile(r'Drupal\.(t|formatPlural)\('),
    'twig': re.compile(r'(\|\s*t\b|\{%\s*trans|\|\s*trans\b)'),
    'yml': re.compile(r'^\s*(title|description|label|name):'),
}
COMMENT = {
    'php': re.compile(r'^\s*(//|\*|/\*|#)'),
    'js': re.compile(r'^\s*(//|\*|/\*)'),
    'twig': re.compile(r'^\s*\{#'),
    'yml': re.compile(r'^\s*#'),
}

rows = []
for base in SCAN:
    top = os.path.join(ROOT, base)
    for dirpath, _, files in os.walk(top):
        rel_dir = os.path.relpath(dirpath, ROOT)
        if SKIP_DIR.search('/' + rel_dir):
            continue
        for fn in files:
            ext = os.path.splitext(fn)[1]
            if ext not in EXT or SKIP_FILE.search(fn):
                continue
            kind = EXT[ext]
            path = os.path.join(dirpath, fn)
            rel = os.path.relpath(path, ROOT)
            try:
                lines = open(path, encoding='utf-8').read().splitlines()
            except UnicodeDecodeError:
                continue
            for i, line in enumerate(lines, 1):
                if not CJK.search(line):
                    continue
                if COMMENT[kind].search(line):
                    status = 'comment'
                elif WRAPPED[kind].search(line):
                    status = 'wrapped-cjk-source'
                else:
                    status = 'hardcoded'
                module = rel.split('/')[2] if rel.startswith('modules/') else 'solo_subtheme'
                if rel.startswith('modules/contrib/ai/'):
                    module = 'ai_chatbot'
                rows.append([module, rel, i, kind, status, line.strip()[:200]])

out = os.path.join(os.path.dirname(__file__), 'inventory.csv')
with open(out, 'w', newline='', encoding='utf-8') as f:
    w = csv.writer(f)
    w.writerow(['module', 'file', 'line', 'type', 'status', 'text'])
    w.writerows(rows)

print(f'{len(rows)} CJK lines in {len({r[1] for r in rows})} files -> {out}')
by_status = Counter(r[4] for r in rows)
print('by status:', dict(by_status))
print('hardcoded by module (P0 = user-facing, non-comment):')
for m, c in Counter(r[0] for r in rows if r[4] == 'hardcoded').most_common():
    print(f'  {c:5d}  {m}')
print('top files (hardcoded):')
for fpath, c in Counter(r[1] for r in rows if r[4] == 'hardcoded').most_common(12):
    print(f'  {c:5d}  {fpath}')
