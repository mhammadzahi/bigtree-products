Add AI-agent files to bigtree.ae, the BigTree UAE portal (this repo). The site has no shop, no prices, no customer accounts and no public API. Agents should be able to understand what the site offers, how to send a project enquiry, and what they must not do. /llms.txt already exists in `public/llms.txt`; keep it and extend it.

Before writing code, read `CLAUDE.md` and `AI_GUIDELINES.md`. Also read the Next.js 16 guides in `node_modules/next/dist/docs/` for route handlers, the metadata API (`alternates.types`), `headers()` in next.config, and `proxy.ts` if you do Part C. This Next.js version differs from what you may know.

## What the live site has today (scanned 2026-12-18)

- 26 indexable URLs: 13 pages in English and the same 13 in Arabic under `/ar/`. They come from `indexablePages` in `src/config/pages.ts` and feed `src/app/sitemap.ts`.
- Already in place:
  - meta description, Open Graph, hreflang and a single h1;
  - Organization, WebSite and FAQPage JSON-LD;
  - `src/app/robots.txt` allows every crawler except `/admin/` and `/api/`;
  - AI crawlers (GPTBot, ClaudeBot) get 200.
- Every one of these returns 404: `/AGENTS.md`, `/agents.md`, `/auth.md`, `/ai.txt`, `/sitemap.md`, `/llms-full.txt`, `/index.md` and the other page `.md` URLs, `/.well-known/security.txt`.
- `Accept: text/markdown` on `/` returns HTML.
- Hosting:
  - nginx proxies everything to Next.js; only `/.well-known/acme-challenge/` is handled by nginx itself;
  - `trailingSlash: true` is set in `next.config.ts`;
  - pages are prerendered (`x-nextjs-cache: HIT`).

## Rules

1. **One source of truth.** Build every file from the same modules the pages and `llms.txt` already use: `src/config/site.ts` (contact details, addresses, URLs), `src/config/pages.ts`, `insights.ts`, `furniture.ts`, `materials.ts`, `sectors.ts`, the page copy modules, and `src/lib/seo.ts`. Don't hand-copy text that will drift. Don't fetch the site's own HTML at runtime.
2. **Facts only from the repo.** `site.ts` says values set to `null` are unconfirmed: never fill them in or guess. Never state, estimate or imply a price.
   - Describe the Project estimator exactly as its page does. Don't publish anything from `src/config/estimator-prices.ts` that the page itself does not show publicly.
3. **Leave the repo-root `AGENTS.md` alone.** It is the coding-agent file that `next dev` regenerates. The public `/AGENTS.md` is a separate file or route.
4. **Keep the static output.** Every new file must render at build time, as `sitemap.ts` and `robots.txt` do. Don't make existing pages dynamic, and don't change their HTML apart from the head links listed below.
5. **Arabic.** Every page-level output covers both locales. Keep the Arabic text exactly as the copy modules have it.
6. **Headers.**
   - `.md` → `Content-Type: text/markdown; charset=utf-8`
   - `.txt` → `text/plain; charset=utf-8`
   - The agent files and page `.md` versions also send `X-Robots-Tag: noindex, follow`, so they never compete with the HTML pages in search.
   - Each page `.md` sends `Link: <html url>; rel="canonical"`.
   - Each URL must answer **200 directly, with no 308 redirect** from `trailingSlash`. Test every one.
7. **Tests.** Add Vitest tests in the style of `src/lib/seo.test.ts`. They must check that each file carries the contact details from `site.ts`, that every indexable page appears in `sitemap.md` and has a `.md` version in both locales, that no price appears in any output, and that `llms.txt` links to every new file.

## Part A: files to add

1. **`/AGENTS.md` and `/agents.md`** (same content), guidance for AI agents:
   - What BigTree UAE is: the UAE and GCC project-sales portal of BigTree Group, for hotels, restaurants and offices, serving architects, interior designers, procurement teams and contractors.
   - What agents can use it for.
   - Prices are not published; quotations are given per project.
   - How to enquire: WhatsApp, phone, email and the contact form, with the details from `site.ts`. Each form enquiry receives a reference number.
   - What the CAD and 3D request form and the Project estimator do.
   - The full product catalogue is on bigtree-group.com, and its `/AGENTS.md` and `/llms.txt` cover products.
   - Arabic versions live under `/ar/`.
   - Rules:
     - never quote prices;
     - don't submit any form for a person without their explicit request and review (the forms are protected by Turnstile);
     - don't call `/api/`;
     - keep request rates modest.
   - Links to `/llms.txt`, `/llms-full.txt`, `/sitemap.md`, `/auth.md` and `/.well-known/security.txt`.
2. **`/auth.md`**, in Markdown:
   - Nothing on the site needs a sign-in, and there are no customer accounts.
   - Enquiries need no account.
   - `/admin/` and `/api/` are not for agents.
   - The site offers no agent API, MCP server or OAuth.
