# build-core-b: build Notes, Tables and Deck from the merged design-system build maps

Repo: ConductionNL/thematiq, base main. One feature branch and one PR per app (feature/build-<app>), non-draft only when done and green locally.

## Source
For each app: `screens-src/conduction/<App>App.buildmap.md` and the boards `conduction-<prefix>*` (light and Dark) on ConductionNL/design-system main. The boards are WCAG clean and drawn on the real Nextcloud 35 markup; Ruben approved them (16 Dec).

## How (same rules as env-core-apps-conformance; read that prompt's verification section and the Talk PR thematiq#3512 as the worked example)
- A per-app sheet `css/workplace-apps/<appid>.css` loaded only on that app's pages (add the app to `LayoutStylesheets::APP_LAYERS`, extend `tests/vitest/workplaceApps.spec.js`), token-driven, in the SHARED layer so every set gets it (never `css/token-overrides/conduction-new.css`). Dark via the token flip, as in spreed.css.
- Sandbox: Nextcloud 35 with the app installed from its GitHub release (the App Store download host is refused in the sandbox), seeded with realistic content (20+ items).
- Done = per board a pixel diff (real page at board size vs board, pixelmatch 0.1) in the PR body, every difference over 2 px fixed or explained as content; axe on the real page light and dark; contract tests; `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` and `npm run lint` once before marking ready.
- Other build lanes add their own app to APP_LAYERS and the spec list at the same time: merge main before the PR and keep both sides (a one-line conflict).
- Hand back: `READY thematiq#N <sha8> <app>: diff table in body` in COORDINATOR-QUEUE.md.

## Apps in this lane, in order
1. Notes (Nt*, Notes 6.1, #1548). 2. Tables (Tl*, #1550). 3. Deck (Dk*, Deck 1.19, #1551).

## NEXT (coordinator, 17 Dec 11:50Z): Settings, then Mail
Notes, Tables and Deck are merged (beta.5). This lane now takes two apps off build-core-c so they run in parallel:
1. **Settings**: continue thematiq#3519 (feature/ branch of build-core-c, draft). Read build-core-c's 18:39Z note in COORDINATOR-QUEUE.md first: on NC 35 `/settings/user` is "Profile & contact" with different markup than SettingsApp.buildmap.md, so measure the real NC35 DOM and amend the map where it differs (design-system PR from a `feature/` head). Same sandbox recipe as build-core-c 04:48Z (ENV-INSTALL, sqlite, copy thematiq into apps/).
2. **Mail**: build-core-c's plan says a live mailbox comes first: set up a local IMAP/SMTP (e.g. a greenmail or dovecot container in the sandbox), seed messages matching the Mail boards, then build `css/workplace-apps/mail.css` from MailApp.buildmap.md.
Rules as above. Every sheet PR re-records tests/Unit/fixtures/golden/css-parser-declarations.golden.json; when it conflicts, take main's file and re-record with THEMATIQ_GOLDEN_RECORD=1 on the merged tree. Write READY <pr> <sha8> per app.
