<p align="center">
  <img src="https://raw.githubusercontent.com/otatechie/slipnote/main/public/logo-banner.png" alt="SlipNote" width="440">
</p>

A dead-simple materials board for a class, at a school, college or
university. No accounts, no login — anyone with the link can browse, download,
and contribute course files across three sections: **Notes, Slides, Past
Papers**.

**Workspaces (multi-tenant).** `/start` lets anyone create or open a
*workspace* (a "board" in the UI) — an isolated board with its own courses
and owner secret. Workspaces never see each other. Creating one
yields a one-time **owner link** (the only credential), the same capability-URL
idea as the per-file delete token.

Built with Laravel 13 + Inertia + Vue 3, Tailwind v4, SQLite.

## Features

- **Anonymous upload** — pick a section, give it a name if you like, attach
  one or several files at once. PDF / Word / PowerPoint / image, up to 25 MB
  each. Files that would exceed the workspace cap are skipped while the rest
  save. Identical files already on the board (matched by content hash) are
  skipped as duplicates. Every JPEG is re-saved in the browser before upload,
  scaled to about 4 megapixels if larger: a 3–6 MB phone photo becomes well
  under 1 MB, and its EXIF, GPS location included, is dropped. Screenshots
  (PNG) and documents go up untouched.
- **Uploader delete** — every upload gets a secret per-file token. The receipt
  offers "Undo upload", which removes the whole batch. The uploader's browser
  also keeps those tokens in an encrypted, httpOnly cookie for 30 days, so
  "Delete this file" stays in that file's menu on the same browser. Holding
  the token is the only credential.
- **Owner mode** — visit `/<workspace>?owner=SECRET` to unlock owner controls
  for the session; "Exit owner mode on this device" in Board settings leaves
  it. The secret is per-workspace, stored only as a bcrypt hash, and shown
  once at creation. Board settings can also reset the owner link, which signs
  out every other browser.
