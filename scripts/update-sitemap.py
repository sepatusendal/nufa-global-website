#!/usr/bin/env python3
"""Rebuild sitemap.xml from the pages on disk.

Every public page gets an <url> entry (Indonesian page + its /en/ twin, linked by hreflang).
<lastmod> is the date of the last git commit that touched the page, or today for a page git
has not seen yet, so re-run this after committing content changes. changefreq/priority are kept
from the existing sitemap; pages that are not in it yet get a modest default.

Usage:  python scripts/update-sitemap.py
"""
import datetime
import os
import re
import subprocess

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
SITE = 'https://www.nufaglobaledu.com'
# Not meant for search results: error page, and the article template that is filled from ?slug=
SKIP = {'404.html', 'article.html'}


def public_pages():
    names = sorted(n for n in os.listdir(ROOT) if n.endswith('.html') and n not in SKIP)
    # index first, rest keep the existing order where possible
    return names


def clean_path(name, en):
    base = '' if name == 'index.html' else name[:-5]
    prefix = '/en' if en else ''
    if name == 'index.html':
        return prefix + '/'
    return prefix + '/' + base


def last_commit_date(rel):
    try:
        out = subprocess.run(['git', 'log', '-1', '--format=%cs', '--', rel], cwd=ROOT,
                             capture_output=True, text=True, check=True).stdout.strip()
    except Exception:
        out = ''
    return out or datetime.date.today().isoformat()


def existing_meta():
    meta, order = {}, []
    path = os.path.join(ROOT, 'sitemap.xml')
    if not os.path.exists(path):
        return meta, order
    text = open(path, encoding='utf-8').read()
    for m in re.finditer(r'<url>\s*<loc>([^<]+)</loc>.*?<changefreq>([^<]+)</changefreq>\s*<priority>([^<]+)</priority>', text, re.S):
        loc = m.group(1)
        meta[loc] = (m.group(2), m.group(3))
        order.append(loc)
    return meta, order


def main():
    meta, order = existing_meta()
    entries = []
    for name in public_pages():
        id_loc = SITE + clean_path(name, False)
        en_loc = SITE + clean_path(name, True)
        has_en = os.path.exists(os.path.join(ROOT, 'en', name))
        for loc, is_en in ((id_loc, False), (en_loc, True)):
            if is_en and not has_en:
                continue
            rel = ('en/' + name) if is_en else name
            cf, pr = meta.get(loc, ('yearly', '0.3'))
            entries.append((loc, last_commit_date(rel), cf, pr, id_loc, en_loc if has_en else None))

    rank = {loc: i for i, loc in enumerate(order)}
    entries.sort(key=lambda e: rank.get(e[0], 10_000))

    lines = ['<?xml version="1.0" encoding="UTF-8"?>',
             '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">']
    for loc, lastmod, cf, pr, id_loc, en_loc in entries:
        lines += ['  <url>', f'    <loc>{loc}</loc>', f'    <lastmod>{lastmod}</lastmod>',
                  f'    <changefreq>{cf}</changefreq>', f'    <priority>{pr}</priority>',
                  f'    <xhtml:link rel="alternate" hreflang="id" href="{id_loc}"/>']
        if en_loc:
            lines.append(f'    <xhtml:link rel="alternate" hreflang="en" href="{en_loc}"/>')
        lines += [f'    <xhtml:link rel="alternate" hreflang="x-default" href="{id_loc}"/>', '  </url>']
    lines.append('</urlset>')
    with open(os.path.join(ROOT, 'sitemap.xml'), 'w', encoding='utf-8', newline='\n') as f:
        f.write('\n'.join(lines) + '\n')
    print(f'sitemap.xml: {len(entries)} URLs')


if __name__ == '__main__':
    main()
