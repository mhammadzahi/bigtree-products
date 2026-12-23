In production, every page `.md` URL on https://bigtree.ae returns `500 Internal Server Error` (21 bytes, no content type). That covers all 26, for example `/ar/insights/outdoor-furniture-and-lighting.md`. Markdown requested with `Accept: text/markdown` on a page fails the same way.

The agent files (`/AGENTS.md`, `/agents.md`, `/auth.md`, `/sitemap.md`, `/ai.txt`, `/llms-full.txt`, `/.well-known/security.txt`) and the `.md` 404s work.

Fix it in the deployed commit (c06b07f) as described below. Your local tests passed because they didn't run the app the way production does.

## Root cause (reproduced and confirmed)

Production runs `next start --hostname 127.0.0.1 --port 3000` (see `deploy_bt_portal.sh`). nginx forwards `Host: bigtree.ae` and `X-Forwarded-Proto: https`. Then:

1. `src/proxy.ts` builds the rewrite target with `new URL("/md/…", request.url)`. Inside the proxy, Next.js normalises the host `127.0.0.1` to `localhost`, so the target is `https://localhost:3000/md/contact`.
2. `node_modules/next/dist/server/lib/router-utils/resolve-routes.js` relativises `x-middleware-rewrite` against the server's own URL, which is `https://127.0.0.1:3000/…`. The protocol comes from `X-Forwarded-Proto` and the host from `--hostname`. The origins differ, so Next.js treats the rewrite as external and proxies it over the network.
3. With `X-Forwarded-Proto: https`, that fetch speaks TLS to the plain-HTTP port: `Failed to proxy https://localhost:3000/md/contact Error: write EPROTO … wrong version number`, which becomes the 500.
4. Without that header, the same self-fetch returns a 308 to `/md/contact/`.

`npm run start` with no `--hostname` makes both sides `localhost`, which is why it worked locally.

## Fix (built and tested on a copy of c06b07f)

Don't use `NextResponse.rewrite` in the proxy. The proxy keeps every decision: which `.md` paths are pages, the 404s, and the Accept ranking. It hands the target to a `beforeFiles` rewrite in `next.config.ts` through a request header. Config rewrites are path-based, so the origin issue can't arise. The proxy also removes the header when a client sends it, so nobody can make a page serve another page's Markdown.

Apply this diff, adapting comments and naming to the repo's style. Use one shared constant for the header name if the build allows importing it into `next.config.ts`; otherwise keep the literal in both places with a comment.