- **Owner-only uploads** — "Anyone with the link can add files" in Board
  settings is on by default. Off, the server refuses uploads from anyone but
  the owner; reading is never locked. (Older workspaces may still carry an
  upload passphrase; new ones can't set one.)
- **Optional Telegram notifications** — set `TELEGRAM_BOT_TOKEN` and
  `TELEGRAM_CHAT_ID` to post a notice for each upload batch. Outbound only,
  sent after the response and failure-swallowed. Empty = disabled.
- **Reporting & operator moderation** — every file has a Report button; reports
  surface on an operator dashboard at `/operator` (gated by `OPERATOR_SECRET`),
  grouped by course with copyright and inappropriate reports first. The
  operator can **Dismiss** false reports (one file or a whole group, undoable
  for a few minutes) or **Remove** a file, either blocklisting its content
  hash or leaving it free to re-upload. Boards can be **archived** (closed to
  everyone, nothing deleted, back in one click) or deleted, which asks for
  `OPERATOR_SECRET` again because nothing can undo it.
- **Anonymous download** — files grouped by section with file-type icons,
  addressed by an unguessable per-file token (not a sequential id).
- **Download a whole section** — one streamed zip per section (Notes / Slides /
  Past Papers), the exam-week "give me all the past papers" case.
- **In-browser preview** — click a file's title to open PDFs and images inline
  (`?view=1`); other types download. Gated to safe types so uploads can't be
  served inline as an XSS vector.
- **QR code** — every board link has a scannable QR with a downloadable PNG for
  slides and handouts.
- **Live search + sort** — multi-word, separator-tolerant search over title and
  filename (so "past paper" finds `past_papers_2023.pdf`); sort Newest / Oldest
  / A–Z, or Board order once the owner has arranged a course.
- **Long courses stay short** — jump buttons (Notes 59 · Slides 8 · Past
  papers 24) under the search box, and long sections fold to their newest rows
  with a "Show all" (5 on phones, 15 on desktop).
- **Storage meter** — owners see how much of the workspace cap is used before
  uploads start bouncing.
- Dark mode, mobile-optimised, and accessible (WCAG AA contrast, `aria` on
  form errors).

## Requirements

- PHP 8.3+, Composer
- Node 20.19+ or 22.12+ / npm (Vite 8)
- SQLite (default; no DB server needed)

## Setup

```bash
composer install
npm install

cp .env.example .env        # if .env is missing
php artisan key:generate
touch database/database.sqlite
php artisan migrate
# No storage:link needed — uploads live on the private disk and stream
# through the app.

npm run build                # or `npm run dev` for hot reload
php artisan serve
```

## Workspaces & courses

The site root (`/`) explains SlipNote; `/start` is the workspace landing:
**create** a workspace (save the one-time owner link) or **open** an existing
one by its link. Create and manage courses in **owner mode**
(`/<workspace>?owner=SECRET`): add a course by name (a code like `PHYS 101` is
optional), edit it (the slug stays fixed so shared `/c/<slug>` links keep
working), reorder courses and files, pin, rename or move files, and
bulk-delete. Course codes (the name, when there is no code) are unique
*within* a workspace, ignoring case.
`/start` also lists the last twenty boards opened as owner on this device,
from a cookie of slugs, so a teacher with a board per class finds them all.

A workspace with no files that nobody has opened for 30 days is removed by
`boards:prune-abandoned` (daily on the scheduler, and also once a day when
the site is used). Owners with a recovery email are warned a week before. A
workspace with files is never removed automatically.

### Owner recovery (opt-in)

Lose the owner link and the board is unrecoverable — unless the owner set a
**recovery email** (encrypted at rest, owner-mode only). Visit
`/<workspace>/recover`, enter that email, and a signed, single-use restore link
(valid for an hour) is emailed to the stored address. Opening it asks first;
pressing "Get my new owner link" rotates the owner secret, retires the old
link, and shows the new one once. Until then nothing changes, so a mail
scanner or link preview that opens the link can't take the board, and knowing
someone's recovery address is not enough to revoke their access. The link
is always built on `APP_URL`, never the request's Host header. Responses are identical whether the email matches or
not (no enumeration), rate-limited, and the feature is hidden when the mail
driver is `log` or `array`.

## Security

- **Owner secret** stored only as a bcrypt hash; checks are timing-safe via
  `Hash::check`. Both ways of presenting it — the unlock form and a
  `?owner=` link — share one rate limit per client and board, so a wrong
  guess costs the same whichever door it comes through, and nobody who
  merely knows a board's address can lock its owner out. Recovery rotates
  the secret only when the mailed restore link is confirmed.
- **Two tokens per file.** The public download address (`download_token`) and
  the uploader's private delete capability (`manage_token`) are separate
  columns. The page hands every visitor the former and never the latter; the
  uploader's own browser holds its tokens only in an encrypted, httpOnly
  cookie.
- **Recovery email encrypted at rest**; recovery responses don't reveal whether
  an email matched (no enumeration).
- **HTTP security headers** via `SecureHeaders` middleware: `nosniff`,
  `SAMEORIGIN`, `Referrer-Policy`, restrictive `Permissions-Policy`. Production
  also adds HSTS and a locked-down CSP (`default-src 'self'`, scripts by
  per-request nonce, fonts self-hosted) — omitted in dev where Vite and plain
  `http://` would break under them.
- **Workspace isolation** enforced at the query layer by the `WorkspaceScope`
  global scope; `workspace_id` is never mass-assignable. Per-workspace session
  keys (`ws_owner_{id}`, `ws_upload_ok_{id}`) so unlocking one never leaks into
  another.
- **Operator kill-switch** gated by `OPERATOR_SECRET`: timing-safe, rate-limited,
  session-held (never in a URL); `/operator` 404s when unset.
- **Abuse throttling** — per-IP limits on uploads, workspace creation, abuse
  reports, section ZIPs and operator login; a fail-closed host-disk check; and
  a content-hash blocklist refusing re-upload of operator-removed files.
  Per-IP means the IP the app believes, so **set `TRUSTED_PROXIES`** to the
  proxy actually in front: behind Dokploy's Traefik that is its Docker network
  (`10.0.0.0/8,172.16.0.0/12,192.168.0.0/16`), plus `CLIENT_IP_HEADER=CF-Connecting-IP`
  when Cloudflare sits in front of that; `127.0.0.1` for a local reverse proxy.
  Left empty, `X-Forwarded-For` is ignored and every client behind a proxy
  shares the proxy's address; set to `*` — never do this — any client could
  pick its own.
- **Upload hardening** — files are validated by real content type (`mimetypes`,
  via magic bytes) as well as extension, so a renamed executable is rejected;
  client filenames are sanitised before storage (no control chars / header
  injection); and per-workspace byte and file-count caps bound abuse. Files are
  **not** virus-scanned — treat downloads as untrusted (see the Terms page).

**Keep `APP_KEY` safe and never just replace it.** Recovery emails are
encrypted with it: a new key without the old one makes every saved recovery
email unreadable (and signs everyone out). To rotate, put the old key in
`APP_PREVIOUS_KEYS` (comma-separated) alongside the new `APP_KEY`.

**Back up two things together:** the SQLite file (`database/`) and the uploads
(`storage/app/private`). Neither is useful without the other. A deploy that brings
migrations first copies the database to a `backups` folder beside it
(`php artisan db:snapshot`, newest 10 kept) and aborts the start if the copy
or a migration fails, so the previous container keeps serving. That copy sits
on the same disk: it saves you from a bad migration, not a lost server. Copy
both somewhere else as well.

The operator dashboard flags the commonest misconfigurations (mail off,
Telegram off, an untrusted proxy, debug on in production) under "Fix in .env".

For production: set `APP_DEBUG=false`, `SESSION_ENCRYPT=true`,
`SESSION_SECURE_COOKIE=true`, `TRUSTED_PROXIES`, and serve over HTTPS. The
owner link is redeemed by a `?owner=` GET that immediately redirects to the
clean URL, so the secret appears in exactly one request — but that request
does reach the web server's access log. If you keep those logs, strip or
hash the query string for lines containing `owner=`. Note that
`SESSION_SECURE_COOKIE=true` **requires** HTTPS — over plain `http://` the
session cookie is dropped and every POST fails with a 419 (leave it unset in
local dev on http).

## License

[MIT](LICENSE) — free to use, self-host, and modify.

The licence covers **this code only**. Any hosted instance is operated
independently of it, and neither the licence nor this repository grants rights
to a hosted instance's workspaces, boards, or uploaded files — those belong to
whoever runs and uses that instance.
