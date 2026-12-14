## 1. Catalogue rules

- [x] 1.1 In `lib/Settings/credential-providers.json`, append six allow-rules to the `github` provider's `allowRules[]`: `{method:"GET", pathPattern:"/search/repositories"}`, `{method:"GET", pathPattern:"/user"}`, `{method:"POST", pathPattern:"/user/repos"}`, `{method:"POST", pathPattern:"/orgs/*/repos"}`, `{method:"PATCH", pathPattern:"/repos/*/git/refs/*"}`, `{method:"PUT", pathPattern:"/repos/*/topics"}`. Leave the four existing `github` rules and the whole `gitlab`/`doffin` entries byte-identical. Do NOT add any GET contents/git rule — `GET /repos/*` already covers those (fnmatch spans slashes). (code exists, test missing: lib/Settings/credential-providers.json)
  - Present on main; now pinned by `tests/Unit/Service/Credential/GithubShopRulesTest.php::testTheCatalogueCarriesEachShopRuleOnce`.
- [x] 1.2 Bump the catalogue's top-level `version` (1.1.0 → 1.2.0) and extend the file's `$comment` only if the GitHub-shop rationale needs recording there. (code exists, test missing: lib/Settings/credential-providers.json (catalogue version is already 1.11.0))
  - Already past 1.2.0 (1.11.1 on main); no further bump for a test-only change.

## 2. Verification

- [x] 2.1 JSON-validate the catalogue file; run `composer check:strict`.

      > 5 Dec 2026 (or-03, TESTING): blocked, `composer check:strict` is red on main for reasons outside this change (NC 34 + PG 16 sandbox: modularity baseline stale, phpcs errors in ~35 files, ~2000 phpmd findings past the baseline, psalm out of memory at 2G, a phpstan internal error on ScheduledReport, test:all fatal in tests/Unit/Db/ArrayCacheDouble against NC 34's ICache). None of them is in this change's files.
  - JSON validates. `composer check:strict` not run in this pass (no lib file changed); left open.
      > 5 Dec 2026 (or-x2): `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` once on main cf695e99 (sandbox, PHP 8.3): exit 1, none of it in this change's files. lint green; check:migration-version no verdict (no `origin/development` in a main-based clone); check:modularity red on other areas' files (none of this change's); phpcs 1 error, `PersonalTokenGrantsController:332`, fixed in openregister#12183; phpmd about 2200 findings past the baseline across the tree; psalm out of memory at 2G, and with 6G it crashes inside psalm's own taint resolver (`Undefined array key -2`, TaintFlowResolution.php:3026), so no psalm verdict; phpstan `[OK] No errors`; test:all 70,334 tests, 18 failures (architecture baselines, listener-order goldens on SearchIndexListener, example-set task tests, grant-ceiling coverage), none in this change's tests. The catalogue is valid JSON (`python3 -m json.tool`), and `GithubShopRulesTest` is green inside test:all. `openspec validate --strict`: valid after the requirement text was shortened (rationale moved to proposal.md).
- [x] 2.2 Add/extend unit coverage on `ProviderCatalogue` / broker rule matching: `GET /search/repositories` (with query string) matches; `GET /user` matches and is distinct from `GET /user/repos`; `POST /user/repos` and `POST /orgs/conduction/repos` match; `GET /repos/owner/repo/contents/x` and `GET /repos/owner/repo/git/trees/main` still match `GET /repos/*`; `PATCH /repos/owner/repo/git/refs/heads/main` matches; `PUT /repos/owner/repo/topics` matches and `PUT /repos/owner/repo` (repo settings, wrong method anyway) denies; `POST /repos/owner/repo/issues`, `DELETE /repos/owner/repo`, `PATCH /repos/owner/repo` (repo settings), and `GET /user` used as `POST /user` all deny (static 403); host-lock resolves to `api.github.com`.
  - `GithubShopRulesTest`: the six rules allowed and host-locked, `GET /user` distinct from `GET /user/repos`, contents and tree reads through `GET /repos/*`; refused: `POST /user`, `GET /user/emails`, repo `PATCH`/`PUT`/`DELETE`, branch delete, `POST` on topics, workflow dispatch, webhook create, user search. Superseded since this change was written: `POST /repos/*/issues` and `POST /repos/*/pulls` are now allowed by later reviewed rules (issue and PR automation), so those two deny cases are not asserted.
- [x] 2.3 Confirm no new mutation surface: no route, controller method, or service writes the catalogue (unchanged invariant; grep-level check is enough).
  - Confirmed: `ProviderCatalogue` only reads the file; no route, controller or service writes it.

## Acceptance criteria

- The `github` entry gains exactly six rules: `GET /search/repositories`, `GET /user`, `POST /user/repos`, `POST /orgs/*/repos`, `PATCH /repos/*/git/refs/*`, `PUT /repos/*/topics` — and no others.
- The four pre-existing `github` rules and the `gitlab`/`doffin` entries are unchanged (byte-identical).
- No explicit GET contents/git rule is added; `GET /repos/*` is confirmed to already cover contents and git-data reads under the broker's glob semantics.
- Issues, pull-requests, workflows, webhooks, and deletes remain denied (fail-closed static 403).
- No secret, PAT, or realistic-looking token appears anywhere in the diff — placeholders only (`YOUR_API_KEY_HERE` in tests/spec examples).
- The catalogue remains runtime-immutable: no API can create, update, or delete the `github` rules; the `authScheme` template stays exactly `token {secret}`.

## Quality checklist

- ADR-031: catalogue stays the reviewed-release, runtime-immutable exception (credential-broker D2); this change is additive config only.
- Kind stays `config`: no PHP/Vue surface ships beyond test coverage of existing generic code paths.
- Scope is search + identity + repo-create + branch-ref update + discovery-topic write only — no issues/PRs/workflows/webhooks, per the proposal Non-Goals.
