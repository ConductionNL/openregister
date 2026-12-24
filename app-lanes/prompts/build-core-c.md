# build-core-c: build Contacts, Mail, Tasks and Settings from the merged design-system build maps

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
1. Contacts (Ct*, Contacts 8.10, #1552). 2. Tasks (Ta*, Tasks 0.18, #1555). 3. Settings (St*, /settings/user, /security, /theming, #1556). 4. Mail (Ml*, Mail 6, #1554): first give the sandbox a real mailbox (GreenMail or Dovecot, 20+ seeded messages), dump the real DOM and correct the build map in a small design-system PR where it differs; it was drawn from source, not a live page.

## SPLIT (coordinator, 17 Dec 11:50Z)
Settings (#3519) and Mail move to build-core-b. This lane finishes Contacts (#3514) and Tasks (#3528), then writes READY for each and its done file. Do not push to feature branches of #3519 any more.
