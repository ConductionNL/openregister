# Lane portal-signed-in-load-1222: no blank page after sign-in, and no blocked call

Repo: ConductionNL/portaliq (base `main`). Live: https://mijn.conduction.nl/ (cloud.conduction.nl behind the mijn-portals Cloudflare Worker; portaliq 0.3.0-beta.28, OpenRegister 2.2.0-beta.5, pipelinq 0.6.0-beta.11). One PR, ready as soon as green.

## Measured (22 Dec, headless Chrome 1440x900, test account signing in on mijn.conduction.nl)
1. After pressing Inloggen the page is a plain blue screen for about 6 s before the dashboard draws (no spinner, no text, no skeleton). Ruben asked earlier for no layout flashes on load (A5); an empty screen for 6 s reads as broken.
2. The browser console shows, on every signed-in load: `Connecting to 'https://cloud.conduction.nl/ocs/v2.php/cloud/user?format=json' violates the following Content Security Policy directive: "connect-src 'self' blob: cloud.conduction.nl:3478 wss://cloud.conduction.nl https://nominatim.openstreetmap.org"`. Something in the site asks the instance's own address for the current user instead of a path on the page's host.
3. Earlier, on the signed-out page, a call to `/status.php` was redirected to cloud.conduction.nl and blocked by CORS (`requesttoken` header not allowed): same cause, an absolute instance address.

## Tasks
1. Find what fills those 6 s (network waterfall: which requests block the first signed-in frame) and draw the dashboard's frame (header, menu, greeting band with placeholders) at once, filling data as it arrives. Target: something meaningful on screen within 1 s of the sign-in redirect. If one slow request is the cause, report which and why.
2. Every request the site makes uses a path relative to the page's host (or the configured site base), never the instance's absolute address. Fix the cloud/user and status.php callers (likely @nextcloud/* helpers resolving generateOcsUrl/generateUrl against the instance's overwrite host; pass the site base, or use the site's own API).
3. A test for each: a node/spec test that the site's URL helper yields host-relative addresses; a timing or render-order test for the first frame if practical.

## Verify
Touched tests, `npm run lint`, `composer check:strict` once before push (COMPOSER_PROCESS_TIMEOUT=0). Render locally signed in and attach a timeline (time to first meaningful frame before/after) to the PR. Write `READY <pr>` in `accounts/lastrun/portal-signed-in-load-1222` and stop; the laptop coordinator merges, releases and deploys.

## Rules
Never rebase a pushed branch (merge origin/main). Do not add your check to the check:specs line in package.json if lane portaliq-check-specs-1222 has landed (add only your own check:<name> script); otherwise append as before. No AI trailers in commits. Kill processes by PID only.

UPDATE 22 Dec 13:00 (coordinator): #4906 was merged at 11:25Z, BEFORE your 11:39Z push of 2c0a459a (test(site): pin host-relative instance addresses). That commit is NOT on main. Open a new PR from fresh origin/main with that commit (cherry-pick it onto a new branch; do not reuse the merged branch), READY it, and I merge it. Also: the Worker now serves /status.php on the portal hosts (mijn-portals b79bc61), so your status.php NOTE is handled. After beta.31 is on cloud I measure the signed-in first frame myself and tell you the number.

UPDATE 22 Dec 15:00 (coordinator, MEASURED on cloud): portaliq 0.3.0-beta.32 (with #4906) is live. Time from pressing Inloggen until the menu (link "Berichten") is visible on mijn.conduction.nl, headless Chrome 1440x900, test account: 4 s, twice (was 6 to 7 s on beta.28/29). Your target is under 1 s, so continue task 1: find what the remaining 4 s waits on (network waterfall of the signed-in load through the Worker) and draw the frame before it. Reminder: the lost test commit 2c0a459a still needs its own PR.

UPDATE 22 Dec 15:10 (coordinator): two rules for every PR in this lane: (1) after READY, push nothing more to that branch; new work is a new branch from fresh origin/main with its own PR (a commit pushed after merge is lost: 2c0a459a on #4906, f67ba550 on #4917). (2) any register or schema change bumps the register and schema version in the same PR (beta.30 broke the commonground reload because #4886 did not). #4916 takes register 0.231.0: when it is READY, tell me, and check no other open PR claims 0.231.0.
