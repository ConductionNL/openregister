# Lane hub-jira-scrub-github-writer-1219: scrub Jira issues and write them to GitHub (dry run only)

Goal (Ruben 19 Dec 2026): move Conduction's Jira issues to the right GitHub repos, guaranteed free of secrets, certificates and confidential client data. Ruben chose: **redact, then human review**. Every hit becomes `[REDACTED:<type>]`, a flagged issue is held on a review list, and nothing is pushed until Ruben approves the dry-run report. Secrets that are found go on a rotation list.

Repository: **ConductionNL/jira-migration** (PRIVATE), base `main`. The dump is in `raw/` (issues, issues-archived, issues-live-missed). The routing is in `classifier/` (147 tests, PII: BSN with 11-proef, IBAN, email, phone, postcode, birthdate) with output in `reports/routing-manifest.csv`. Plan: `05-migration-plan.md`, `03-deep-inventory.md` §9, `HANDOFF.md`. Earlier decisions: GitHub gets OPEN work-tracking issues only, closed ones stay in the backup archive, Conduction-internal ones go to a private repo, comments are folded into the issue body, and attachments NEVER go to GitHub (link them to their Nextcloud location instead).

## Build
1. **A scrub stage** (`scrubber/`, run before the writer, with tests):
   - Secrets: gitleaks' default rule set (call the `gitleaks` binary on stdin, or port its rules) plus generic `password=` / `wachtwoord:` / connection strings / Basic-auth URLs / JWTs / high-entropy tokens.
   - Certificates and keys: PEM blocks (`-----BEGIN ...-----`), PKCS12 and base64 DER blobs, SSH keys.
   - Client data: the existing PII classifier, plus names of persons, and client and customer names from `raw/tempo-customers.json` and `raw/tempo-accounts.json`, wherever the target repo is public.
   - Run it over summary, description, folded comments, and also the issue key, labels and component names.
   - Output: the redacted text, and `reports/scrub-review.csv` (issue key, field, type, a SHA-256 fingerprint of the match, and context with the match already redacted). Never write the matched value itself to any file, log or report.
   - `reports/rotation-list.md`: per secret type and the system it belongs to (if that can be identified), the issue keys and fingerprints. No values.
2. **A GitHub writer** (`writer/`, with tests):
   - **`--dry-run` is the default.** A live run needs `--live --approved-report <sha256 of the approved dry-run report>`.
   - Map project to repo from the routing manifest.
   - Make it idempotent with a progress file or SQLite keyed on the Jira key, written BEFORE each POST.
   - Label the issues `jira-import`, and end each body with `Migrated from Jira <KEY>`.
   - Never post an issue that has an unreviewed scrub hit.
   - Respect the shared 5,000/h REST quota (Ruben's) by throttling to at most 1,500/h.
3. **An incremental dump**: the dump stops on 24 Aug 2026 and Jira is about to be cancelled. Add `python -m importer dump --since <date>` for issues, comments, changelogs and Tempo worklogs. Probe `GET /rest/api/3/myself` first: an expired token answers 404 and an empty search, not 401. `search` is 410, so use `search/jql`. Do not run it yourself. Ruben runs it from the laptop.
4. Produce the dry-run report `reports/github-dryrun.md`: per repo, issue counts, held-for-review counts and a sample of 5 rendered redacted bodies.

Finished when scrubber, writer and incremental dump are merged and the dry-run report is committed. Then write in FOR-RUBEN what he approves and the exact commands to run. Create accounts/done/hub-jira-scrub-github-writer-1219.

## Rules (apply to every hub-migration lane)
- Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md. App repos: base `main`, branch `feature/<lane>`, small PRs, `Refs #n` never `Closes`. Commits as Ruben van der Linde; no Co-Authored-By, Signed-off-by or Assisted-by trailers. Kill processes by PID only.
- Never read, print, log or commit credential files or token values (`~/.jira-migration.env`, `.npmrc`, `*.env`, keychains). You get no real Passwork, Jira, Tempo, GitHub-App or e-Boekhouden credentials: build against fixtures and dry runs. A real run is Ruben's, from the laptop, after he approves your dry-run report.
- Client data never leaves private repos. Public app repos get generic code and generic config only: no client names, people, amounts or issue text from the Jira dump, not even in tests, fixtures, PR bodies or COORDINATOR-QUEUE.md.
- Code is generic and named by what it does (an issue-tracker sync, an accounting source), never by a customer or procedure. Spec first (opsx change in the owning repo), then build. A new screen needs a drawn board on identity.conduction.nl/screens first; if none exists, draw it before building the screen.
- Verify per CLAUDE.md: diff check while building, the full suite once before pushing. Do not fix inherited findings.
- You may take several runs. Push what you reach, and log where you stopped in `accounts/app-state/<lane>.md`. Hand back each PR as `READY <repo>#<pr> <lane> <one line>` in COORDINATOR-QUEUE.md. Put anything that needs Ruben in accounts/FOR-RUBEN.md under `## <lane>`.
