# Lane or-dependabot-alerts-1222: close openregister's open Dependabot alerts (Ruben, 22 Dec 2026)

Read accounts/WORKER.md first. Repository ConductionNL/openregister, base `main`, branch `feature/fix-dependabot-alerts-1222`. PR to main, non-draft, no `[skip ci]`, `MERGE PLEASE` in the body; never merge it yourself. Commits: Conventional Commits, no trailers of any kind. Own clone; kill processes by PID only.

## The alerts (25 open on 22 Dec 2026, all npm; list them yourself with `gh api "repos/ConductionNL/openregister/dependabot/alerts?state=open&per_page=100"`)
- `docs/package-lock.json` (Docusaurus site, not shipped), 18 alerts: websocket-driver (1 critical, 7 high; fixed in 0.8.3), dompurify (fixed 3.5.0), http-proxy-middleware (fixed 2.0.12), css-what (fixed 8.1.0), katex (fixed 0.18.2).
- `tests/integration/package-lock.json`, 3 alerts: @faker-js/faker (high, fixed 10.5.0, a major bump: check helpers.fake callers in the Newman/integration scripts), node-forge (fixed 1.4.4), csv-parse (fixed 7.0.2).
- root `package-lock.json`, 6 alerts: minimatch (fixed 11.0.8), glob (fixed 14.0.6), elliptic (no patched version, transitive).

## Work
1. Dependabot PR #16610 (glob 14.0.4 to 14.0.9) is open: fold it into your branch or supersede it, and say which in the PR body (close it with a comment pointing at yours if superseded).
2. Raise each package to its patched version with the smallest change: `npm update <pkg>` inside the right folder, or an `overrides` entry in that folder's package.json when a parent pins it. Never `npm audit fix --force`.
3. TRAP (cost three PRs: #13166, #14051, #14304): the root lockfile must keep glob's own nested `node_modules/glob/node_modules/minimatch` entry, or `npm ci` on npm 11 rejects it. After touching the root lockfile run `npx -y npm@11 ci` in a clean checkout and confirm exit 0.
4. elliptic has no fix: find which dependency pulls it in (`npm ls elliptic`). If it can be dropped or replaced with a small change, do it; otherwise write one `QUESTION or-dependabot-alerts-1222` line in COORDINATOR-QUEUE.md proposing a dismissal with the reason (dev-only path or not reachable). Do not dismiss alerts yourself.

## Verify (once, before push)
- Root: `npm ci` (npm 11 as above), `npm run build`, `npm run lint`, `npx vitest run`.
- docs/: `npm ci && npm run build`.
- tests/integration/: `npm ci`, and run one Newman collection that uses faker if a stack is available; otherwise grep faker usages and confirm the APIs still exist in 10.5.
- `npm audit --omit=dev` and `npm audit` in each of the three folders: report before and after counts in the PR body.
No PHP changes, so no check:strict.

## Hand back
Append `<UTC> or-dependabot-alerts-1222 (pool <worker>) READY openregister#<pr> <sha> (alerts before -> after, elliptic outcome)` to accounts/COORDINATOR-QUEUE.md, then say finished. Alerts close themselves when the PR lands on main; if any remain open after the merge, list them in that line.
