> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane G12: organisation model + shared organisation page (openregister, nextcloud-vue, dossiq, pipelinq)
Gaps 1 and 2. Continue from the hand-off below (written by the local agent before the move to the cloud). Local paths map to your own clones under ~/w/; "STATE.md" means log/G12.md on this branch. Bases: openregister main, nextcloud-vue main, dossiq and pipelinq development. The cast PR openregister #11528 may still be open: do the cast data step only after it merged (check each run).

# Hand-off G12: company data model + one shared company page (gaps 1 and 2)

Lane G12, checkpointed 30 Nov 2026. Read BUILD-BRIEF.md and feasibility.md (gaps 1 and 2) first. All work is committed and
pushed; no PR is open yet. Clone each repo fresh from GitHub (ConductionNL/<repo>) and check out the branch below.

## Branches

| repo | branch | base | last commit | state |
|---|---|---|---|---|
| openregister | `feat/organisation-register-profile` | `main` | `f2e585b6545` | done, gates partly run, PR not open |
| nextcloud-vue | `feat/organisation-page-template` | `main` (nextcloud-vue now develops and releases from main, not development) | `2b06ed4351a` | done, tests green, full lint green (0 errors), PR not open |
| dossiq | `feat/organisation-register-profile` | `development` | `ea81cd2c4ae` | done, touched tests green, check:strict not run, PR not open |
| pipelinq | `feat/organisation-register-profile` | `development` | `3f683fd3078` | written, NOTHING run yet (no vendor/node_modules), needs nextcloud-vue release + lock bump |

## The design (decisions made)

1. **Model = an OpenRegister party profile, not a shared table.** OpenRegister ships
   `lib/Settings/party-profiles/registered-organisation.json`: optional properties `legalStatus`, `statutoryName`,
   `statutorySeat`, `incorporatedOn`, `registeredOn`, `deregisteredOn` (format date), `financialYearEnd` (`MM-DD`),
   `employees`, and generic sub-structures `activityCodes[] {code, description, main}`,
   `establishments[] {identifier, name, address{street, houseNumber, postcode, place, country}, main, commercial, employees, startedOn, endedOn}`,
   `officers[] {name, partyRef, role, authority, since, until, birthDate, residence}`,
   `beneficialOwners[] {name, partyRef, natureOfInterest, interestBand, since, until, nationality, countryOfResidence}`,
   `relatedOrganisations[] {name, identifier, relation, note, objectRef}`.
   A party schema declares `x-openregister-party.profile: "registered-organisation"` and copies the properties.
   `PartyAnnotationValidator` (via new `PartyProfiles` finder + `PartyProfile` comparer) warns at save time on a missing
   or mistyped property, named by path (`officers[].since`); advisory only, the annotation is never dropped.
   Why not one stored record: dossiq cases point at kvkCompany uuids, pipelinq tickets/leads at client uuids (client
   also holds persons); `nc-organisation` is the tenant, not a company; `allOf` across apps hits the instance-global
   slug trap. Apps stay joined by kvkNumber + masterEntityRef; registry-subscriptions fills registry-owned fields.
   Nothing required, no `format` added to existing properties, so adoption is a compatible schema change.
   Vocabulary (Bestuurder, Alleen/zelfstandig bevoegd, Meer dan 25 tot 50%) is free-string DATA, not code.
2. **Page = a library page template in nextcloud-vue**: `cn:organisation-detail` (`src/pageTemplates/organisationDetail.js`,
   exported as `LIBRARY_PAGE_TEMPLATES`). `expandPageTemplates` resolves a `templateRef` the manifest does not declare
   against the library (manifest template with same id wins); new list spread `"{{...param}}"` inside arrays;
   `validateManifest` accepts library ids. Also: `field-list` table column `template` (string or list, first that fills
   wins) and facts list `itemTemplate`. Required params: id, route, register, schema, title, identifierField,
   identifierLabel, legalFormField, casesList (record-list content), contactPersons (a widget definition). Optional:
   breadcrumb, headerMeta, legalStatusLabels/Colors, financialYearEndLabels, keyFacts[], headerActions[], quickActions[],
   widgets[], overviewWidgetIds[], sideCards[], tabs[]. Widget ids: org-key-facts, org-establishments, org-officers,
   org-beneficial-owners (visibleWhen beneficialOwners notEmpty), org-cases, org-related, org-history, org-panels.
