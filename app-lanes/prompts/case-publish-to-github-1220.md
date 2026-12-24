# Lane case-publish-to-github-1220: publish a reviewed dossiq case as a new GitHub issue (scrubbed)

Ruben, 20 Dec 2026: all of Jira first loads into a LOCAL instance (issues → dossiq Issue cases). Ruben decides there where each issue goes, and then **the GitHub ↔ dossiq sync moves each issue to its repository**. That replaces jira-migration's direct GitHub writer as the route to GitHub. The sync today only writes back to issues that are already linked (integriq issue-tracker-sync REQ-ITS-005). It cannot create one. This lane adds that.

Repositories: ConductionNL/integriq (main), ConductionNL/dossiq (main), ConductionNL/jira-migration (PRIVATE, main).

## Build
1. **Spec delta on issue-tracker-sync** (integriq), for a new requirement "A case is published as a new issue":
   - A case with a `publishTarget` (`<owner>/<repo>`, or `private:<repo>`, or `archive` meaning never publish) and the status "ready to publish" can be published by an admin, with a flow action "Publish to GitHub" that has bulk support.
   - integriq creates the issue (title, body, labels; folded comments in the body; a footer with the external key), stores issueNummer and issueUrl on the case, and from then on the existing two-way sync applies.
   - Idempotent: a case that is already linked is never published twice.
   - It goes through the GitHub App connection (lane integriq-github-app-connection-1220) and the same request budget.
   - Dry run lists the planned issues.
2. **Outbound content guard** (integriq, generic, named by what it does):
   - It runs on every publish and blocks it on a hit.
   - It checks gitleaks-style secret rules, PEM, keys and certificates, and connection strings or Basic-auth URLs.
   - It checks personal data: BSN with 11-proef, IBAN, email, phone, postcode, birthdate. Port the rules and tests from jira-migration `scrubber/` and `classifier/`.
   - It also checks an admin-maintained denylist (client and person names), stored in a register, never in code.
   - Hits replace the match with `[REDACTED:<type>]` in a proposed body, and set the case to "needs review". A reviewer approves the redacted version, and only then is it published.
   - It never logs the matched value, only its type and a fingerprint.
3. **dossiq:** `publishTarget` and the review statuses on the conduction-issues package, a "Publish to GitHub" action, and a filter view "ready to publish / needs review".
4. **jira-migration:** the issues pipeline fills `publishTarget` with the routing proposal from `reports/routing-manifest.csv` (open work-tracking issues go to their repo, Conduction-internal ones to `private:<repo>`, closed ones to `archive`), so Ruben reviews proposals instead of starting empty.
5. Tests: PHPUnit for the guard and publish, Newman for the publish flow against recorded GitHub fixtures, Playwright for the action. Never publish to a real ConductionNL repo in tests.

Finished when the spec is archived and all PRs are merged. Then create accounts/done/case-publish-to-github-1220.

Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md. No Co-Authored-By, Signed-off-by or Assisted-by trailers. Kill processes by PID only. No client data in public repos (fixtures are synthetic). Hand back as `READY <repo>#<pr> case-publish-to-github-1220`.
