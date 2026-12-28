#!/usr/bin/env python3
"""AiELN i18n refactor helper (I18N_PLAN.md phase 1).

  extract FILE...          List translatable calls whose source text contains
                           CJK, as JSON: [{"zh": ..., "en": "", "ja": ""}]
  apply MAP.json FILE... [--po MODULE_DIR]
                           Replace each "zh" source literal (inside t() /
                           $this->t() / new TranslatableMarkup() / Drupal.t() /
                           Drupal.formatPlural()) with its "en" text, and merge
                           zh-hant / ja entries into the module's PO files
                           (<module>/translations/<module>.<lang>.po).
  check MAP.json           Placeholder consistency check (@x %x :x {x}).

English becomes the canonical msgid (I18N_PLAN.md 3.1); the old Chinese text is
kept as the zh-hant translation, so zh-hant users see exactly what they saw.
Japanese entries are machine drafts and must be reviewed by a native speaker.
"""
import json
import os
import re
import sys

CJK = re.compile(r'[\u3040-\u30ff\u3400-\u4dbf\u4e00-\u9fff\uf900-\ufaff\uff00-\uffef]')
# A translatable call followed by a quoted literal. Group 1 = call, 2 = quote, 3 = body.
CALL = re.compile(
    r"""((?:\$this->t|(?<![\w>$])t|new\s+TranslatableMarkup|Drupal\.t|Drupal\.formatPlural)\s*\(\s*)"""
    r"""(['"])((?:\\.|(?!\2).)*)\2""",
    re.S,
)
# Twig: {{ 'text'|t }} or {{ "text"|t }}. Group 1 = quote, 2 = body.
TWIG = re.compile(r"""(['"])((?:\\.|(?!\1).)*)\1(\s*\|\s*t\b)""")
PLACEHOLDER = re.compile(r'[@%:][A-Za-z_][\w-]*|\{[\w-]+\}')


def unescape(body, quote):
    return body.replace('\\' + quote, quote).replace('\\\\', '\\')


def escape(text, quote):
    return text.replace('\\', '\\\\').replace(quote, '\\' + quote)


def module_of(path):
    parts = os.path.abspath(path).split(os.sep)
    for marker in ('custom', 'modules', 'themes'):
        pass
    # .../modules/custom/<module>/... or .../modules/contrib/ai/modules/<module>/...
    # or .../themes/contrib/solo/<theme>/...
    for i in range(len(parts) - 1, 0, -1):
        d = os.sep.join(parts[:i])
        name = parts[i - 1]
        if os.path.isfile(os.path.join(d, name + '.info.yml')):
            return name, d
    raise SystemExit(f'No module found for {path}')


def extract(files):
    seen, out = set(), []
    for f in files:
        src = open(f, encoding='utf-8').read()
        found = [unescape(m.group(3), m.group(2)) for m in CALL.finditer(src)]
        if f.endswith('.twig'):
            found += [unescape(m.group(2), m.group(1)) for m in TWIG.finditer(src)]
        for text in found:
            if CJK.search(text) and text not in seen:
                seen.add(text)
                out.append({'zh': text, 'en': '', 'ja': ''})
    json.dump(out, sys.stdout, ensure_ascii=False, indent=1)
    print()


def check(entries):
    bad = 0
    for e in entries:
        z = sorted(PLACEHOLDER.findall(e['zh']))
        for lang in ('en', 'ja'):
            if not e.get(lang):
                print(f'MISSING {lang}: {e["zh"][:60]}')
                bad += 1
            elif sorted(PLACEHOLDER.findall(e[lang])) != z:
                print(f'PLACEHOLDER {lang}: {e["zh"][:50]} -> {e[lang][:50]}')
                bad += 1
            elif lang == 'en' and CJK.search(e['en']):
                print(f'CJK IN en: {e["en"][:60]}')
                bad += 1
    return bad


def po_quote(s):
    s = s.replace('\\', '\\\\').replace('"', '\\"').replace('\n', '\\n')
    return '"' + s + '"'