```diff
--- a/src/proxy.ts
+++ b/src/proxy.ts
@@ -24,8 +24,21 @@
   agentFilePaths.sitemap,
 ]);
 
-const markdownRoute = (mdPath: string, request: NextRequest) =>
-  new URL(`/md${mdPath.slice(0, -".md".length)}`, request.url);
+/**
+ * Hands the request to next.config.ts, whose beforeFiles rewrite sends it to
+ * /md/<target>/. A proxy rewrite (NextResponse.rewrite) is not used: behind
+ * nginx, with `next start --hostname 127.0.0.1`, Next.js normalises the
+ * proxy's URL host to "localhost", sees a different origin and fetches the
+ * URL as an external one, which fails (500).
+ */
+export const MARKDOWN_TARGET_HEADER = "x-bt-markdown-target";
+const markdownRoute = (mdPath: string, request: NextRequest, init?: ResponseInit) => {
+  const headers = new Headers(request.headers);
+  headers.set(MARKDOWN_TARGET_HEADER, mdPath.slice(1, -".md".length));
+  const res = NextResponse.next({ request: { headers } });
+  new Headers(init?.headers).forEach((v, k) => res.headers.set(k, v));
+  return res;
+};
 
 const notFound = () => agentFileResponse(notFoundMarkdown(), "markdown", { status: 404 });
 
@@ -34,7 +47,7 @@
   if (pathname.endsWith(".md")) {
     if (agentFiles.has(pathname)) return NextResponse.next();
     return pageForMarkdownPath(pathname)
-      ? NextResponse.rewrite(markdownRoute(pathname, request))
+      ? markdownRoute(pathname, request)
       : notFound();
   }
   if (pathname.startsWith("/md/")) return notFound();
@@ -42,9 +55,13 @@
   const isRead = request.method === "GET" || request.method === "HEAD";
   if (isRead && isLive(pathname) && prefersMarkdown(request.headers.get("accept") ?? "")) {
     const { locale, path } = splitLocale(pathname);
-    return NextResponse.rewrite(markdownRoute(markdownPath(path, locale), request), {
-      headers: { Vary: "Accept" },
-    });
+    return markdownRoute(markdownPath(path, locale), request, { headers: { Vary: "Accept" } });
+  }
+  // Only this proxy may set the hand-off header: drop one sent by a client.
+  if (request.headers.has(MARKDOWN_TARGET_HEADER)) {
+    const headers = new Headers(request.headers);
+    headers.delete(MARKDOWN_TARGET_HEADER);
+    return NextResponse.next({ request: { headers } });
   }
   return NextResponse.next();
 }
@@ -60,5 +77,7 @@
       source: "/:path((?!api/|admin/|_next/).+/)",
       has: [{ type: "header", key: "accept", value: ".*text/markdown.*" }],
     },
+    // Any request carrying the hand-off header, so a client-sent one is removed.
+    { source: "/:path*", has: [{ type: "header", key: "x-bt-markdown-target" }] },
   ],
 };
--- a/next.config.ts
+++ b/next.config.ts
@@ -56,11 +56,21 @@
     ];
   },
   async rewrites() {
-    return [
+    return {
+      beforeFiles: [
+        // Page Markdown: src/proxy.ts picks the page and sets this header.
+        {
+          source: "/:path*",
+          has: [{ type: "header", key: "x-bt-markdown-target", value: "(?<mdtarget>.+)" }],
+          destination: "/md/:mdtarget/",
+        },
+      ],
+      afterFiles: [
       // One agent guide, at both spellings (one route folder, so case-insensitive
       // file systems never see two). Page .md URLs are routed in src/proxy.ts.
       { source: "/agents.md", destination: "/AGENTS.md" },
-    ];
+      ],
+    };
   },
```

Also update the comments that say page `.md` URLs are rewritten in the proxy: the `proxy.ts` header comment, the `agents.md` rewrite comment, and the `app/md/[...slug]/route.ts` comment.

## What the copy showed after the fix

Run with `next start --hostname 127.0.0.1` and nginx's headers:
- All 26 page `.md` URLs return 200 `text/markdown`, with the canonical `Link` and `X-Robots-Tag: noindex, follow`.
- `/nope.md` and `/md/contact/` return 404 Markdown.
- The 7 agent files are unchanged (200).
- `Accept: text/markdown` on `/`, `/ar/` and `/contact/` returns the Markdown with `Vary: Accept`.
- `Accept: text/html, text/markdown;q=0.5` and a normal browser `Accept` header still get the prerendered HTML (`x-nextjs-cache: HIT`).
- A client-sent `x-bt-markdown-target` header is ignored on page, `.md` and Accept-negotiated requests.

## Tests and checks

1. Add a regression test or script that starts the **production** build exactly the way `deploy_bt_portal.sh` does: `SITE_ENV=production NODE_ENV=production next start --hostname 127.0.0.1 --port <free port>`. It sends nginx's headers (`Host: bigtree.ae`, `X-Forwarded-Host: bigtree.ae`, `X-Forwarded-Proto: https`, `X-Forwarded-For`, `X-Real-IP`) and asserts the following:
   - Every page `.md` from the page registry returns 200 `text/markdown`, in both locales.
   - `Accept: text/markdown` on `/` and `/ar/` returns Markdown with `Vary` including `Accept`.
   - A browser `Accept` header returns HTML.
   - Unknown `.md` and `/md/…` return 404.
   - A spoofed `x-bt-markdown-target` header changes nothing.

   If it can't run inside `vitest run`, add it as an npm script (for example `npm run smoke:prod`) and say so.
2. Run `npm run check` and `npm run build`.
3. Don't commit, push or deploy. Report the files changed and the results.

## Your open questions from last time

- **nginx `Vary: Accept` on HTML pages:** not needed. nginx doesn't cache, the site isn't behind a CDN, and the Markdown responses already send `Vary: Accept`. Leave nginx unchanged.
- **Frontmatter:** keep `url` as the `.md` address and `canonical` as the HTML page.
- **Arabic sentence** "النموذج متاح على صفحة الويب": keep it. It will be reviewed by a native speaker with the rest of the Arabic copy.
