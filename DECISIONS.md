# DECISIONS

## Key choices

**1. A fact layer between sources and the website.**
The AI never writes a site straight from raw material. Step one extracts *atomic facts* (`phone`, `price`, `service`…), each with its source and the verbatim quote it came from. Step two builds the site from confirmed facts only. This makes "never invent" enforceable (and auditable) instead of a prompt-level hope, and it is where disagreements, ambiguity and gaps become visible to the owner.

**2. Verify the model, don't trust it.**
After extraction, the quote must exist in the source text, and digits (phones, prices, years) or emails in the value must appear in the source. Failures become `unverified` and are excluded until the owner confirms. Machine-readable data (JSON-LD, `tel:`, `mailto:`) is turned into facts deterministically, with no model involved.

**3. Hard sections vs copy sections.**
Contact, hours, prices, gallery and testimonials are assembled directly from facts. The AI only writes hero, about and service blurbs. A `GroundingGuard` then flags numbers, emails, links and boast phrases (years, "best", "award-winning", "certified"…) that no fact supports; flagged sections block publishing until the owner edits or regenerates them. Manual saves clear the flag (the owner is vouching for their own text).

**4. Ask, don't pick.**
- Same-name businesses: web search returns *candidates*; the owner chooses. Auto-select only when exactly one candidate matches a link/phone the owner already supplied.
- Disagreeing sources: shown side by side with their quotes, never auto-resolved. Values are compared after normalisation (digits-only phones, lowercase emails) so formatting differences don't create false conflicts.
- Missing data: asked for, or skipped; skipped means the section is omitted.

**5. Blocked sites degrade gracefully.**
Instagram/Facebook/LinkedIn/Maps usually return login walls. We read only public preview tags, mark the source *blocked/partial*, and let the owner paste the text, which flows through the same extraction and verification. We deliberately do not try to bypass blocks (headless browsers, proxies, login cookies): it's fragile, against those sites' terms, and the paste fallback is reliable.

**6. Gemini for everything AI.**
One free-tier provider covers text, vision/OCR for scanned PDFs and price-list photos, and Google Search grounding for the web search, so the app needs one key and no separate search API. The key comes from `.env` only.

**7. Draft/publish split with a snapshot.**
Editing works on `sections`; publishing writes an immutable JSON snapshot that `/s/{slug}` serves. Owners can keep editing without changing the live site, and unpublishing is instant.

**8. Boring, dependable plumbing.**
Laravel + Blade + Tailwind CDN, no JS build step. File sessions/cache and a `sync` queue so there are no extra tables or workers to run; analysis runs inside the request behind a progress overlay. Edit link = unguessable project UUID (no accounts), kept in the session list on the home page. Uploaded documents are private; only non-document photos are served publicly.

## What I cut (and why)

- **User accounts/auth.** The project UUID acts as the private edit link. Fine for a prototype; anyone with the link can edit it.
- **Background jobs / live progress.** Analysis is synchronous (≈20-60 s). A queue + polling UI is the first thing to add for slow sources.
- **Google Places API / real GMB reading.** Google blocks scraping Maps pages, so a pasted Maps link is mostly a hint. Web search grounding finds listings, and Places API (with a key) would be the proper data source.
- **Headless-browser scraping** for JS-only sites (see choice 5).
- **DOCX/XLSX parsing.** PDF, TXT/CSV/MD and images only.
- **Per-section image picking, custom domains, multi-page sites, SEO sitemap, i18n.** Single-page output only.
- **Rate-limit/abuse protection** on the public form and on AI calls (the free tier has tight limits; retries with backoff are in place).
- **Mobile-polish passes** on the editor (the generated public site is responsive; the editor is desktop-first).

## What's next

1. Queue the analysis with progress streaming, and cache fetched pages.
2. Places API + website crawler (sitemap-aware, a few pages deep) for richer facts.
3. Per-fact confidence + "why this was flagged" UI, and a diff view when re-running analysis.
4. Image selection/cropping, logo extraction, more templates, AI section suggestions based on business category.
5. Accounts, custom domains and one-click hosting on a wildcard subdomain.
6. Evaluation harness: a set of messy fixture businesses with known ground truth, to measure invented-fact rate across models and prompts.
