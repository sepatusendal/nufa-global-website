#!/usr/bin/env python3
"""Cache-busting for the shared CSS and JS.

The pages load /style.css, /script.js and /assets/site-config.js, which the server lets browsers
cache for an hour. Without a version in the URL a visitor (or the site owner) can keep seeing the
old file for up to an hour after a deploy, even after a normal refresh.

This script appends ?v=<content hash> to those three references in every page, so the URL changes
exactly when the file changes. Run it after editing any of the three files:

  python scripts/stamp-assets.py          # rewrite the pages
  python scripts/stamp-assets.py --check  # exit 1 if any page has a stale or missing version
"""
import glob
import hashlib
import os
import re
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
os.chdir(ROOT)

ASSETS = ['style.css', 'script.js', 'assets/site-config.js']


def file_hash(path):
    with open(path, 'rb') as f:
        # normalise line endings so Windows (CRLF) and Linux (LF) checkouts give the same hash
        return hashlib.md5(f.read().replace(b'\r\n', b'\n')).hexdigest()[:10]


def main():
    check = '--check' in sys.argv
    hashes = {a: file_hash(a) for a in ASSETS}
    pages = sorted(glob.glob('*.html') + glob.glob('en/*.html'))
    stale = []
    changed = 0

    for page in pages:
        with open(page, 'rb') as f:
            data = f.read()
        text = data.decode('utf-8')
        new = text
        for asset in ASSETS:
            pattern = re.compile(r'((?:href|src)=")(/?' + re.escape(asset) + r')(\?v=[0-9a-f]+)?(")')
            new = pattern.sub(lambda m: m.group(1) + m.group(2) + '?v=' + hashes[asset] + m.group(4), new)
        if new != text:
            if check:
                stale.append(page.replace(os.sep, '/'))
            else:
                with open(page, 'wb') as f:
                    f.write(new.encode('utf-8'))
                changed += 1

    if check:
        if stale:
            print('Stale asset versions (run: python scripts/stamp-assets.py): ' + ', '.join(stale))
            return 1
        print('OK: asset versions are current (%d pages)' % len(pages))
        return 0
    print('Stamped %d of %d pages: %s' % (changed, len(pages), ', '.join('%s=%s' % (k, v) for k, v in hashes.items())))
    return 0


if __name__ == '__main__':
    sys.exit(main())
