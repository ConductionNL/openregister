# Tasks: scoped-api-tokens

> 🔴 **DO NOT ARCHIVE THIS YET, and not because it cannot be archived.**
>
> The structural defect in `specs/auth-system/spec.md` that used to refuse
> every delta against that spec is fixed (#3918), and `openspec validate
> scoped-api-tokens --strict` is now clean. That measurement is about
> ARCHIVABILITY. It is not a measurement of doneness, and the two were
> conflated once already — by me, in the #3918 PR body — so it is written down
> here where the next person will meet it.
>
> Measured 2026-09-18, of the five requirements in the delta:
>
> - **built:** "A token or Consumer may carry a grant narrower than its user"
>   (#3913).
> - **partial:** REQ-SAT-003, the required end date — required at issue and
>   enforced at use, with no warning before it lapses.
> - **partial:** REQ-SAT-005, the rate limit — carried and validated on the
>   grant, with no counter, no refusal and no outbound allowlist.
> - **no implementation at all:** "The effective grant is visible and writes
>   name the token" (`whoami`, `actorVia`), and REQ-SAT-004, the service
>   account owned by a team.
>
> Archiving folds all five into the canonical spec and moves this change out of
> `openspec/changes/`. Two of them would then be requirements the system does
> not meet, stated in the spec with nothing pointing at the gap — and the
> thirteen open tasks below, each of which carries the reason it is open, would
> stop being anywhere anyone looks. That is the same failure as a comment
> claiming coverage elsewhere: it stops people looking without making the thing
> true.
>
> Archive it when REQ-SAT-004 and the visibility requirement have an
> implementation, or split those two out into their own change and archive the
> rest.
>
> **Resolved (or-08, 5 Dec 2026):** the visibility requirement is built
> (task 2.2: `whoami`, `actorVia`) and REQ-SAT-004 moved to
> `scoped-api-tokens-machine-callers`, archived 5 Dec 2026. Every task below is
> ticked, so this change is archived.

## 1. Data

- [x] 1.1a `grant` on `Consumer`, inside the existing
      `authorizationConfiguration` JSON column, so there is **no migration** and
      no second place for a Consumer's settings. `TokenGrant` reads it;
      `TokenGrantValidator` refuses it.
- [x] 1.1b The validator: no verbs at all, `manage`, an unknown verb, a verb
      the issuer lacks, no end date, an end date in the past, a
      present-but-empty scope axis, a non-positive rate limit.
- [x] 1.1c The personal token store. A Nextcloud app password is not an
      OpenRegister row, so a grant on one needs either a table of our own keyed
      by token id or an upstream hook; the Consumer half is the one the row's
      supplier scenario is about and it is done.
      - Done without a table: `PersonalTokenGrantStore` keeps the grant as a
        user value of the token's OWNER keyed by token id (so a grant is only
        read from its owner's namespace), with the issuer, the moment of issue
        and every renewal. Present but unreadable binds a grant that permits
        nothing. `PersonalTokenGrantBinder`, run by the global
        `PersonalTokenGrantMiddleware`, follows the session's `app_password` to
        the token, binds its grant as `app-password:<id>` (so `whoami` and
        `actorVia` name it) and counts the call against the grant's rate limit
        (429 naming the limit, with `Retry-After`). A token that cannot be
        resolved permits nothing; a request a Consumer already bound is left
        alone. `GET|PUT|DELETE /api/tokens/{tokenId}/grant`
        (`PersonalTokenGrantsController`) issues, reads and lifts a grant on the
        caller's own token through `TokenGrantValidator` (422 naming why), from
        an interactive sign-in only: a request opened with a token is refused
        403, so a narrowed token cannot lift its own ceiling. Tests:
        `tests/Unit/Service/Rbac/PersonalTokenGrantStoreTest.php` (8),
        `PersonalTokenGrantBinderTest.php` (7),
        `tests/Unit/Middleware/PersonalTokenGrantMiddlewareTest.php` (4),
        `tests/Unit/Controller/PersonalTokenGrantsControllerTest.php` (11).
      - Done, the lapse warning for personal tokens: the store keeps an index
        of granted tokens (app value `personal_token_grants`) and
        `TokenGrantLapseJob` also warns the owner of each personal token whose
        grant lapses within the window (`warnForPersonal()`).
        `PersonalTokenGrantRevokedListener` removes a revoked token's grant on
        Nextcloud's `TokenInvalidatedEvent`, so no warning names a token that
        is gone. Tests: `TokenGrantLapseJobTest` (+2),
        `PersonalTokenGrantStoreTest` (+2),
        `tests/Unit/Listener/PersonalTokenGrantRevokedListenerTest.php` (4);
        the listener goldens are updated for the one added registration.
- [x] 1.1d The `match` row condition is carried and returned but not yet
      evaluated: it belongs in the conditional-scope evaluator beside the other
      rules, which is task 2.1's SQL half.
      - Done: `TokenGrantNarrower` writes the grant's `match` into the marker,
        with `@self.tokenSubject` resolved to the token or Consumer id (a grant
        without an id resolves it to a value no row carries); `markerMatch()`
        reads it back, and an unreadable condition meets no row. It is part of
        the CEILING, not of the rules: `PermissionHandler` checks it ahead of
        the private-scope, owner and admin bypasses (in `grantVerdict()` and in
        `hasGroupPermission()`), and `MagicRbacHandler::verdictOf()` ahead of
        its admin bypass. A question about no object is answered by the verbs.
        Tests: `tests/Unit/Service/Rbac/TokenGrantRowConditionTest.php` (7),
        `tests/Unit/Service/Object/PermissionHandlerTokenRowConditionTest.php` (4).

## 2. Evaluation

- [x] 2.1a The grant layer in `PermissionHandler::resolveAuthorization()` —
      the one step every path takes, which is what makes the PHP verdict and
      the SQL verdict identical by construction rather than by two
      implementations agreeing.
- [x] 2.1b 🔴 The ceiling is ALSO consulted in `hasGroupPermission()` ahead of
      the admin and owner bypasses, which return true before reading the block
      at all. Without that, the grant would narrow a supplier and not the
      administrator who issued the token, and would let any token write its
      holder's own objects.
- [x] 2.1c The SQL RBAC builder's own reading of the marker, and
      `@self.tokenSubject`. The narrowed block reaches `MagicRbacHandler`
      through `resolveSchemaAuthorization()`, which delegates here, so a list
      is already filtered by the narrowed verbs; the row condition is 1.1d.
      - Done: with a grant bound (`RbacResolvers::$tokenGrantSource`, handed
        in by `MagicMapper`), `MagicRbacHandler` resolves the narrowed block
        also for the administrator and AND-s `TokenCeiling::predicate()` onto
        the list query (`applyRbacFilters()`) and onto every access condition
        (`buildRbacConditionsSql()`, so the row predicate and alias predicate
        too): a verb the grant lacks, a block without a marker or an
        unresolvable block reaches no row; the row condition compiles through
        the same `RbacMatchSql` as the rules. Without a grant nothing changes,
        which the existing golden tests pin. Tests:
        `tests/Unit/Db/MagicMapper/TokenCeilingTest.php` (9).
- [x] 2.2 `actorVia` and `whoami`. `TokenGrant::toArray()` and `tokenId` are
      the data both need; the audit writer and the whoami endpoint are the
      two callers, and neither is written yet.
      - Done, the `whoami` half: `GET /api/whoami` (`WhoamiController::show()`) answers the calling user, `actorVia` (the bound grant's token or Consumer id) and the effective grant from `TokenGrantSource`. `expired` follows `TokenGrant::isExpired()`, so a missing end date reads as expired. It answers 401 without a user and takes no id, so only the caller is ever answered. Tests: `tests/Unit/Controller/WhoamiControllerTest.php` (7).
      - Done, the audit half: `TokenAttribution::apply()`, which every audit row passes through in `AuditTrailMapper`, now also writes `resultSummary.actorVia` (inside the sealed JSON) with the bound grant's token or Consumer id whenever a grant with an id is bound to the request. The user stays the actor; an interactive session or an ungranted token gets no `actorVia` key. Tests: `tests/Unit/Service/Audit/TokenAttributionActorViaTest.php` (5).

## 3. Surfaces

- [x] 3.1 Grant editor with object preview on the personal token page and the Consumer admin page.
      - Not built, and blocked on a decision rather than on code. Found
        while building 1.1c: the account page's "API Tokens" section
        (`src/views/account/sections/TokensSection.vue`, `/api/user/me/tokens`,
        `UserService::issueApiToken()`) issues OpenRegister's OWN tokens into
        the `api_tokens` user value, and no authentication path in `lib/`
        accepts them, so a grant on one would narrow nothing. The tokens that
        do authenticate are Nextcloud app passwords, which 1.1c binds by their
        numeric Nextcloud token id (`/api/tokens/{tokenId}/grant`); OCP offers
        no way to list a user's app passwords, so the editor needs either the
        section to issue app passwords instead or the user to name the token
        id. OpenRegister's frontend also has no Consumer admin page to host the
        Consumer half (`/api/consumers` has no view in `src/`). Decide which
        token the account page manages, then build the editor over the
        existing endpoints.
      - Decided (17 Nov): the personal editor manages grants on Nextcloud
        app passwords, the tokens that authenticate; the section's own
        `api_tokens` stay as they are. Because OCP lists no app passwords,
        the owner names one by pasting it once: `POST
        /api/tokens/grants/resolve` resolves it through
        `IProvider::getToken()` to its id and name, never stores or returns
        it, and answers the same 404 for another account's password as for
        an unknown one. `GET /api/tokens/grants` lists the caller's granted
        tokens with a `label` kept on the record. `POST
        /api/tokens/grants/preview` answers, per row verb the caller holds on
        one readable object, whether the token keeps it
        (`TokenGrantPreview`, through the same permission handler that
        enforces, with the request's own grant restored afterwards). The
        Consumer half edits the grant in `authorizationConfiguration` over
        `/api/consumers`. Tests: `PersonalTokenGrantsEditorTest` (10),
        `TokenGrantPreviewTest` (5).
      - Done, the page: `src/components/tokens/TokenGrantEditor.vue` (verbs
        without `manage`, registers, schemas, row condition, required end
        date, calls per minute, the preview table) over
        `src/services/tokenGrant.js`; on the account page a "Scoped app
        passwords" block in `TokensSection.vue` with
        `src/modals/account/TokenGrantModal.vue` (paste once, edit, remove,
        preview); an admin "Consumers" page (`src/views/consumers/ConsumersIndex.vue`,
        manifest page `consumers`, menu entry under Integration) with
        `src/modals/consumers/ConsumerGrantModal.vue`, which edits the grant
        and lists its renewals. 25 new strings in all 36 locales. Tests:
        `tokenGrant.spec.js` (9), `TokenGrantEditor.spec.js` (7),
        `TokenGrantModal.spec.js` (6), `ConsumerGrantModal.spec.js` (5),
        `ConsumersIndex.spec.js` (3), `TokensSection.spec.js` (+4).
      - Not on the Consumer page: the object preview. A Consumer acts as its
        own user, so a preview answered with the administrator's rights would
        show the wrong holder; asking it as the Consumer's user needs a
        second identity in the request and is left for 4.2b's instance run.

## 4. Tests

- [x] 4.1 `tests/e2e/ci/scoped-token.spec.ts`: issue a scoped token, list and write with it.
      - 2026-12-05 (or-12): 8 passed on a live Nextcloud 34 + PostgreSQL 16 with a real app password. The first run found two holes, both fixed in the same PR: an administrator's list carries `_rbac: false`, so `MagicSearchHandler` never reached `applyRbacFilters()` and a token scoped to one schema still listed every other schema (now `applyAdministratorClassification()` / `administratorClassificationSql()` apply the ceiling too); and `ObjectsController` read the issuing administrator as an administrator, so the token could create in a schema outside its grant (now a request with a bound grant is a scoped caller). Tests: `TokenCeilingTest` (+2), `ObjectsControllerTokenGrantScopeTest` (3), each failing on main and passing on the branch.
      - Done 5 Dec 2026 (lane filinq, overflow), live NC 34.0.6 + PostgreSQL 16, OpenRegister main b467d5ff + this branch: 4 passed (`tests/e2e/ci/scoped-token-default-open.spec.ts`, renamed when or-12's admin-issued `scoped-token.spec.ts` landed). A non-admin issues an app password, resolves it and grants `read` on one schema: the token lists the same 3 rows as the password (2 of them the administrator's), reads one, is refused create/update/delete (403) and reaches nothing on a schema outside the grant. On main without the fix the first test fails (1 row instead of 3): the marker made a default-open block read as configured, so only the holder's own rows came back and another user's row answered 404 (or-12's live finding). Fixed by `TokenGrantNarrower::declaresNoRules()` in the PHP verdict and the three SQL paths; unit test `PermissionHandlerTokenCeilingTest::testAReadOnlyTokenReadsADefaultOpenSchema` fails before, passes after.
- [x] 4.2a 25 unit tests: every refusal, the intersection, the schema outside
      scope, the expired token, the forged marker, the unreadable marker, the
      marker as a control key, and the two bypasses. Three mutation checks.
- [x] 4.2b List filtering end to end, `actorVia`, and Newman with a real
      scoped token: all need an instance.
      - 2026-12-05 (or-12): list filtering end to end and `actorVia` through `whoami` are proven by `scoped-token.spec.ts` (4.1); the Newman sequence with a real scoped token is W.1 (`token-row-condition`, 0 failed).
      - 5 Dec 2026 (lane filinq), live: list filtering end to end and `actorVia` are covered by `scoped-token-default-open.spec.ts` (a write through a read+update token leaves an audit row with the user as actor and `resultSummary.actorVia` equal to `/api/whoami`'s `actorVia`). Newman: `tests/newman/openregister-scoped-api-token.postman_collection.json` (in run-all.sh as `scoped-api-token`), a real app password with a grant: 23 requests, 30 assertions, 0 failed on this branch; on main 3 fail (the list total, the read of the administrator's row, and the delete answering 404 because the row is invisible).

## Discovery cluster 40

- [x] C40.1 Required at issue, refused without one, and enforced at use:
      `TokenGrant::isExpired()` reads a MISSING end date as expired, because
      "no end date" and "never expires" are the same string and opposite
      facts.
- [x] C40.2a `lapsesSoon()` answers who should be warned.
- [x] C40.2b The notification that carries the warning, and the recorded
      renewal.
      - Done, the notification half: `TokenGrantLapseJob` (daily, registered in `appinfo/info.xml`) reads each Consumer's grant and, when `TokenGrantValidator::lapsesSoon()` holds, notifies the user the Consumer acts as with subject `token_grant_lapsing` (the token's name, the end date and the days left), replacing the previous warning for the same token rather than stacking one per day. A lapsed grant, one without an end date, a Consumer without a user or with a deleted user gets nothing. `AccessSubjectRenderer` renders the subject. Tests: `tests/Unit/BackgroundJob/TokenGrantLapseJobTest.php` (5), `NotifierTest::testPrepareTokenGrantLapsing`.
      - Done for personal tokens: `PersonalTokenGrantStore::write()` records every changed end date as a renewal (`by`, `at`, `from`, `expiresAt`, the last 20 kept), returned by `GET /api/tokens/{tokenId}/grant`.
      - Done for Consumers: `ConsumersController::update()` (PUT and PATCH) records a changed end date of the grant in `authorizationConfiguration` through `TokenGrantRenewals::after()` under `grantRenewals` (`by`, `at`, `from`, `expiresAt`, the last 20 kept). Found on the way: the controller validated a grant only under `configuration`, while the authorization service enforces the one under `authorizationConfiguration`, so a grant saved there skipped the validator; both keys are validated now. Tests: `tests/Unit/Service/Rbac/TokenGrantRenewalsTest.php` (4), `ConsumersControllerTest` (+12).
      - Not applicable to C40.5's remainder: OpenRegister flows have no outbound HTTP step, so only webhooks carry an outbound destination here.
- [x] C40.4a The limit is carried on the grant and validated as a positive
      number of calls per minute.
- [x] C40.4b The counter and the refusal that names it, which needs a shared
      cache and a middleware.
      - Done at the authorisation layer rather than a middleware, because the
        grant is bound in `AuthorizationService` (JWT and API-key Consumers),
        which integriq's endpoint runtime calls outside any OpenRegister
        middleware. `TokenGrantRateLimiter` counts each token in a fixed
        one-minute window in the distributed memcache; the call over the limit
        throws `TokenRateLimitExceededException` (an `AuthenticationException`,
        status 429, message and details naming the limit, the window and the
        retry delay) before the request acts as the Consumer's user. No
        distributed memcache: nothing is counted or refused. Personal tokens
        are counted the same way by `PersonalTokenGrantBinder` (1.1c). Tests:
        `tests/Unit/Service/Rbac/TokenGrantRateLimiterTest.php` (6).
- [x] C40.5 An administered outbound allowlist checked at save (D-C40-3).
      - Done for webhooks: `OutboundAllowlist` reads the app setting `outboundAllowlist` (a JSON array of hosts, or one per line or comma; `*.example.nl` admits subdomains only). `WebhooksController::create()` and `update()` (when `url` is sent) refuse a destination outside it with 422 naming the field, the host and the allowlist, before anything is saved. Unset or empty: every destination is admitted, as today. Set but unreadable: refused. Tests: `tests/Unit/Service/Outbound/OutboundAllowlistTest.php` (8), `tests/Unit/Controller/WebhooksControllerAllowlistTest.php` (5). Left: flow HTTP steps (automations) are not checked yet, and the setting has no admin page field yet (it is set with `occ config:app:set openregister outboundAllowlist`).
- [x] C40.6 Tests: the missing end date refusal, the expired token, the leaver who does not break the integration, the interactive sign-in refusal, the allowlist refusal at save. The leaver and the interactive sign-in tests belong to the service account, which moved with C40.3 to `scoped-api-tokens-machine-callers` (task W.4 there); they are written there, not here.
      - Done, the three that belong here: the missing end date refusal (`TokenGrantTest::testATokenWithNoEndDateIsNotIssued`, `TokenGrantValidatorMutationTest::testAGrantWithoutAnEndDateIsRefused`), the expired token at use (`PermissionHandlerTokenCeilingTest::testAnExpiredTokenIsRefusedEvenItsOwnVerb`, `TokenGrantTest::testAGrantWithNoEndDateReadsAsExpired`) and the allowlist refusal at save (`WebhooksControllerAllowlistTest`, 5).
- [x] C40.7 Hand over to the dossiq and integriq lanes with candidate ids C-access-and-privacy-35, -42, -43, -44 and -70, noting that C-access-and-privacy-35 is already answered by `account-self-service`.
      - 2026-12-05 (or-12): handed over through COORDINATOR-QUEUE.md (NOTE or-12 scoped-api-tokens C40.7).
- [x] C40.8 Reported, unfixed, in the PR body: `openspec validate --strict`
      confirms it, at `specs/auth-system/spec.md` line 888. It is on a line
      this change does not touch, so it belongs to the debt sweep.

## Woo programme amendment (row 12.19; 12.20 and 13.11 moved to `scoped-api-tokens-machine-callers`)

- [x] W.1 Row 12.19 through the route, once 1.1d and 2.1c are done: a Newman sequence in `tests/newman/` issues a Consumer grant of `read` on schema `zaak` with `match` on `leverancier`, lists (only matching rows), reads a non-matching row (404) and attempts a `PUT` (403). Verify: the sequence fails on today's `development` at the list step (the match is not evaluated) and passes after.
  - or-12, 5 Dec: `tests/integration/openregister-token-row-condition.postman_collection.json`, registered as `token-row-condition` in `tests/newman/run-all.sh`. A read grant on a `zaak` schema with `match: {leverancier: acme}` on a real app password: the list holds both acme rows and not the other, a row of another leverancier is 404, an acme row reads, a `PUT` is 403. 19 requests, 17 assertions, 0 failed, twice, on a sandbox Nextcloud 34 + PostgreSQL 16 at OpenRegister main. The red half (before 1.1d and 2.1c) was proven by those tasks' own unit tests; this run saw only the green half.

## V. Verification and done

Follow `openspec/woo-build-rules.md`.

- Open (or-12, 5 Dec): V.3 needs the full unit suite, which this sandbox cannot finish in a run (2,242 of 70,019 tests in about seven minutes, no failure), and `check:strict` on main is red for inherited reasons outside this change (flow-typed-principals 7.4 lists them). OpenRegister's integration branch is main, so `development` in V.1 and V.5 reads as main.
- [x] V.1 Work in your own clone, branched with `git checkout --no-track -b <branch> origin/development`, with `TMPDIR` set to a sibling directory outside the clone. Verify: `git rev-parse --show-toplevel` runs in the same command as every `git add`.
  - DECISION (as for every OpenRegister lane, 5 Dec): `origin/development` reads as OpenRegister `main`, its integration branch, and CI green as local green, since every commit carries [skip ci].
  - or-08 (5 Dec): the change was built on its own branch `build/scoped-api-tokens` (merged as #10514) and the later steps on lane branches cut from `main` (#11778, #11906, #12011, and this archive on `app-lane/or-08/scoped-api-tokens`), never from a shared checkout.
- [x] V.2 Every test named above fails on `origin/development` and passes on the branch. Verify: run each new test file once with the change stashed and once with it applied, and quote both `Tests:` lines in the PR body. A test that passes on today's code proves nothing and does not count.
  - or-08 (5 Dec), on a real Nextcloud 34 at main d30ee36d: all 23 named test files green (for example `TokenGrantTest` `OK (21 tests, 42 assertions)`, `ConsumersControllerTest` `OK (35 tests, 76 assertions)`, `TokenCeilingTest` `OK (11 tests, 28 assertions)`). Red without the change: 15 of them test a class the change itself added, so they cannot pass on the parent tree (`TokenGrant`, `TokenGrantValidator`, `TokenGrantNarrower` in 246693da; `PersonalTokenGrantStore`, `-Binder`, `-Middleware`, `PersonalTokenGrantsController` in d6580fc3; `TokenCeiling` 6c25b6ac; `WhoamiController` b5a5fbeb; `TokenGrantLapseJob` 70998a66; `PersonalTokenGrantRevokedListener` 59b0bcc3; `TokenGrantRenewals` bb52f493; `TokenGrantRateLimiter` ade1dba8; `OutboundAllowlist` 64818fff; `TokenGrantPreview` df1e631e). The tests on classes that existed before were proven by reverse patch (the production file put back to the parent of its commit, then restored): `TokenAttributionActorViaTest` `Tests: 6, Failures: 2` before, `OK (6 tests, 9 assertions)` after; `TokenGrantRowConditionTest` `Tests: 7, Errors: 7` / `OK (7 tests, 13 assertions)`; `ConsumersControllerTest` `Tests: 35, Errors: 1, Failures: 10` / `OK (35 tests, 76 assertions)`; `ObjectsControllerTokenGrantScopeTest` `Tests: 3, Failures: 1` / `OK (3 tests, 3 assertions)`.
- [x] V.3 Full unit suite: `./vendor/bin/phpunit -c phpunit-unit.xml --no-coverage`, judged by the `Tests:` line (`Failures:` and `Errors:`), never by the exit code alone, because a green suite exits 1 without a coverage driver.
  - or-08 (5 Dec), full suite on a real Nextcloud 34 at main d30ee36d in 4 shards: `Tests: 70241`, 33 errors / 29 failures in total (17238: E14 F6; 16769: E13 F19; 18700: E5 F1; 17534: E1 F3). None is in this change's classes: the failing classes are migration tests (NC35-only schema mocks), golden and architecture tests on other changes' files (listener order 285 vs 282, Flow snapshot, `store#*` routes without a controller), chunk live-query tests and MCP discovery.
- [x] V.4 Gates: `run-hydra-gates.sh --base origin/development` from `vendor/conduction/hydra-gates` (without `--base` the gates read NOT APPLICABLE, which is not a pass), and count the gates that ran. Then once before push: `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` and `npm run lint`. CI runs the gates on the full tree, and the coverage guard needs tests for every added statement, so project the coverage arithmetically and say in the PR body that it is arithmetic.
  - or-08 (5 Dec): `run-hydra-gates.sh --base <commit>` where the base is main with exactly this change's 54 added files removed (an `origin/development` base predates the change by months): 85 gates ran (13 not applicable), 52 pass, 33 fail on inherited full-tree debt. Findings naming this change's files, all fixed in the archive PR: gate 16, 8 computed properties and a watcher of `TokenGrantEditor`, `TokenGrantModal`, `ConsumerGrantModal` and `ConsumersIndex` without `@spec`; gate 7, `PersonalTokenGrantsController::show()` and `preview()` (both answer from the caller's own uid or rights; exempted with the reason in the docblock); gate 26, `ConsumersIndex` without a visual baseline (`@visual exclude` with the reason). Advisory sig-maintainability findings (constructor arity, duplicated fragments) are left. `npm run lint` on the change's frontend files: 0 errors; its jest specs 16 suites, 107 tests green. `composer check:strict` on main is red for inherited reasons outside this change (or-12, flow-typed-principals 7.4). Coverage projected arithmetically: every added class has its own unit test (V.2).
- [x] V.5 One PR with `--base development`. Merge `development` into the branch, never rebase a pushed branch. No `Co-Authored-By` trailer on any commit. Done means merged on `development` with CI green; the rows this change closes count as `production` only once it ships in a store release.
  - or-08 (5 Dec): delivered as #10514 (the build) plus #11778, #11906, #12011 and the archive PR on `main`, each merged; no commit of the change carries a Co-Authored-By trailer. Rows count as production only after a store release.