def read_po(path):
    """Returns {msgid: msgstr}; plural entries use the key
    "singular\x03plural" and a list of msgstr[n] values."""
    entries = {}
    if not os.path.exists(path):
        return entries
    cur, key = {}, None

    def flush():
        if cur.get('msgid'):
            if 'msgid_plural' in cur:
                forms = [cur[k] for k in sorted(k for k in cur if k.startswith('msgstr['))]
                entries[cur['msgid'] + '\x03' + cur['msgid_plural']] = forms
            else:
                entries[cur['msgid']] = cur.get('msgstr', '')

    for line in open(path, encoding='utf-8').read().splitlines() + ['']:
        m = re.match(r'^(msgid_plural|msgid|msgstr\[\d+\]|msgstr) (".*")$', line)
        if m:
            if m.group(1) == 'msgid':
                flush()
                cur = {}
            key = m.group(1)
            cur[key] = json.loads(m.group(2))
        elif line.startswith('"') and key:
            cur[key] += json.loads(line)
        elif not line.strip():
            flush()
            cur, key = {}, None
    return entries


def write_po(path, module, lang, entries):
    os.makedirs(os.path.dirname(path), exist_ok=True)
    header = (
        f'# {module} interface translations ({lang}).\n'
        '# Generated/merged by i18n/i18n_tool.py; English is the source string.\n'
        + ('# Japanese entries are machine drafts pending native-speaker review.\n' if lang == 'ja' else '')
        + 'msgid ""\nmsgstr ""\n"Content-Type: text/plain; charset=UTF-8\\n"\n'
        + '"Plural-Forms: nplurals=1; plural=0;\\n"\n\n'
    )
    def block(k, v):
        if '\x03' in k:
            singular, plural = k.split('\x03', 1)
            forms = ''.join(f'msgstr[{i}] {po_quote(x)}\n' for i, x in enumerate(v))
            return f'msgid {po_quote(singular)}\nmsgid_plural {po_quote(plural)}\n{forms}\n'
        return f'msgid {po_quote(k)}\nmsgstr {po_quote(v)}\n\n'

    body = ''.join(block(k, v) for k, v in sorted(entries.items()))
    open(path, 'w', encoding='utf-8').write(header + body)


def apply(map_path, files, po_target=None):
    entries = json.load(open(map_path, encoding='utf-8'))
    if check(entries):
        raise SystemExit('Fix the mapping first.')
    by_zh = {e['zh']: e for e in entries}
    touched = {}
    for f in files:
        src = open(f, encoding='utf-8').read()
        count = 0

        def repl(m):
            nonlocal count
            quote = m.group(2)
            text = unescape(m.group(3), quote)
            e = by_zh.get(text)
            if not e:
                return m.group(0)
            count += 1
            touched.setdefault(po_target or module_of(f), []).append(e)
            return m.group(1) + quote + escape(e['en'], quote) + quote

        new = CALL.sub(repl, src)
        if f.endswith('.twig'):
            def trepl(m):
                nonlocal count
                quote = m.group(1)
                e = by_zh.get(unescape(m.group(2), quote))
                if not e:
                    return m.group(0)
                count += 1
                touched.setdefault(po_target or module_of(f), []).append(e)
                return quote + escape(e['en'], quote) + quote + m.group(3)
            new = TWIG.sub(trepl, new)
        if new != src:
            open(f, 'w', encoding='utf-8').write(new)
        print(f'{f}: {count} literals converted')
    for (module, mdir), es in touched.items():
        for lang, field in (('zh-hant', 'zh'), ('ja', 'ja')):
            path = os.path.join(mdir, 'translations', f'{module}.{lang}.po')
            po = read_po(path)
            for e in es:
                po[e['en']] = e[field]
            write_po(path, module, lang, po)
            print(f'{path}: {len(po)} entries')


if __name__ == '__main__':
    cmd, *args = sys.argv[1:] or ['help']
    if cmd == 'extract':
        extract(args)
    elif cmd == 'apply':
        po = None
        if '--po' in args:
            i = args.index('--po')
            po = module_of(os.path.join(args[i + 1], 'x'))
            del args[i:i + 2]
        apply(args[0], args[1:], po)
    elif cmd == 'check':
        sys.exit(1 if check(json.load(open(args[0], encoding='utf-8'))) else 0)
    else:
        print(__doc__)