3. **`/ai.txt`**, in Spawning ai.txt format. BigTree has decided to allow AI training (same decision as bigtree-group.com and shop.bigtree-group.com on 2026-12-18):
   - A comment header naming the site, saying that AI dataset and training use is allowed, and giving the contact email from `site.ts`.
   - Then:
     ```
     User-Agent: *
     Allow: /
     Disallow: /admin/
     Disallow: /api/
     ```
4. **`/.well-known/security.txt`** (RFC 9116):
   - `Contact: mailto:` + the email from `site.ts`
   - `Expires: 2027-12-18T00:00:00Z`
   - `Preferred-Languages: en, ar`
   - `Canonical: https://bigtree.ae/.well-known/security.txt`
5. **`/sitemap.md`**: every indexable page in both languages, grouped as the site's navigation is. Each entry has its title, its HTML URL and its `.md` URL, plus a line pointing to `/sitemap.xml` and `/llms.txt`.
6. **`/llms-full.txt`**: the long version of `llms.txt`.
   - It covers the same sections, plus the full text of each English page (home, commercial furniture and its three sector pages, materials, insights and each guide, CAD and 3D files, project estimator, contact), including the FAQ questions and answers that are on the pages.
   - Then a short section listing the Arabic URLs.
   - Assemble it from the copy and config modules (rule 1), not by hand.

## Part B: Markdown versions of pages

- Serve a `.md` version of every indexable page in both locales: `/index.md`, `/ar/index.md`, `/commercial-furniture.md`, `/ar/commercial-furniture.md`, `/insights/how-to-brief-a-project-quotation.md`, and so on. Use the path without its trailing slash, plus `.md`.
- Each file starts with YAML frontmatter: `title`, `description`, `url`, `canonical`, `language` (`en-AE` / `ar-AE`), `alternate` (the other language's `.md` URL), `last_modified` (from `src/lib/last-modified.ts`; leave it out when unknown), and `author: BigTree Group`.
- Then the page as clean Markdown: one `#` title, sections, lists, FAQ and links. Leave out navigation, the footer and scripts.
- Use one route handler (or one generator) that reads the page registry, so a new page gets its `.md` automatically. Unknown `.md` paths answer 404 (a short Markdown "not found" with links to `/sitemap.md` is fine).
- Add `<link rel="alternate" type="text/markdown" href="…md">` to every page's head through the metadata API (`alternates.types`), in both locales.
- Add a `Link: <https://bigtree.ae/llms.txt>; rel="describedby"; type="text/plain"` response header on HTML pages through `headers()` in `next.config.ts`. Keep the existing security headers unchanged.

## Part C (optional, only if it is safe): Accept negotiation

When a request to a page sends an `Accept` header that ranks `text/markdown` above `text/html`, answer with that page's Markdown and send `Vary: Accept`.

- Do this in `proxy.ts` with a rewrite to the Part B handler, and add `Vary: Accept` to the HTML responses as well.
- Do it only if the pages stay prerendered, ordinary browser requests are unaffected, and the extra latency is negligible. Measure before and after.
- If any of that fails, skip Part C and tell me why; Parts A and B already cover the `.md` route.

## Part D: llms.txt

In `public/llms.txt`, add a `## For AI assistants & agents` section before `## Optional`. It links `/AGENTS.md`, `/llms-full.txt`, `/sitemap.md`, `/auth.md`, `/ai.txt` and the `.md` pattern, with two or three example links. Add one line saying prices are never published and enquiries go to the contact details above. Leave the rest of the file unchanged, and update `seo.test.ts` only where the new section needs it.

## Do not add

None of these exist on this site, so publishing them would be false: `openapi.json`, `/.well-known/api-catalog`, MCP server cards, WebMCP tools, OAuth metadata, A2A or `agents.json`, UCP, ACP, MPP, TDMRep, poppy.json. Don't change robots.txt rules.

## Verify, then report

1. Run `npm run check` and `npm run build`.
2. With `npm run start` (and `SITE_ENV=production` for a production-like run), use `curl -sI` and `curl -s` on every new URL, a sample of `.md` pages in both locales, and an unknown `.md` path. Check the status (200 with no redirect, or 404), `Content-Type`, `X-Robots-Tag`, `Link`, and that each body starts with Markdown or text, not `<`.
3. Check that `/` and `/ar/` still render the same HTML, with `x-nextjs-prerender` still present, and now carry the Markdown alternate link.
4. If you did Part C, run `curl -H 'Accept: text/markdown'` on `/` and `/contact/`, and a normal browser `Accept` header on the same URLs.

Don't commit, push or deploy. Report:
- the files changed;
- every URL with its status and content type;
- whether Part C was done, or why not;
- anything you couldn't confirm from the repo.

After deploying, I will rerun the same curl checks against https://bigtree.ae, including `/.well-known/security.txt` through nginx.
