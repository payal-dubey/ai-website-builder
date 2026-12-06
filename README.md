# AI Builds My Website

A business owner shares what they have (name + city, social links, a Google listing, PDFs, price lists, photos). The app reads it all, searches the web, and drafts a ready-to-publish website. The owner can edit anything, regenerate any section, and publish to a public URL. Everything is stored in MySQL.

**Golden rule: never invent facts. If unsure, ask the user.** The whole design follows from this (see [DECISIONS.md](DECISIONS.md)).

Stack: Laravel 12 · MySQL · Blade + Tailwind (CDN, no build step) · Google Gemini (free key).

## How it works

```
 inputs ──► 1. READ            ──► 2. REVIEW (owner decides)      ──► 3. BUILD & PUBLISH
 name/city  files (PDF/CSV/txt)    which business is mine?             hero/about/services written by AI
 links      links (fetch+parse)    conflicting values → pick one       contact/hours/prices/gallery
 GMB link   photos (vision OCR)    missing info → answer or skip         built from facts, no AI
 files      web search (grounded)  unverified AI facts → confirm       edit · regenerate section · publish
```

1. **Read.** Files are parsed (PDF text, scanned PDFs/photos through Gemini vision), links are fetched (JSON-LD, `tel:`/`mailto:`, visible text), and Gemini with Google Search grounding looks for matching businesses.
2. **Review.** Every fact is stored with its source and the exact quote it came from. The owner resolves ambiguity before anything is written.
3. **Build.** The AI only sees confirmed facts. Contact details, hours, prices, gallery and testimonials are assembled directly from facts (no AI). Marketing copy is scanned afterwards for numbers, links and boasts that no fact supports; flagged text blocks publishing until the owner edits or regenerates it.

## Setup

Requirements: PHP 8.2+, Composer, MySQL 5.7+/8, a free [Gemini API key](https://aistudio.google.com/apikey).

```bash
composer install
cp .env.example .env            # Windows: copy .env.example .env
php artisan key:generate

# create the database, then put its credentials in .env (DB_DATABASE / DB_USERNAME / DB_PASSWORD)
mysql -u root -p -e "CREATE DATABASE ai_website_builder CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"

# add your key to .env  ->  GEMINI_API_KEY=...
php artisan migrate
php artisan serve               # http://localhost:8000
```

`.env` is git-ignored; the repo contains no keys. `.env.example` lists every setting (`GEMINI_API_KEY`, optional `GEMINI_MODEL`, DB credentials).

PHP extensions needed: `curl`, `fileinfo`, `mbstring`, `openssl`, `pdo_mysql`, `dom`, `xml`.

### Getting a public URL

Published sites are served by this app at `/s/{slug}`. Set `APP_URL` in `.env` to the URL the app is reachable at. To demo publishing from a laptop, tunnel it:

```bash
php artisan serve
cloudflared tunnel --url http://localhost:8000     # or: ngrok http 8000
```
Then set `APP_URL=https://<tunnel-host>` so links shown in the UI are correct. Any PHP host (Render, Railway, a VPS) works the same way: `composer install --no-dev`, `php artisan migrate --force`, point the web root at `public/`.

## Using it

1. Home page: enter business name + city, add any links/files, **Continue**.
2. **Read sources & search the web.** Takes ~20-60 s.
3. **Review.**
   - *Which business is yours?* appears when the web search finds one or more matches. Nothing from the web is used until you pick (or choose "none of these").
   - *Your sources disagree* appears when two sources give different phone/email/address/hours/prices. Pick one, or keep all.
   - *We couldn't fully read some sources.* Social sites that block bots show a paste box; paste the bio/contact text and it is read like any other source.
   - *We couldn't find these.* Missing phone/email/hours/etc: answer, or skip (skipped items just don't appear).
   - Remove any fact; each shows its source. "Needs your check" lists AI claims whose quote could not be found in the source; they stay off the site unless you confirm.
4. **Generate website**, then edit each section, **↻ Regenerate** one section (optionally with an instruction like "shorter"), reorder/remove/add sections, change theme.
5. **Publish** gives `/s/{slug}`. Publishing snapshots the draft; later edits go live only when you press *Publish changes*. *Unpublish* takes it offline.

## Edge cases handled

| Situation | Behaviour |
|---|---|
| Several businesses with the same name | Web results are listed as separate candidates with address/phone/source; the owner picks. Auto-selected only if a single result matches a link or phone the owner already gave. |
| Sources disagree (two phone numbers) | Conflict card showing each value, its source and quote. Formatting differences (`+91 98765-43210` vs `098765 43210`) are not treated as conflicts. |
| Social sites block scraping (login wall, 403, JS-only) | Source is marked *blocked*/*partial* (only public preview tags are used); the UI asks the owner to paste the text. |
| AI claims something the source doesn't say | Quote + digit/email verification; failures become *unverified* and never reach the site unless confirmed. |
| AI embellishes copy ("15 years", "award-winning") | `GroundingGuard` flags numbers, emails, links and boast phrases not present in facts; publish is blocked until fixed. |
| Not enough information | Questions are asked; sections with no supporting facts are simply not generated. |
| Scanned PDF / photographed price list | Read through Gemini vision; photos that are documents are never shown publicly, other photos go to the gallery. |
| Malicious links (SSRF) | Only public hosts are fetched; redirects are re-validated hop by hop. |

## Tests

```bash
php artisan test
```
`tests/Feature/BuilderFlowTest.php` runs the full pipeline with the network faked (ambiguous businesses, conflicting phones, blocked site, hallucinated fact, boasting copy, draft-vs-published isolation, SSRF).

## Project map

```
app/Services/Ai/GeminiClient.php       Gemini REST wrapper (key from env only)
app/Services/Ingest/                   FileIngestor · UrlFetcher · WebSearcher
app/Services/Facts/                    FactCatalog · FactService (conflicts, blockers) · FactExtractor (quote verification)
app/Services/Analyzer.php              step 1 orchestration
app/Services/Site/                     SiteGenerator · GroundingGuard
app/Http/Controllers/                  ProjectController · SectionController · SiteController
resources/views/                       home · project/{start,review,edit} · site (public template)
database/migrations/                   projects · sources · facts · sections
```

MySQL tables: `projects` (inputs, candidates, theme, slug, published snapshot), `sources` (every file/link/search with status and extracted text), `facts` (key/label/value + source + quote + status), `sections` (editable draft content + warnings).