3. **pipelinq** = first full adopter: `client` 1.10.0 carries the profile
   (`lib/Settings/register.d/99-zzzzzzzzzzzzzzzzzzzzzz-organisation-register-profile.json`); new page
   `OrganisationDetail` at `/organisations/:id` as a `pageInstances` entry in `src/manifest.d/90-organisation-page.json`
   (adds only contact moments side card + tab, Log contact, "Client record" link, address/e-mail facts, contact list);
   ClientDetail got header action `open-organisation` (navigate `/organisations/{objectId}`, visible for type organization).
4. **dossiq** = profile on `kvkCompany` 1.8.0 (`register.d/25-brp-kvk.json`, plus `profile` in x-openregister-party) and
   the template's register cards copied onto the EXISTING `OrganisationDetail` page (same ids/config; overview + three
   tabs; org-related in side column). Not a template instance because ~25 vitest files read the raw `src/manifest.json`
   page; migrating is a follow-up (left item 7).
5. UBO restriction is deployment config (property authorization on `beneficialOwners`), not built here.

## What is done and verified

- openregister: `PartyProfileTest` + all `tests/Unit/Service/Party` (114 tests) green; phpcs, phpmd, phpstan clean on
  the 3 changed PHP files. check:migration-version passed. Whole-tree `check:modularity` and `phpcs` are RED on files
  this change does not touch (inherited: NotificationSubscriptionMapper, EndpointService, BaseImportPlanner, a stale
  modularity baseline). psalm/phpstan/full unit were still running when stopped.
  Gotcha: locally the unit bootstrap cannot find `OCP\` classes (CI provides them). Shim: a bootstrap that does
  `$loader = require 'vendor/autoload.php'; $loader->addPsr4('OCP\\', 'vendor/nextcloud/ocp/OCP/'); $loader->addPsr4('NCU\\', 'vendor/nextcloud/ocp/NCU/'); require 'tests/bootstrap-unit.php';`
  and run `vendor/bin/phpunit -c phpunit-unit.xml --bootstrap <shim> --no-coverage`. Composer needs
  `composer install --ignore-platform-req=php-64bit --ignore-platform-req=php`.
- nextcloud-vue: `tests/pageTemplates/organisationDetail.spec.js`, `CnFieldListWidgetTemplateColumn.spec.js`,
  `CnFactsWidgetItemTemplate.spec.js`, `tests/utils/expandPageTemplates.spec.js` green; facts/field-list/validateManifest
  suites (81 files, 538 tests) green; eslint on changed files clean. Full eslint over src/ eslint/ testing/ tests/ e2e/: 0 errors, 164 warnings (inherited).
- dossiq: `BrpKvkRegisterSetsTest` (new `testKvkCompanyCarriesTheRegisteredOrganisationProfile`),
  `WooPartiesConfigurationTest` (expected annotation now includes `profile`), all `tests/Unit/Settings` green after
  that fix; vitest on every spec mentioning OrganisationDetail (37 files) green after updating 5 pinned tests
  (contactsDomain, relationPagesShape, contactPersonsTabInActions, partyOverviewCardOrder). Icon `Link` registered in
  `src/icons.js` (gate-60). Dutch labels added to l10n/nl.json, nl.js, en.json.

## What is left (in order)

1. **openregister**: run once `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` (expect inherited reds named above;
   confirm none in `lib/Service/Party/*`), open PR `--base main`, merge with `gh pr merge --admin` (fallback
   `gh api -X PUT repos/ConductionNL/openregister/pulls/<n>/merge`). Openspec change: `openspec/changes/organisation-register-profile/`.
2. **nextcloud-vue**: lint already ran green; open PR `--base main`, admin-merge. semantic-release publishes from
   main (a `feat` gives 2.273.0 or later); confirm with `npm view @conduction/nextcloud-vue version`.
   Openspec change: `openspec/changes/organisation-page-template/`.
3. **dossiq**: `composer install --ignore-platform-reqs`, `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` (read
   Failures:; no coverage driver locally makes a green run exit 1), `npm ci && npm run lint`, then PR `--base development`
   and admin-merge. Independent of the nextcloud-vue release EXCEPT the cards use `itemTemplate` (activity codes) and the
   `template` column (establishment address): until the lock is bumped those two cells render empty, nothing breaks.
   Bump `@conduction/nextcloud-vue` in package.json/package-lock to the release from step 2 in the same or a follow-up PR.
4. **pipelinq**: after step 2's release: bump `@conduction/nextcloud-vue` to that version (`npm install @conduction/nextcloud-vue@<ver>`),
   then run `npx vitest run tests/vitest/organisationRegisterProfile.spec.js`, any manifest/fragment validation tests
   (grep tests for `manifest.d` and `validateManifest`), PHP fragment checks (`composer check:strict`, it includes
   `check:fragment-required`), `npm run lint`; check the icon gate (AccountTieOutline was added to `src/icons.js`); open
   PR `--base development`, admin-merge. Openspec: `openspec/changes/organisation-register-profile-adoption/`.
   Then tick task 2.1/2.2/2.3 in openregister's change tasks.md in a follow-up.
5. **Cast data (gap 1 data)**: wait until openregister PR #11528 (`feat/example-set-kvk-cast`) is MERGED
   (`git log origin/main -- lib/Settings/example-sets/kvk.json`). Then, in a new branch from main, add to each of the 8
   cast organisations in `kvk.json` `cast.organisations[]`: `officers`, `beneficialOwners`, `establishments`,
   `activityCodes`, `legalStatus`, `financialYearEnd`, `statutorySeat`, `relatedOrganisations`, with fictional data and
   date offsets (`{{date:-21}}`) for in-demo dates. Required by the board for groenwerkbv (Groenwerk Van Dijk B.V.,
   90733105): officers Gerrit van Dijk and Mila van Dijk, role "Bestuurder", authority "Alleen/zelfstandig bevoegd",
   since the incorporation date; beneficialOwners both, natureOfInterest "Eigendom van aandelen", interestBand
   "Meer dan 25 tot 50%"; establishment 990000733101 main; relatedOrganisations: 90587214 Groenwerk Van Dijk & Zn. VOF
   (relation "voorganger"), 90148253 Notariskantoor Brinkman & Oosterveld (relation "notaris bij de oprichting").
   goudenkorst gets two establishments (990000412701 main, 990000123456 branch, Zuidersingel 41 3812KR Amersfoort).
   Use the cast addresses (no Zuiddrecht anywhere). Then the dossiq kvk set (C1) and the pipelinq kvk set (pipelinq#4435,
   C2) must copy these into kvkCompany/client objects via `{{cast:<key>.<field>}}` (check the loader substitutes
   arrays/objects for an exact-match token; if not, write them literally in the app fragments).
6. Run OpenRegister's example-set validator after step 5; keep KvK numbers/BSNs from the cast only.
7. **Follow-up (dossiq)**: make dossiq `OrganisationDetail` an instance of `cn:organisation-detail` (dossiq extras via
   widgets/sideCards/tabs params, as pipelinq does), and move the ~25 vitest files that read the raw page onto the
   expanded manifest (`expandPageTemplates` from the bumped nextcloud-vue). Then the page is literally one definition.
8. Follow-ups noted, not built: "Signalen" card (needs a list-of-signals widget or dossiq `indicators` as a field-list);
   header line "KVK-nummer · Hoofdvestiging · Bezoekadres" (use `headerMeta` per app); per-property read authorization on
   `beneficialOwners` for the UBO group (KVK: `kvk-ubo-register`) as deployment config; adding the profile fields to
   `x-openregister-registry.owned` once the KvK connector fills them; the advisory message text for a profile departure
   reuses "is invalid and was ignored (the schema is not treated as a party schema)", which is misleading for a
   departure (annotation is kept) and could get its own rule.

## What KVK configures (nothing in code is KVK-named)

- Data: officers/UBOs/establishments rows on the organisation records (example set, later the KvK connector).
- Words: the values themselves are Dutch register vocabulary; `legalStatusLabels`, `financialYearEndLabels`
  (`{"12-31": "1 januari tot en met 31 december"}`) are template params in each app's instance.
- Access: property authorization on `beneficialOwners` for its UBO group; the card hides for others.
- Layout: buildiq deltas patch the expanded page's widgets by id (`org-officers`, ...).

## Gotchas

- Two agents per clone corrupt each other: take one fresh clone per repo.
- Merge `development`/`main` into a pushed branch, never rebase (force-push hook).
- The earlier push of an openregister branch once got "pre-receive hook declined"; retry and confirm with `git ls-remote`.
- `mergeManifestDelta` merges `widgets[]` by id but REPLACES `sideColumn`, `tabs`, `fields`, `headerActions`; that is why
  the template uses `{{...param}}` spread slots instead of overrides for those.
- An optional template param that is absent drops its key; required params missing are a named expansion error and the
  page is skipped (runtime) rather than blanking the app.
- No `Co-Authored-By`, no `Signed-off-by`; `Assisted-by:` trailer is used.
