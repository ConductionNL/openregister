# Lane hub-keepiq-passwork-finish-1219: finish the Passwork → keepiq sync up to the pilot

Goal (Ruben 19 Dec 2026): Conduction moves its company passwords from passwork.me to keepiq on cloud.conduction.nl. The backend and browser-side crypto are merged; the screens are not.

## State on 19 Dec
- keepiq `openspec/changes/passwork-sync/`: open tasks are 1.1 (real recordings), 1.2 (boards), 4.2 (`PassworkSyncDialog.vue` + admin section), 4.3 (l10n), 5.1 (admin docs), 5.2 (pilot), 5.3 (archive). Code: `lib/Controller/PassworkSync{,Admin}Controller.php`, `lib/Service/Passwork/*`, `src/sync/passwork/{client,crypto,mapper,runner}.js`, `src/store/modules/passworkSync.js`.
- integriq `openspec/changes/passwork-source/`: open tasks are 1.2, 2.1c and 4.2. Read tasks.md for their text.
- Board sources: `KqPassworkSync.dc.html` and `KqAdminPasswork.dc.html` in the design-system repo (screens-src/zuiddrecht). Check they are published on identity.conduction.nl/screens. Publish them if they are not.

## Passwork facts (v7 API)
`/api/v1/vaults`, `/folders`, `/items`, `/items/{id}/attachment/{attachmentId}`, `POST /api/v1/items/export`. Bearer access token plus refresh token (`/api/v1/sessions/refresh`); `Passwork-MasterKeyHash` header when client-side encryption is on; `X-Response-Format: raw`. Values are AES-CBC and decrypted only in the browser with the master key (PBKDF2), which never reaches the server. The reference client is `passwork-python` (github.com/passwork-europe/passwork-python). JSON and CSV exports carry no attachments, so attachments come through the API.

## Do
1. integriq 1.2, 2.1c and 4.2, then keepiq 1.2, 4.2, 4.3 and 5.1, built to the boards. The dialog must handle: no API access on the account (a clear message, with JSON export import as the fallback path), a wrong master key, an expired token, and partial failure (a resumable run with per-item status).
2. Playwright for the dialog against the synthetic fixtures. PHPUnit and vitest for anything new.
3. Leave 1.1 and 5.2. They need Ruben's real vault, and the laptop does them. Write in FOR-RUBEN exactly what he has to click for 1.1 (recordings) and 5.2 (pilot).

Finished when keepiq 1.2/4.2/4.3/5.1 and integriq 1.2/2.1c/4.2 are merged into main. Then create accounts/done/hub-keepiq-passwork-finish-1219.

## Rules (apply to every hub-migration lane)
- Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md. App repos: base `main`, branch `feature/<lane>`, small PRs, `Refs #n` never `Closes`. Commits as Ruben van der Linde; no Co-Authored-By, Signed-off-by or Assisted-by trailers. Kill processes by PID only.
- Never read, print, log or commit credential files or token values (`~/.jira-migration.env`, `.npmrc`, `*.env`, keychains). You get no real Passwork, Jira, Tempo, GitHub-App or e-Boekhouden credentials: build against fixtures and dry runs. A real run is Ruben's, from the laptop, after he approves your dry-run report.
- Client data never leaves private repos. Public app repos get generic code and generic config only: no client names, people, amounts or issue text from the Jira dump, not even in tests, fixtures, PR bodies or COORDINATOR-QUEUE.md.
- Code is generic and named by what it does (an issue-tracker sync, an accounting source), never by a customer or procedure. Spec first (opsx change in the owning repo), then build. A new screen needs a drawn board on identity.conduction.nl/screens first; if none exists, draw it before building the screen.
- Verify per CLAUDE.md: diff check while building, the full suite once before pushing. Do not fix inherited findings.
- You may take several runs. Push what you reach, and log where you stopped in `accounts/app-state/<lane>.md`. Hand back each PR as `READY <repo>#<pr> <lane> <one line>` in COORDINATOR-QUEUE.md. Put anything that needs Ruben in accounts/FOR-RUBEN.md under `## <lane>`.
