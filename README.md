<p align="center">
  <img src="https://raw.githubusercontent.com/otatechie/slipnote/main/public/logo-banner.png" alt="SlipNote" width="440">
</p>

A dead-simple materials board for a class, at a school, college or
university. No accounts, no login — anyone with the link can browse, download,
and contribute course files across three sections: **Notes, Slides, Past
Papers**.

**Workspaces (multi-tenant).** `/start` lets anyone create or open a
*workspace* (a "board" in the UI) — an isolated board with its own courses
and owner secret. Workspaces never see each other. Creating one yields a
one-time **owner link** (the only credential), the same capability-URL idea as
the per-file delete token.

Built with Laravel 13 + Inertia + Vue 3, Tailwind v4, SQLite.

## Features

- **Anonymous upload** — pick a section, optionally give the file a title, and
  attach one or several files at once (PDF, Word, PowerPoint, or PNG/JPG, up to
  25 MB each). Files that would exceed the board's storage cap or match an
  existing content hash on the board are skipped. JPEGs are resized in the
  browser to ~4 MP and re-saved to strip EXIF metadata (including GPS location);
  PNGs and documents upload untouched.
- **Uploader delete** — every upload receives a private delete capability so
  uploaders can undo a batch right away or delete their own files from the
  same browser for 30 days.
- **Owner mode** — visit `/<workspace>?owner=SECRET` (or paste the secret on
  the board) to manage courses, pin or reorder files, lock uploads to the
  owner only, or rotate the owner link.
- **Anonymous download & preview** — files are grouped by section and
  addressed by random download tokens. PDFs and images preview inline; other
  types download. Download a whole section as one streamed ZIP, or tick files
  across sections (up to 500) and download just those, in a folder per
  section. Every file has a **Copy link** that opens its course with the file
  highlighted.
- **Course layout** — on screens 1024px and wider, Notes, Slides and Past
  Papers sit side by side as columns that scroll on their own; phones get one
  page with pinned links to each section.
- **Live search & sort** — multi-word, separator-tolerant search over titles
  and filenames, with Newest, Oldest, A–Z, and owner-arranged board order.
- **Sharing** — after an upload, one tap shares it to the class's WhatsApp
  or Telegram group; a board shares through the phone's share sheet or a
  copied link.
- **QR code & classroom poster** — every board has a downloadable PNG QR code
  and a printable A4 poster (`/<workspace>/poster`) for walls and handouts.
- **Optional Telegram notifications** — set `TELEGRAM_BOT_TOKEN` and
  `TELEGRAM_CHAT_ID` to post upload, report, and suggestion alerts after the
  response.
- **Reporting & operator moderation** — any visitor can report a file; reports
  surface on `/operator` (gated by `OPERATOR_SECRET`), where the operator can
  dismiss false alarms (undoable briefly), remove and hash-blocklist files, or
  archive/delete boards.
- **Readable by agents** — the public pages, and any board or course an agent
  is given the link to, answer `Accept: text/markdown` with Markdown: a board
  lists its courses, a course its files with download links, never anything
  only the owner holds. `/llms.txt` describes the site; `robots.txt` keeps
  crawlers to the public pages, shuts AI training crawlers out entirely, and
  declares `ai-train=no` as a content signal.
- **Any alphabet** — course codes and board names can be written in any
  script, and right-to-left names (Arabic, Hebrew) display correctly.
- Dark mode and mobile-first layout.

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

Run the test suite with:

```bash
php artisan test --compact
```

## Workspaces & courses

The site root (`/`) explains SlipNote; `/start` is the workspace landing to
create a board or open one by link (and lists the last 20 boards owned on this
device).

In **owner mode**, you can add courses (each with a required course code such
as `PHYS 101` and title, unique by code within the board ignoring case), edit
them (keeping `/c/<slug>` links stable), delete a course with its files
(typing its name first if it has any), move a finished course into the board's
folded **Past courses** (files and links keep working), reorder courses and files, pin, rename
or move files, move ticked files to another section or drag a file to a spot in
another column, and bulk-delete.

Boards with no files that nobody opens for 30 days (90 if courses are set up)
are pruned automatically (owners with a recovery email are warned 7 days ahead). Boards with files are never
removed automatically.

### Owner recovery (opt-in)

