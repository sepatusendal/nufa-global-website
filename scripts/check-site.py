#!/usr/bin/env python3
"""Fast sanity checks for the static site. No dependencies, runs in a couple of seconds.

  python scripts/check-site.py

Exits with 1 when something is wrong, so it can gate a pull request (see .github/workflows/checks.yml).
"""
import glob
import json
import os
import re
import sys
from html.parser import HTMLParser

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
os.chdir(ROOT)

errors = []


def err(msg):
    errors.append(msg)


pages = sorted(f.replace(os.sep, '/') for f in glob.glob('*.html') + glob.glob('en/*.html'))


class Refs(HTMLParser):
    def __init__(self):
        super().__init__()
        self.refs = []
        self.title = None
        self.desc = None
        self.canonical = None
        self._in_title = False

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag in ('a', 'link') and a.get('href'):
            self.refs.append(('href', a['href']))
        if tag in ('img', 'script', 'source', 'video', 'iframe') and a.get('src'):
            self.refs.append(('src', a['src']))
        if tag == 'title':
            self._in_title = True
            self.title = ''
        if tag == 'meta' and a.get('name') == 'description':
            self.desc = a.get('content', '')
        if tag == 'link' and a.get('rel') == 'canonical':
            self.canonical = a.get('href', '')

    def handle_endtag(self, tag):
        if tag == 'title':
            self._in_title = False

    def handle_data(self, data):
        if self._in_title:
            self.title += data


def resolves(page, ref):
    """True if a local href/src points at something that exists (or a clean URL for a .html page)."""
    ref = ref.split('#')[0].split('?')[0]
    if not ref:
        return True
    if re.match(r'^(https?:|//|mailto:|tel:|data:|javascript:)', ref):
        return True
    if ref.startswith('/'):
        target = ref.lstrip('/')
    else:
        target = os.path.normpath(os.path.join(os.path.dirname(page), ref)).replace(os.sep, '/')
    if target == '' or target.endswith('/'):
        target += 'index.html'
    return any(os.path.exists(c) for c in (target, target + '.html'))


DEV_NOTES = ['📌 Placeholder', 'Slot highlight', 'Highlight slot', 'Contoh Tanggal', 'Sample Date', 'Lorem ipsum']

for page in pages:
    text = open(page, encoding='utf-8').read()
    p = Refs()
    p.feed(text)
    if page not in ('404.html', 'en/404.html'):
        if not (p.title or '').strip():
            err(f'{page}: empty <title>')
        if not (p.desc or '').strip():
            err(f'{page}: missing meta description')
        if not p.canonical:
            err(f'{page}: missing canonical link')
    for kind, ref in p.refs:
        if not resolves(page, ref):
            err(f'{page}: broken {kind} "{ref}"')
    for note in DEV_NOTES:
        if note in text:
            err(f'{page}: leftover placeholder text "{note}"')
    # every Indonesian page needs an English twin and vice-versa
    twin = page[3:] if page.startswith('en/') else 'en/' + page
    if not os.path.exists(twin):
        err(f'{page}: no twin page at {twin}')

# sitemap entries must point at pages that exist
sm = open('sitemap.xml', encoding='utf-8').read()
for loc in re.findall(r'<loc>([^<]+)</loc>', sm):
    path = loc.replace('https://www.nufaglobaledu.com', '') or '/'
    if not resolves('index.html', path):
        err(f'sitemap.xml: {loc} does not exist')

# the cPanel deploy list must ship every root page and the PHP entry points
deploy = open('.cpanel.yml', encoding='utf-8').read()
shipped = set(re.findall(r'[\w./-]+', deploy))
for f in sorted(glob.glob('*.html') + glob.glob('*.php')):
    if f not in shipped:
        err(f'.cpanel.yml: {f} is not in the deploy list, so it would never reach the live site')
for d in ('lib', 'en', 'assets', 'kelola-hj5o1d', 'nge-employee-ob'):
    if d not in shipped:
        err(f'.cpanel.yml: folder {d}/ is not in the deploy list')

# media referenced from the shared config must exist
cfg = open('assets/site-config.js', encoding='utf-8').read()
for key in ('heroVideoUrl', 'heroVideoMobileUrl', 'heroVideoPoster', 'companyProfileVideoUrl'):
    m = re.search(key + r":\s*'([^']*)'", cfg)
    if m and m.group(1) and not m.group(1).startswith('http') and not os.path.exists(m.group(1).split('?')[0].lstrip('/')):
        err(f'assets/site-config.js: {key} points at missing file {m.group(1)}')

# the OG share image
if not os.path.exists('assets/og-default.jpg'):
    err('assets/og-default.jpg is missing (used as og:image on every page)')

# data files must stay valid JSON arrays
for f in ('assets/data/articles.json', 'assets/data/events.json'):
    try:
        data = json.load(open(f, encoding='utf-8'))
        if not isinstance(data, list):
            err(f'{f}: top level must be a list')
    except Exception as e:
        err(f'{f}: invalid JSON ({e})')

# shared CSS/JS links must carry the current content hash (cache busting, see stamp-assets.py)
import subprocess
stamp = subprocess.run([sys.executable, os.path.join('scripts', 'stamp-assets.py'), '--check'], capture_output=True, text=True)
if stamp.returncode != 0:
    err(stamp.stdout.strip() or 'stamp-assets.py --check failed')

if errors:
    print(f'{len(errors)} problem(s):')
    for e in errors:
        print('  -', e)
    sys.exit(1)
print(f'OK: {len(pages)} pages checked')
