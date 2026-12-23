# Lane iafc-eboekhouden-followups: what the live dry run found (22 Dec 2026, priority 0)

First read `app-lanes/prompts/iafc/COMMON.md` on this branch, and follow it. integriq; PR to main.

The local dry run of `eboekhouden-pull` against Conduction's LIVE administration made 24 GET calls, all 200, and no write. It found:
1. **The session login is not in the call log.** `SessionLoginSourceCall` sends `POST /v1/session` straight through the HTTP client without a CallLog row, so an audit can't see it or count it. Log every login and logout as a CallLog row: method, path, status and duration. NEVER the body, the token or the response token. Test that the token can't reach the log.
2. **The logout is skipped in a dry run** (a dry run sends no non-GET calls), so a dry run leaves an e-Boekhouden session open until it expires. A source's declared session logout (in `readOnlyAllow`, and the session-login `logout`) must also be sent in a dry run, because it ends what the dry run's own login opened. Better still: a dry run of a session-login source ends its session in a `finally`. Test it.
3. **Make the pull page size a run input** (`pageLimit` from the run's input or context, falling back to the package settings), so a dry run doesn't need pinned steps.
4. Document in the package README that cursor 0 reads the oldest mutations (a full backfill), and that the balances endpoint returns every ledger for the period, whatever the page limit.
When the PR is open and green, append to `iafc/RESULTS.md`, create `accounts/done/iafc-eboekhouden-followups`, say finished.
