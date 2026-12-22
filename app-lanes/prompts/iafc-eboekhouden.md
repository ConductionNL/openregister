# Lane iafc-eboekhouden: e-Boekhouden to shillinq as a configuration package with flows (Ruben, 21 Dec 2026)

First read `app-lanes/prompts/iafc/COMMON.md` on this branch, and follow it. Every rule there applies, especially: **no provider-specific code**.

## Ruben's order
"Rebuild, after Jira and GitHub, but start now."
- Build now.
- Your PRs merge only AFTER the Jira/GitHub programme PRs. The lane `iafc-merge-train` holds them until then; say so in each PR body.

## Where it stands
- **integriq #4915** (draft, branch `feature/hub-eboekhouden-connector-1219`): a live, read-only e-Boekhouden connector for the parallel run of Conduction's books in shillinq.
  - It is written the OLD way: e-Boekhouden classes in integriq (`EBoekhoudenClient`, `EBoekhoudenSource`, `EBoekhoudenTransport`, ...), a generic `AccountingSourceInterface`, and `AccountingSourcePullRequestedEvent` for shillinq.
  - Its openspec change `accounting-source-eboekhouden` read every endpoint from the vendor's OpenAPI 3.1 document (https://api.e-boekhouden.nl/openapi/v1.json):
    - session auth: `POST/DELETE /v1/session`, token in the body;
    - paging: `limit` up to 2000;
    - filters: `id[gt]` and `date[range]`;
    - rate limit: `429` with `Retry-After`.
  - It maps ledgers (category `VW` to P, the rest to B), relations (from the detail endpoint), mutations (in id order, balanced) and balances per period, into shillinq's `AuditfileParser` exchange shape plus `sourceRef` and a content hash.
  - Its fixtures are invented values in the documented shapes.
  - Open there: which side is debit and which credit for mutation types 1-6, and the VAT split. Both are provisional and raise `sign-rule-unverified`.
- **shillinq:** spec PR #4059, "import batches from an accounting source, with reconciliation", is merged. Check whether it is built. The XAF auditfile import (`EBoekhoudenProfile`) stays for the opening balance.

## Build
1. **Design first** (integriq openspec change, replacing `accounting-source-eboekhouden`): the same capability as configuration.
   - A configuration package `configurations/eboekhouden-shillinq/`: a generic integriq source `eboekhouden-api`, plus flows on the generic nodes (source-call, source-paginate, apply-mapping, object-write with `keep`/`compare`, contract nodes).
   - Flows read ledgers, relations, mutations (cursor `id[gt]`) and period balances, and hand them to shillinq the way shillinq's #4059 spec defines: import batches plus reconciliation. Choose either object writes into shillinq's register or the typed event; justify the choice.
   - A backfill plus a nightly incremental run, read-only.
2. **Generic capabilities, only where they are missing, named by what they do:**
   - **Session login:** exchange a credential for a session token with a login call, send it as a header, renew once on 401, log out at the end. Check first whether WP5's signed-exchange / `authentication` shapes in integriq already cover it.
   - **A source that refuses any write** except its login and logout calls: a generic `readOnly` source setting, enforced in the call engine before any request is sent.
   - **429 + Retry-After:** check `retryPolicy`; add it only if it is missing.
3. **Port #4915's mapping knowledge** (ledger categories, the balanced-mutation rule, the hash for idempotence) into the package's mappings, and its fixtures into package tests. Keep the open debit/credit question visible: the package marks those mutations for review instead of guessing.
4. **shillinq side:** if the #4059 import batches from an accounting source are not built, build them (shillinq PR to its working branch, see the `main-branch` key in ConductionNL/.github `fleet-apps.json`), including reconciliation.
5. **When your package PR is open,** write "superseded by #<new>" in #4915's body and close it. Do not delete its branch.

## LIVE ADMINISTRATION: read-only is a hard requirement (Ruben, 21 Dec)
Ruben's only token is for Conduction's LIVE e-Boekhouden administration. A single write would change real books. So:
- The generic read-only source guard (Build item 2) is a security control, not a nicety:
  - It is enforced in the call engine BEFORE any request is built.
  - Only GET is allowed, plus the source's declared login and logout calls.
  - Every other method, any `requestMethod` in a flow node, and any `createMethod`/`updateMethod`/`destroyMethod` setting are refused, and the refusal is logged.
  - Tests prove that a POST, PUT, PATCH or DELETE never leaves the process, whatever the flow or the configuration says. That includes a flow edited by an admin after import.
- The package's source sets this guard. Its README says the token must be used only with the guard on.
- Your PRs never contain a real token or real data. The cloud never gets the token: it is stored only on Ruben's local :8080, as the organisation credential `eboekhouden-api-token` (provider `generic-apikey`, allowedApps integriq). Use that name as the package's `credentialRef`.
- The first live read happens on the laptop only, after the guard has merged and Ruben has said go. Write that order into the README and the PR bodies.

## Overnight, 21 Dec (Ruben: "make very sure e-boekhouden is read only")
- Open the read-only source guard as its OWN small integriq PR, first, ahead of the package.
- Its body says exactly which methods and paths pass, and how a refusal looks.
- Its tests include a flow edited after import that tries POST, PUT, PATCH and DELETE.
- The coordinator merges it only after reading the guard code itself.

## Coordinator review of the guard (integriq #5018, 22 Dec)
Approved; see the review comment on #5018. When you mark #5018 ready, the coordinator merges it. For the package: the session login and logout go through source calls listed in `readOnlyAllow`, never through an authentication exchange such as SignedJwtExchange, which posts outside CallService and is not guarded. The source ships `readOnly: true`.

## Ruben's token (never handle it yourself)
Ruben has stored the token locally (see above); there is no separate test administration. Real answers need it. Write under `## iafc-eboekhouden` in `accounts/FOR-RUBEN.md`:
- exactly what is needed: the token, which administration, and whether a test administration exists;
- that it goes into the credential broker as an ORGANISATION credential, using a script like the laptop's `github-token.sh` (token read hidden, POSTed to `/api/credentials` with `scope: organisation`, never pasted in a chat).

## Checks
COMMON.md (integriq: its single check:strict; shillinq: its own check:strict). Package tests use synthetic data only.