Lose the owner link and the board cannot be managed — unless the owner saved a
**recovery email** (encrypted at rest, owner-mode only). Visiting
`/<workspace>/recover` sends a signed, single-use restore link valid for one
hour. Opening it asks for confirmation first; clicking "Get my new owner link"
rotates the owner secret, invalidates the old link, and shows the new one once.
Until confirmed, nothing changes, so mail scanners or link previews cannot
take over the board. Responses are identical whether the email matches or not,
rate-limited, and hidden when `MAIL_MAILER` is `log` or `array`.

## Security

- **Owner secret** — stored only as a bcrypt hash and verified in constant
  time. The unlock form and `?owner=` query parameter share one per-client,
  per-board rate limit so guessing cannot lock out the real owner.
- **Separate file tokens** — each file has a public `download_token` and a
  private `manage_token`. Visitors never receive `manage_token`; an uploader's
  browser holds its own tokens only in an encrypted, `httpOnly` cookie.
- **Recovery email** — encrypted at rest with `APP_KEY`; restore links are
  always built from `APP_URL`, never the request's `Host` header.
- **HTTP security headers** — sets `X-Content-Type-Options: nosniff`,
  `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, and a restrictive
  `Permissions-Policy`. In production, adds HSTS and a strict CSP (`default-src
  'self'`, per-request script nonces, self-hosted fonts).
- **Workspace isolation** — course queries are globally scoped to the resolved
  workspace, `workspace_id` is never mass-assignable, and owner/unlock session
  keys are isolated per workspace.
- **No tracking cookies** — the only cookies are the session, the browser's
  own tokens and preferences, all strictly necessary; a `?ref=` code from an
  ambassador's or outreach link is kept in the session for the visit, never in
  a cookie of its own. Visit counts are daily totals on the server.
- **Operator dashboard** — gated by `OPERATOR_SECRET` with timing-safe
  comparison, rate limiting, and session storage (never in URLs); `/operator`
  returns `404` when unset.
- **Abuse throttling & upload hardening** — per-client rate limits on uploads,
  board creation, reports, section ZIPs, and logins; fail-closed free-disk
  check; content-hash blocklist for operator-removed files; extension +
  magic-byte MIME validation; and filename sanitisation. Uploaded files are
  **not** virus-scanned — treat downloads as untrusted (see Terms).

## Production

- **Trusted proxies:** Set `TRUSTED_PROXIES` to the proxy actually in front
  (e.g. `10.0.0.0/8,172.16.0.0/12,192.168.0.0/16` behind Dokploy's Traefik,
  plus `CLIENT_IP_HEADER=CF-Connecting-IP` behind Cloudflare; `127.0.0.1` for
  a local reverse proxy). Never set `*`, or clients can spoof `X-Forwarded-For`
  and bypass rate limits.
- **Keep `APP_KEY` safe:** Recovery emails are encrypted with it. To rotate,
  move the old key into `APP_PREVIOUS_KEYS` (comma-separated) alongside the
  new `APP_KEY`.
- **Back up database and uploads together:** Both `database/` (SQLite) and
  `storage/app/private` are needed together. Container startups that bring
  migrations run `php artisan db:snapshot` (keeping the newest 10 copies) and
  abort if the copy or migration fails, though off-site backups are still
  essential.
- **Required flags:** Set `APP_DEBUG=false`, `SESSION_ENCRYPT=true`,
  `SESSION_SECURE_COOKIE=true`, and serve over HTTPS (`SESSION_SECURE_COOKIE`
  breaks POSTs with 419 on plain `http://`). The operator dashboard flags common
  misconfigurations under "Fix in .env".
- **Access logs:** `?owner=` redirects immediately to a clean URL, but that
  single GET request still reaches web-server access logs. If you retain
  access logs, strip or redact `owner=` query strings.

## Logo and icons

The mark is a paperclip bent into a folder, drawn once in
`resources/brand/logo-mark.svg` on the 24-unit grid of the site's Kubai icons.
`node resources/brand/make-icons.mjs` rebuilds every icon, the favicons (fitted
to whole pixels at 16, 32 and 48px) and the two banners from it. Pages link
these files through `App\Support\PublicAsset`, which adds a hash of the file,
so a new logo reaches browsers that cached the old one.

## License

[MIT](LICENSE) — free to use, self-host, and modify.

The licence covers **this code only**. Any hosted instance is operated
independently of it, and neither the licence nor this repository grants rights
to a hosted instance's workspaces, boards, or uploaded files — those belong to
whoever runs and uses that instance.
