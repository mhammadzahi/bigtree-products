Add IndexNow to bigtree.ae. After each production deploy, tell Bing, Yandex, Seznam, Naver and Yep (the IndexNow engines; Bing's index also feeds ChatGPT search and Copilot) which pages changed, so they recrawl them within minutes instead of waiting for the sitemap. bigtree-group.com and shop.bigtree-group.com already do this.

Read `CLAUDE.md` and `AI_GUIDELINES.md` first. Your memory notes from the last tasks apply as well: run `npm run build && npm run smoke:prod` before calling any routing change done.

## How the site changes, and so when to ping

Pages change only when a release is deployed. The sitemap (`src/app/sitemap.ts`) already gives every URL a `lastmod`: the date of the last git commit that changed its sources (`src/lib/last-modified.ts`). All 26 URLs on the live sitemap have one today. So the ping belongs in the deploy, not in the app: there are no page-request hooks and no timers.

## What to build

1. **Key file.**
   - Key: `c03f8a54a085bede208bf504394dd956`. It's public by design; the file only proves ownership.
   - Serve `/c03f8a54a085bede208bf504394dd956.txt` as `text/plain; charset=utf-8`, with the key as its only content.
   - It must answer 200 with no `trailingSlash` redirect and not be touched by `src/proxy.ts`.
   - Keep the key in one constant shared by the route (or the public file) and the script.
   - Add the URL to `npm run smoke:prod`.
2. **`scripts/indexnow.mjs`** (plain Node, no new dependencies):
   - Fetch `https://bigtree.ae/sitemap.xml` and read every `<loc>` with its `<lastmod>`.
   - Before submitting, check that the key file on the public origin returns exactly the key. If it doesn't, exit without submitting.
   - Load a state file with one entry per URL: the lastmod last submitted. Submit only new URLs and URLs whose lastmod changed. With no state file, submit all of them (the first run).
   - URLs that dropped out of the sitemap since the last run are submitted once too, so engines see the 404 or redirect.
   - POST to `https://api.indexnow.org/indexnow` with JSON `{host: "bigtree.ae", key, keyLocation: "https://bigtree.ae/<key>.txt", urlList}`, header `Content-Type: application/json; charset=utf-8`, at most 10,000 URLs per request, with a 15-second timeout.
   - On 200 or 202, write the new state atomically (temp file, then rename). On any other response, or a network error, keep the old state so the next deploy retries.
   - Log one line: how many URLs were sent, the response status, and up to 5 sample URLs.
   - Run only when `SITE_ENV=production` and the sitemap's host is `bigtree.ae`.
   - Accept `--dry-run`: print what it would send and change nothing.
   - Only page URLs from the sitemap are submitted. Never submit the `.md` versions, the agent files (`AGENTS.md`, `llms-full.txt`, …) or `/api/`; they are noindex or not pages.
3. **Deploy hook** in `deploy_bt_portal.sh`:
   - Run the script after the new release is live: after `activate_release`'s health check passes and after nginx is set up or reloaded, in both places the script activates a release (the update path and the full setup path).
   - Run it as the app's system user, with the production env file loaded.
   - Store the state outside the release folders so it survives releases, for example `$BASE/shared/indexnow-state.json`, owned by the app user. Create the folder if it's missing.
   - **A failed ping must never fail or roll back a deploy.** Log a warning and continue.
   - Add a `--no-indexnow` flag, or an env switch, to skip it.
4. **Tests.** Add Vitest unit tests for the pure parts:
   - sitemap parsing;
   - the diff against the state (new, changed, removed, unchanged);
   - chunking;
   - the production and host guard;
   - state left unchanged on a failed response.

   Keep the network out of unit tests: inject `fetch`.

## Don't

- Don't ping from `next build`, `next start`, the proxy or any request handler.
- Don't add a cron job.
- Don't submit staging or preview URLs.
- Don't change robots.txt.

## Verify, then report

1. Run `npm run check`, `npm run build` and `npm run smoke:prod`; the smoke test must include the key file.
2. Run `node scripts/indexnow.mjs --dry-run` against the live sitemap. It should list all 26 URLs as "first run", because no state file exists locally. Don't do a real submission from your machine.
3. Run `bash -n deploy_bt_portal.sh`, and show the exact lines where the hook runs.

Don't commit, push or deploy. Report the files changed, the dry-run output, and anything you couldn't confirm.

After I deploy, the first real run submits all 26 URLs. Later deploys submit only the pages whose sources changed.
