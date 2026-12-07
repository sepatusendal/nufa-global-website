# NUFA Global Education — the website

![NUFA Global Education homepage screenshot](.github/assets/website-screenshot.png)

Yes, that hero video autoplays. No, we will not apologize for it. (It does stand down for visitors who asked their browser for reduced motion or turned on data-saver, because we are not monsters.)

## What is this

The official marketing website for **NUFA Global Education** — English Camp, English Course, Immersion, Study Abroad, Native Speaker programs, and other ways to turn Indonesian students into certified Global Citizens™ (trademark pending, mostly in our hearts).

The public site is a static, no-framework HTML/CSS/JS site, in Indonesian (root) and English (`/en/`). No React, no build step, no `node_modules` folder eating 400MB of your SSD for a landing page. Behind it sit a few small PHP pieces for the things a static site cannot do: the content admin, the employee portal, and the contact-form relay.

## Tech stack

- HTML, CSS, vanilla JavaScript
- PHP (shared cPanel hosting) for the admin, the employee portal and `contact-submit.php`
- JSON files in `assets/data/` instead of a database
- A single hero video that will outlive us all

## Project structure

```
.
├── index.html, about.html, ...      # Indonesian pages (the /en/ folder has the English twin of each)
├── program-*.html                   # every program we sell, one page each
├── privacy-policy.html              # privacy policy (linked from the footer and the contact form)
├── style.css, script.js             # shared styling and behaviour
├── contact-submit.php               # contact-form relay: Google Form + email fallback
├── lib/ratelimit.php                # per-IP rate limiter shared by the PHP entry points
├── assets/
│   ├── site-config.js               # swap hero video / poster / analytics without touching HTML
│   ├── js/                          # news-events.js, article.js (render the JSON content)
│   ├── data/articles.json, events.json   # content managed from the admin
│   ├── video/, gallery/, logo.png, hero-poster.jpg, og-default.jpg
├── kelola-hj5o1d/                   # content admin (needs config.php, see config.sample.php)
├── nge-employee-ob/                 # employee onboarding portal
├── scripts/                         # check-site.py, stamp-assets.py, update-sitemap.py
└── .cpanel.yml                      # tells cPanel what to copy into public_html
```

## Running it locally

You don't need `npm install`. You don't need a bundler. You need a browser and mild curiosity.

```bash
python3 -m http.server 8842
```

Then open `http://localhost:8842/index.html`. Python's server does not do the clean URLs (`/about`) that Apache does, so open pages with `.html` locally. The PHP parts (admin, portal, contact relay) need a PHP server; the public pages work without it, and the contact form quietly falls back to posting straight to the Google Form.

## Before you push

```bash
python scripts/stamp-assets.py      # after editing style.css, script.js or assets/site-config.js: bump their ?v= in every page
python scripts/check-site.py       # broken links, missing titles, undeployed pages, leftover placeholders
python scripts/update-sitemap.py   # refresh sitemap.xml (lastmod comes from git, so run it after committing)
```

The same check runs on every pull request (`.github/workflows/checks.yml`).

## How this thing gets to the internet

This repo deploys to shared cPanel hosting via **Git Version Control**, because we don't have SSH access and FTP got personally offended and blocked our connection (`ETIMEDOUT`, we don't forgive, we don't forget).

1. Edit files, then `git add -A && git commit -m "your message" && git push`
2. In cPanel → **Git Version Control** → Manage → **Update from Remote** → **Deploy HEAD Commit**
3. `.cpanel.yml` copies the files into `public_html`

`.github/workflows/deploy.yml` can do step 2 for you, but only when the repository has the secrets `CPANEL_HOST`, `CPANEL_USER` and `CPANEL_API_TOKEN`. Without them it just skips with a notice.

Two things to know about `.cpanel.yml`:

- It lists files explicitly. A new page or PHP file has to be added to that list, or it never reaches the live site (`check-site.py` will tell you).
- It copies `assets/` wholesale, including `assets/data/articles.json` and `events.json`. Those two files are also what the admin writes to on the server, so a deploy puts the repo's copy back over whatever was published from the admin. Keep the repo copy current, or take the data files out of the copy step.

## Editing content

- **Video, poster, analytics:** `assets/site-config.js`. The "Watch profile video" button stays hidden until `companyProfileVideoUrl` points at a real file. `assets/README-ASSETS.md` has the details.
- **News & events:** the admin under `kelola-hj5o1d/`. With no entries, the pages show a friendly empty state.
- **Pages:** edit the HTML. Every page exists twice (root + `/en/`), so change both.
- **Images:** swap the file in `assets/`, keep the name, commit, deploy.

## Security notes

- Security headers, including a Content-Security-Policy for the `.html` pages, live in `.htaccess`. If you add a third-party script, font, embed or API, add its host to the CSP or the browser will block it.
- The admin and the employee portal lock an IP out for 15 minutes after 8 failed logins.
- Uploaded photos/videos are checked by content, not just extension, and PHP cannot run inside `assets/gallery/` or `assets/video/`.
- `employees.json`, `memos.json` and `memo-storage/` are blocked over HTTP and ignored by git.

## A word on placeholders

If you see sample text anywhere on this site, treat it as a bug: `check-site.py` fails the build on the known placeholder phrases. Replace it with real content, or take it out.

## License

All rights reserved, all vibes immaculate. Please don't steal our hero video, it took a while to compress.
