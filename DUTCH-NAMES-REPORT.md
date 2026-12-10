# Dutch names in code: fleet scan

Scanned 30 Nov 2026 on fresh shallow clones: `development` for 21 repos, `main` for openregister, plus `design-system` `main` for the board inventory. zaakafhandelapp and Softwarecatalogus were not scanned. The clones have been removed. The scanner, word lists and raw findings are kept next to this file:

- `tools/scan.py`, `tools/lexicon.py`, `tools/agg.py`, `tools/report.py`, `tools/boards.py`: the scanner and classifiers
- `out/final.json`: every classified finding (repo, category, kind, file, line, text, Dutch words, standard)
- `out/board-refs.txt`: every board-id reference, as `repo/file:line:BoardId`
- `out/boards-class.json`: each of the 1,523 board ids and the Dutch words in it

## 1. What the rules say (quoted exactly)

**hydra `openspec/architecture/adr-007-i18n.md`**

- L11-15:
  > ### Primary Language: English
  > - **English (en) is the source/primary language** for all code and translation keys.
  > - All `t()` keys and `$this->l10n->t()` strings MUST be written in English.
  > - `l10n/en.json` is the identity-mapped source file (key == value).
  > - Hardcoded Dutch strings in code MUST be converted to English keys with Dutch translations in `nl.json`.
- L43: "- API field names: always English (language-neutral data layer)."
- L55: "- Dutch strings used as translation keys (e.g., `t('app', 'Besluiten')`) are a violation — the English equivalent must be the key."

**hydra `openspec/architecture/adr-004-frontend.md`**

- L5-6: "- Translations: ALL user-visible strings via `t(appName, 'text')`. NO hardcoded strings. / Translation keys MUST be English — Dutch translations go in `l10n/nl.json`."
- L130: "Tab ids are stable English kebab-case; labels go through `t()`."

**hydra `openspec/architecture/adr-001-data-layer.md`**

- L11-12: "- Dutch government fields SHOULD use a mapping layer translating between international standards / and Dutch specs — do not hardcode Dutch field names as primary."
- L72-75 (seed data): "start the primary human-visible label with `Example:` (English, per ADR-007 English-first). No Dutch variant — display-time translation is a UI concern, not a persistence concern."

**hydra `openspec/architecture/adr-011-schema-standards.md`**

- L3: "- Dutch government fields: mapping layer translating between international standards and Dutch APIs (VNG, ZGW)."
- L6: "- Versioning: removing/renaming properties = BREAKING → migration via repair step. Adding optional = non-breaking."
- L9: every schema property MUST declare a human-friendly English `title` and a `description`.

**hydra `openspec/architecture/adr-057-i18n-locale-parity-and-key-hygiene.md`**

- L33-34: "**2. Dutch prose used as the `t()` key.** ADR-007 already forbids this (keys MUST be English source), but it recurs unchecked"
- L61-65: "### 3. Dutch-as-key is a hard fail (enforces ADR-007) / A mechanical gate greps `t('<app>', '...')` / `n(...)` / manifest `label`/`title` values for common Dutch tokens ... and fails on a match. The English source string is the key."
- L75: "- New hydra gate `i18n-dutch-key` (Dutch-token grep on `t()`/`n()`/manifest labels)."
- **Finding: that gate was never built.** `gh search code --owner ConductionNL i18n-dutch-key` finds only this ADR, and `ConductionNL/.github` `hydra-gates/` has no such gate. That is why 542 Dutch keys and manifest labels are live.

**hydra `openspec/architecture/adr-107-money-and-effort-ownership.md`** (the one explicit exception)

- L305-311: "**The `cao` field and `Cao` schema keep their Dutch names.** English-facing text says "collective labour agreement (CLA)" per ADR-007, but the identifiers are untouched. CAO is a Dutch legal instrument like BBV, and renaming the schema would touch the corpus loader, the rule checks, the seed and every consuming fragment — a refactor with real breakage risk and no functional gain. If the fleet decides to translate it, that is its own change with its own migration, not a side effect of a costing ADR."
- L208-215: BBV taakveld codes are identifiers, and "The Dutch name is the value of record."

**hydra `openspec/architecture/adr-015-common-patterns.md`** L61: "- NEVER hardcode Dutch or English strings in templates, CSV headers, or notifications"

**Workspace `.github/docs/claude/writing-docs.md`** L120-122: "**All documentation is written in English** — `docs/`, `.github/docs/`, `openspec/`, `README.md`. / **Filenames** also MUST be English — `user-guide.md`, not `handleiding.md`."

**Workspace `apps-extra/.claude/CLAUDE.md`** L55: "Frozen forever per app: OpenRegister register slugs, and any literal already written into stored data."

**design-system `screens-src/README.md`** L57: "The boards are drawn in Dutch. `?lang=en` translates a board in the browser from `preview/screens/i18n/en/<Name>.json`". Board ids are Dutch by that convention.

**The gap.** No ADR and no CLAUDE.md says in so many words that class, method, variable, file, CSS-class, test-id, route or schema-property *names* must be English. ADR-007 L12 ("English is the source/primary language for all code and translation keys") is the closest; ADR-007 L43 covers API field names. Ruben's rule should become an explicit identifier clause in ADR-007, which names its exceptions (standard-mandated names, frozen data, and whatever is decided for Dutch legal terms), so a gate can enforce it.

## 2. Totals

| category | count |
|---|---|
| (a) Dutch identifiers, occurrences (one per identifier per file) | **16,931**: 9,722 in tests, 7,209 in shipped code |
| (a) unique Dutch identifiers | **9,833** (identifier 7,514; file name 734; schema property 453; route 361; CSS class 221; data-testid 184; schema name 178; schema slug 177; Vue component tag 8; event 3) |
| (a) distinct Dutch words behind them | 2,460 (top: termijn, gebruik, voorzieningen, organisatie, waarmerk, mijn, subsidie, naam, contactpersoon, formulieren, advies, beheer, kenmerk, huisstijl, melding) |
| (b) Dutch translation keys and manifest labels | **542** (474 manifest `label`/`title`, 68 `t()`/`$l->t()` keys); 230 outside test fixtures |
| (c) Dutch code comments | **460**; 293 outside tests |
| (d) design boards | design-system holds **1,503 zuiddrecht boards, 1,130 with Dutch names** (1,523 boards over all tenants, 1,145 Dutch). **1,015 distinct Dutch board ids are referenced** from the fleet: 3,252 references in code, 3,697 in tests, 21,684 in specs and docs |
| standard-mandated (kept) | **5,055**: ZGW 4,231 (only 944 of them on the ZGW API surface itself; the rest are internal models named after ZGW terms), StUF 319, Loonaangifte 185, BAG 97, TMLO/MDTO 65, Haal Centraal 49, BBV 45, Woo/DiWoo 36, BRP 20, Rijkshuisstijl palette 13, NL DS 7, KvK 6 |
| Dutch legal terms (decision needed) | **1,753**: Awb 1,289 (bezwaar, beschikking, mandaat, beslistermijn...), payroll law 200, sector law 136, BBV finance 77, Gemeentewet 51 |
| frozen | **4,182**: 4,180 seed/object slugs already written into stored data, 2 register slugs |
| proper nouns and vendored tokens (not violations) | 1,828: place and tenant names, products (Berichtenbox, Verzuimloket, PLOOI, Mollie), and thematiq's 252 hits in municipality token files that mirror each municipality's own published token names |

Five worst offenders, by Dutch identifiers + keys + comments in shipped code (not tests): **dossiq** 1,603 (732 unique identifiers), **shillinq** 1,359 (826), **stackiq** 1,009 (595), **integriq** 605 (262), **openregister** 600 (406). By board-id references, nextcloud-vue (5,800, mostly test fixtures and docs), dossiq (5,533) and pipelinq (2,564) lead.

## 3. Per repo

Columns (a)-(d) are the violations; the last four columns are the separate categories. Sorted by (a)+(b)+(c).

| repo | (a) identifiers: occurrences / unique (of which in tests) | (b) Dutch t() keys + manifest labels | (c) Dutch comments | (d) Dutch board-id refs code / tests / specs (distinct ids) | standard-mandated | Dutch legal terms | frozen (register + seed slugs) | proper nouns / vendored tokens |
|---|---|---|---|---|---|---|---|---|
| dossiq | 3522 / 1655 (2032) | 153 | 132 | 486 / 1108 / 3939 (121) | 1855 | 1220 | 494 | 210 |
| shillinq | 2543 / 1791 (1319) | 61 | 113 | 26 / 34 / 787 (48) | 89 | 196 | 572 | 133 |
| stackiq | 2022 / 1000 (1024) | 4 | 20 | 37 / 21 / 693 (23) | 60 | 0 | 75 | 1 |
| portaliq | 1839 / 915 (1453) | 60 | 25 | 42 / 128 / 813 (67) | 158 | 19 | 104 | 121 |
| integriq | 1250 / 648 (667) | 14 | 20 | 7 / 4 / 503 (48) | 1090 | 2 | 179 | 480 |
| openregister | 1081 / 660 (490) | 2 | 17 | 3 / 17 / 711 (92) | 437 | 10 | 204 | 40 |
| humaniq | 859 / 589 (409) | 31 | 26 | 21 / 3 / 701 (48) | 203 | 186 | 198 | 77 |
| filinq | 840 / 465 (462) | 3 | 5 | 10 / 27 / 458 (55) | 149 | 4 | 182 | 6 |
| learniq | 754 / 561 (332) | 17 | 31 | 126 / 106 / 1480 (159) | 7 | 22 | 1069 | 57 |
| pipelinq | 487 / 319 (262) | 32 | 21 | 372 / 435 / 1757 (122) | 446 | 0 | 275 | 202 |
| nextcloud-vue | 330 / 211 (311) | 140 | 13 | 1262 / 1391 / 3147 (235) | 107 | 4 | 0 | 17 |
| decidiq | 307 / 242 (161) | 20 | 10 | 95 / 81 / 1083 (105) | 19 | 81 | 636 | 40 |
| opencatalogi | 314 / 217 (237) | 0 | 6 | 20 / 12 / 610 (50) | 343 | 5 | 58 | 73 |
| launchpad | 207 / 127 (206) | 0 | 2 | 461 / 121 / 1134 (55) | 17 | 3 | 19 | 29 |
| buildiq | 149 / 86 (136) | 4 | 2 | 13 / 3 / 772 (88) | 40 | 0 | 8 | 6 |
| hermiq | 126 / 92 (87) | 1 | 5 | 9 / 7 / 326 (23) | 5 | 0 | 69 | 32 |
| hydra | 115 / 108 (0) | 0 | 8 | 0 / 0 / 51 (42) | 13 | 0 | 1 | 0 |
| keepiq | 63 / 55 (21) | 0 | 0 | 1 / 0 / 735 (64) | 1 | 0 | 0 | 0 |
| planninq | 55 / 40 (55) | 0 | 0 | 8 / 26 / 409 (64) | 7 | 1 | 2 | 0 |
| larpinq | 37 / 24 (37) | 0 | 1 | 7 / 4 / 373 (26) | 2 | 0 | 37 | 30 |
| thematiq | 21 / 21 (16) | 0 | 3 | 183 / 154 / 818 (65) | 7 | 0 | 0 | 274 |
| versioniq | 10 / 7 (5) | 0 | 0 | 63 / 15 / 384 (9) | 0 | 0 | 0 | 0 |
| **total** | **16931 / 9833 (9722)** | **542** | **460** | **3252 / 3697 / 21684** | **5055** | **1753** | **4182** | **1828** |

Distinct Dutch board ids referenced fleet-wide: 1015
Unique Dutch identifiers by kind (fleet): identifier 7514, file-name 734, schema-property 453, route 361, css-class 221, data-testid 184, schema-name 178, schema-slug 177, component-tag 8, event 3

## 4. thematiq: the components, own-component and motion panels

The three panels themselves are English. Every route, DOM id, CSS class, data attribute, JS file, PHP class and translation key is English:

- Components and tokens: route `#components`, `<section class="thematiq-panel thematiq-components-panel" id="thematiq-panel-components" data-thematiq-panel="components">` (`templates/settings/admin.php:1105`), `js/admin-components-panel.js`
- Your components: route `#components/own`, `js/lib/ownComponentFrame.js`, `lib/Controller/OwnComponentController.php`, `lib/Service/OwnComponentService.php`
- Motion: route `#motion`, `data-thematiq-panel="motion"`, classes `thematiq-motion-panel__stage|__sample|__play|__readout|__editor|__notice`, ids `thematiq-motion-title`, `thematiq-motion-preview-title`, `thematiq-motion-where-title` (`templates/settings/admin.php:1112-1145`), `js/admin-motion-panel.js`

**The only Dutch names there are the three board ids**, which appear in comments, test harness data and specs:

| board id | Dutch word | English title in design-system `preview/screens/i18n/en/index.json` | refs | where in code and tests |
|---|---|---|---|---|
| `TqComponenten` | componenten | "thematiq: components and tokens" | 69 in 35 files | `js/admin-components-panel.js:2`, `js/admin.js`, `css/admin-panels.css`, `templates/settings/admin.php:1102`, `tests/compdiff/admin-boards.tsv:24`, `tests/e2e/spec-coverage/components-panel.spec.ts:5`, `tests/vitest/admin-components-panel.spec.js:4`; specs: 9 `openspec/specs/*/screens.md`, `openspec/specs/admin-settings/spec.md:629,687`, `openspec/parity/capabilities.json` |
| `TqEigenComponent` | eigen ("own") | "thematiq: custom component" | 13 in 12 files | `js/admin-components-panel.js:4`, `templates/settings/admin.php:1103`, `tests/compdiff/admin-boards.tsv:25`, `tests/e2e/spec-coverage/components-panel.spec.ts:6`, `tests/vitest/admin-components-panel.spec.js:5`; spec `openspec/specs/own-component-preview/screens.md:3` |
| `TqBeweging` | beweging ("motion") | "thematiq: motion tokens" | 20 in 15 files | `js/admin-motion-panel.js:2`, `css/admin-panels.css`, `templates/settings/admin.php:1109`, `tests/compdiff/admin-boards.tsv:26`, `tests/e2e/spec-coverage/motion-panel.spec.ts:5`, `tests/vitest/admin-motion-panel.spec.js:4`; specs `openspec/specs/dark-mode/screens.md:4`, `token-editor-ui/screens.md:7`, `nextcloud-variable-mapping/screens.md:4` |

`tests/compdiff/admin-boards.tsv` is the one place where the board id is load-bearing: the pixel-diff harness looks the board up by that id, so it renames together with the board, not before.

thematiq overall is almost clean: 21 Dutch identifiers, all in tests or test seeds (e.g. `tests/e2e/livepass/acties.spec.ts` matching the Dutch button text `/^(Acties|Actions)$/`, `tests/compdiff/seed.sh:151` group names), plus 65 distinct Dutch board ids (183 code refs, mostly `templates/settings/admin.php` comments such as `TqDonker`, `TqLogboek`, `TqLettertypen`, `TqGalerij`, `TqWissels`, `TqBundel`, `TqGroepen`, `TqTokenToevoegen`, `TqTokenUitfaseren`). Its 252 hits in `css/tokens/` and `css/token-overrides/` (`--epe-epe-color-succes`, `geel`, `grijs`, `lintblauw`) are municipalities' own token names and stay.

## 5. Fix plan per category

**Before any renaming: write the rule down, then gate it.**
1. Amend ADR-007 with an identifier clause: "Identifiers (classes, methods, functions, variables, files, CSS classes, test ids, routes, events, store ids, schema names, schema properties and slugs) are English. Exceptions: names fixed by a published standard (list), data frozen in storage, and proper nouns." Decide the legal-terms question (below) in the same amendment. Record a glossary (Dutch term to English identifier) in hydra, so every app renames `termijn` to the same word.
2. Build the `i18n-dutch-key` gate that ADR-057 already promised, and a sibling `dutch-identifier` gate, both diff-scoped per ADR-020 with this scan's lexicon (`tools/lexicon.py`) and a standard-mandated allowlist. That stops new debt while the old debt is paid down.

**(b) Dutch translation keys and manifest labels: 542, rename safely.** Replace the key by its English source, move the Dutch to `l10n/nl.json`, keep `en.json` identity-mapped. Purely local; no migration. Biggest: `portaliq/src/manifest.json` (58), `shillinq/src/manifest.json` (34), `pipelinq/lib/Service/AppointmentEmailService.php` (15), `dossiq/src/manifest.json` (12). The 312 hits in test fixtures (`dossiq/tests/Unit/golden/*.json`, `nextcloud-vue/tests/fixtures/v1-manifests/procest-v1.json`) follow the manifests they snapshot.

**(c) Dutch comments: 460, rename safely.** Translate in place. Many quote Dutch UI text or a Dutch statute (`AWB titel 4.2`, `Tweede Paasdag`); keep the quoted term, translate the sentence. Largest: dossiq 132, shillinq 113, learniq 31.

**(a) Identifiers, three tiers:**
- *Safe to rename (local, no migration):* PHP/JS classes, methods, functions, variables, constants, file names, Vue component names, CSS classes, data-testids. About 8,600 of the 9,833 unique names. Mechanical per app with Rector (PHP) and a jscodeshift / ESLint-fix codemod (JS/Vue) driven by the glossary, then `composer check:strict` and the unit suite. Tests rename with the code. Exception inside this tier: e2e matchers on Dutch UI text (`/Instellingen/`, `/Bevestig/`) are tests of the Dutch locale and stay if the test runs in `nl`.
- *Needs an alias (cross-app or external callers):* 361 Dutch route paths (189 outside tests: dossiq 53, stackiq 34, hydra 23, pipelinq 20, integriq 19, shillinq 16), e.g. `stackiq /api/voorzieningen/config`, `/api/moduleversies/{moduleVersieUuid}/sbom`, `learniq /api/portal/werkproces-assessments`, `dossiq /api/subsidies/beschikkingen/{decisionId}/sign`. Add the English route, keep the Dutch one as a deprecated alias for one release, then remove. Events are already clean: the only Dutch event name is filinq `update:grondslagen` (`src/dialogs/AnonymizationUploadDialog.vue:47`), which is local. No Dutch Pinia store ids were found.
- *Needs a data migration:* 1,150 schema-level names (647 schema properties, 285 schema names, 218 schema slugs), led by shillinq 298, dossiq 249, humaniq 233, decidiq 112, openregister 109. A renamed property is breaking per ADR-011 L6: an OpenRegister repair step that renames the key in stored objects, plus a read alias for one release for other apps that query it. Schema slugs that other apps resolve by name (ADR-048 semantic references) move in a coordinated pass, the same way app ids moved in the iq rename.

**(d) Design-board ids: rename with an alias map.** 1,130 of 1,503 zuiddrecht boards have Dutch ids, and `preview/screens/i18n/en/index.json` already holds an English title for 1,533 boards, so an English id can be derived mechanically for each (`TqBeweging` to `TqMotion`, `LpVandaag` to `LpToday`). Steps: (1) design-system adds `aliases.json` (old id to new id) and makes `board?id=` resolve both, so the 21,684 spec links never break; (2) rename the files; (3) one codemod PR per repo for the 3,252 code and 3,697 test references (`tests/compdiff/admin-boards.tsv` and the `@spec`/screens.md links); (4) specs follow, or keep resolving through the alias. Also change the design-system convention so new boards get English ids while their content stays drawn in Dutch.

**Must stay:**
- *Standard-mandated* (5,055): names on the wire of ZGW, StUF, BAG, BRP/Haal Centraal, KvK, Woo/DiWoo, TMLO/MDTO, Loonaangifte, BBV, Rijkshuisstijl palette. But only at the boundary: 944 of the 4,231 ZGW hits are on the ZGW API surface; the other ~3,300 are internal models named after ZGW terms (`zaakdossier`, `deelzaak`, `getZaakType` inside dossiq, integriq, opencatalogi and pipelinq). ADR-001 L11-12 and ADR-011 L3 already say those should be English with a mapping layer at the boundary, so they belong in tier 1 or 3 above once the mapping exists. That is a decision for Ruben, and the largest single item (dossiq).
- *Frozen* (4,182): seed and object slugs already in stored data (`omgevingsvergunning-kleinbouw`, `termijn-regeling-auditcommissie`), and register slugs. They stay; the code that references them uses a named constant with an English name.
- *Proper nouns* (1,828): tenants, places, products, people.

**Decision needed: Dutch legal terms (1,753).** Awb terms (`bezwaar`, `beschikking`, `mandaat`, `ondermandaat`, `beslistermijn`, `hersteltermijn`, `dwangsom`), Gemeentewet (`motie`, `amendement`, `hamerstukken`), payroll (`loonbeslag`, `bijtelling`, `vakantiegeld`) and BBV finance terms. ADR-107 kept `cao` Dutch for exactly this reason. Two options: keep them as a named allowlist in the ADR (cheaper, consistent with ADR-107), or translate them with the glossary (`objection`, `decision`, `mandate`). Note that the rule "procedures are case types + flows + config; code is generic, named by what it does" (Ruben, 10 Oct) already means `BezwaarTermijnScheduler`-style classes should become generic regardless of language.

## 6. Work estimate

| item | size | estimate |
|---|---|---|
| ADR-007 amendment, glossary of ~2,460 Dutch words (most frequent 300 cover the bulk), decision on legal terms and internal ZGW naming | 1 ADR + 1 glossary | 1-2 days |
| `i18n-dutch-key` + `dutch-identifier` gates (diff-scoped) | 2 gates | 1-2 days |
| (b) keys and manifest labels | 542 | 2-3 days |
| (c) comments | 460 | 1-2 days |
| (a) tier 1, local identifiers via codemod | ~8,600 unique names, 22 repos | 15-25 agent-days (dossiq, shillinq, stackiq 3-4 days each; integriq, openregister, portaliq, humaniq, filinq, learniq 1-2 each; the rest under a day) |
| (a) tier 2, routes with deprecated alias | 361 (189 shipped) | 3-5 days |
| (a) tier 3, schema names, slugs and properties with repair-step migration | 1,150 | 10-15 days, plus one release of overlap |
| (d) board ids: alias map, file rename, codemod per repo | 1,130 boards, ~7,000 code/test refs, ~21,700 spec refs | 4-6 days |
| internal ZGW-named models behind a mapping layer (if decided) | ~3,300 hits, mostly dossiq/integriq | 10-15 days |
| **total** | | **about 35-50 agent-days without the ZGW-internal rename, 45-65 with it**, spread as one small PR per app per tier (land small and often) |

## 7. Method and limits

- Identifiers were split on camelCase, snake_case and kebab-case, then each word tested against a Dutch lexicon: the 50,000 most frequent Dutch words (hermitdave FrequencyWords 2018) minus English (top 20,000 English words plus the en_US hunspell dictionary and its inflections), plus a domain list, Dutch-compound splitting (`zaakafhandelapp` = zaak + afhandel + app) and Dutch morphology (`-ingen`, `-aties`, `-iteit`, `ij`, `aa`, `uu`). A hand-reviewed exclusion list removes English, tech and brand words. A random sample of 45 shipped-code hits had 44 true Dutch identifiers (`NON_CONFORM` was the miss), so precision is about 95%. Recall is lower for Dutch words that are also English (`taken`, `door`, `agenda`, `dossier`, `contract` were deliberately excluded) and for rare words outside the lexicon.
- Counted: tracked files only, excluding `vendor/`, `node_modules/`, `l10n/`, built output, `docs/` and `openspec/` (specs are counted only for board-id references). thematiq and openregister keep hand-written source in `js/`, which was scanned. An identifier counts once per file.
- Standard-mandated means every Dutch word in the name is on that standard's list; it does not prove the name sits on that standard's wire format (see the 944 vs 4,231 ZGW split).
- Translation keys: `t()`, `n()`, `$l->t()`, `$this->l10n->t()` literals and manifest `label`/`title` values classified as Dutch prose by function-word and lexicon scoring. Comments: the same scoring per paragraph.
- Board references: whole-word matches of the 1,523 design-system board ids that carry a two-letter app prefix; generic ids such as `Home`, `Main`, `Tabs` were dropped.

## 8. Top examples per repo

### dossiq

Unique Dutch identifiers by kind: identifier 1245, file-name 177, route 74, schema-property 74, schema-name 29, schema-slug 29, data-testid 14, css-class 13

(a) top identifiers:
- `Termijn` (identifier, 134x) `lib/Service/CaseTermsService.php:51`
- `TermijnService` (identifier, 109x) `lib/Service/AcknowledgementTerms.php:40`
- `TermijnTimerService` (identifier, 66x) `lib/Service/Beschikking/BezwaarTermijnScheduler.php:42`
- `termijnGebeurtenis` (schema-name, 5x) `lib/Settings/dossiq_mock_register.json:14577`
- `toewijzingen-table__table` (css-class, 4x) `src/views/settings/components/RoleAssignmentsTable.vue:37`
- `advies` (schema-property, 4x) `lib/Settings/dossiq_mock_register.json:137`
- `adviesAanvraag` (schema-name, 4x) `lib/Settings/dossiq_mock_register.json:221`
- `adviesAanvraag` (schema-slug, 3x) `lib/Settings/dossiq_mock_register.json:221`
- `bezwaaradviescommissie` (schema-name, 3x) `lib/Settings/dossiq_mock_register.json:861`
- `besluitdatum` (schema-property, 3x) `lib/Settings/dossiq_mock_register.json:3316`

(b) Dutch translation keys / manifest labels:
- `Naam` `src/dialogs/RolEditorDialog.vue:20`
- `Mandaat niveau` `src/dialogs/RolEditorDialog.vue:67`
- `Bevoegdheidstype` `src/modals/MandaatEditor.vue:41`
- `Doormandaat` `src/modals/MandaatEditor.vue:215`

(c) Dutch comments:
- `KCC Klantcontact (kcc-klantcontact-integratie).` `appinfo/routes.php:79`
- `Subsidieverlening-keten (subsidieverlening-keten spec) — AWB titel 4.2.` `appinfo/routes.php:98`
- `DqZaakContactmomenten, DqZaakPartijen, DqZaaktype).` `appinfo/routes.php:150`

standard-mandated (kept):
- `/api/zgw/documenten/v1/bestandsdelen/{uuid}` `appinfo/routes.php:245` [ZGW API (VNG)]
- `/api/zgw/documenten/v1/{resource}/{uuid}/audittrail` `appinfo/routes.php:247` [ZGW API (VNG)]
- `/api/zgw/documenten/v1/{resource}` `appinfo/routes.php:250` [ZGW API (VNG)]

Dutch legal terms:
- `/api/subsidies/beschikkingen/{decisionId}/sign` `appinfo/routes.php:114` [Awb]
- `/api/subsidies/beschikkingen/{decisionId}/publish` `appinfo/routes.php:115` [Awb]
- `/api/subsidies/{id}/beschikking` `appinfo/routes.php:117` [Awb]

frozen:
- `omgevingsvergunning-kleinbouw` `lib/Settings/case_flow_seed_data.json:6` [object-slug]
- `voorbeeld-woo-marktplein` `lib/Settings/demo.d/10-work-pages.json:13` [object-slug]
- `voorbeeld-woo-sportsubsidies` `lib/Settings/demo.d/10-work-pages.json:32` [object-slug]

(d) board ids referenced (121 distinct Dutch): DcAgendapunt, DcRapportages, DqAanMijToegewezen, DqAanbesteding, DqAanvullingVragen, DqAfdelingen, DqArchiveren, DqBeheerGeavanceerd, DqBeheerinstellingen, DqBerichtVersturen, DqBesluit, DqCatalogus ...

### shillinq

Unique Dutch identifiers by kind: identifier 1315, file-name 148, schema-property 88, schema-name 82, schema-slug 82, css-class 35, data-testid 22, route 17, component-tag 2

(a) top identifiers:
- `KlantbeeldResult` (identifier, 11x) `lib/Controller/BookingDetailController.php:48`
- `BadoControleprotocolServiceInterface` (identifier, 6x) `lib/Controller/AuditSampleController.php:34`
- `klantbeeld-timeline__load-more` (css-class, 5x) `src/components/pipelinq/KlantbeeldTimeline.vue:97`
- `UrenRegistratie` (schema-name, 5x) `lib/Settings/register.d/add-shillinq-audit-trail.json:743`
- `KlantbeeldTransaction` (identifier, 7x) `lib/Kernel/Model/KlantbeeldResult.php:43`
- `afspraak-detail__back` (css-class, 4x) `src/views/bookings/AfspraakDetail.vue:33`
- `afspraak-detail__error` (css-class, 4x) `src/views/bookings/AfspraakDetail.vue:54`
- `BtwAangifte` (schema-name, 4x) `lib/Settings/register.d/add-shillinq-audit-trail.json:761`
- `GRDeelnemer` (schema-name, 3x) `lib/Settings/register.d/add-shillinq-audit-trail.json:335`
- `autorisatieniveau` (schema-property, 2x) `lib/Settings/register.d/add-shillinq-bookkeeping-operations.json:716`

(b) Dutch translation keys / manifest labels:
- `TOTAAL` `src/components/budget-charts/BudgetTrendChart.vue:95`
- `Treasurystatuut` `src/manifest.d.shell.json:3846`
- `BTW-correctie` `src/manifest.d.shell.json:6378`
- `BTW-correcties` `src/manifest.d.shell.json:6453`

(c) Dutch comments:
- `KOR drempel-bewaking (bookkeeping-kor-kleine-ondernemersregeling,` `appinfo/routes.php:671`
- `Innovatiebox administratie (bookkeeping-innovatiebox-administratie,` `appinfo/routes.php:722`
- `Programmabegroting exports (bookkeeping-programmabegroting,` `appinfo/routes.php:730`

standard-mandated (kept):
- `seedBbvTaakvelden` `lib/Controller/SetupController.php:421` [BBV (Besluit begroting en verantwoording)]
- `seedSelectielijst` `lib/Controller/SetupController.php:425` [ZGW API (VNG)]
- `RESERVE_TAAKVELD` `lib/Guard/BbvComplianceGuard.php:63` [BBV (Besluit begroting en verantwoording)]

Dutch legal terms:
- `/api/innovatiebox/aggregation` `appinfo/routes.php:725` [sector law (Jeugdwet, Wmo, Leerplichtwet, Omgevingswet, WBSO)]
- `/api/innovatiebox/scenario` `appinfo/routes.php:726` [sector law (Jeugdwet, Wmo, Leerplichtwet, Omgevingswet, WBSO)]
- `/api/innovatiebox/doorsnijdingsverbod` `appinfo/routes.php:727` [sector law (Jeugdwet, Wmo, Leerplichtwet, Omgevingswet, WBSO)]

frozen:
- `salarisbureau` `lib/Settings/openconnector-sources.json:52` [object-slug]
- `rvo-aanvraag` `lib/Settings/openconnector-sources.json:71` [object-slug]
- `cbs-bestanden` `lib/Settings/openconnector-sources.json:109` [object-slug]

(d) board ids referenced (48 distinct Dutch): DcRapportages, DqAanbesteding, DqCatalogus, DqDoorlooptijd, DqOverdragen, DqProcesanalyse, DqRapportages, DqSociaalDomein, DqVthInstellingen, DqWerkbord, DqZaak, DqZaakGerelateerd ...

### stackiq

Unique Dutch identifiers by kind: identifier 814, file-name 121, route 34, css-class 15, schema-property 9, data-testid 4, component-tag 2, event 1

(a) top identifiers:
- `getVoorzieningenConfig` (identifier, 39x) `lib/Controller/ContactNamesController.php:243`
- `$voorzieningenConfig` (identifier, 22x) `lib/EventListener/ProfileContactSync.php:64`
- `getVoorzieningenRegisterId` (identifier, 16x) `lib/BackgroundJob/OrganizationContactSyncJob.php:192`
- `organisatieCard` (css-class, 4x) `src/components/cards/OrganisatieCard.vue:17`
- `organisation-voorzieningen-sync` (css-class, 4x) `src/views/settings/sections/OrganizationSynchronization.vue:299`
- `voorzieningen-sync-info` (css-class, 4x) `src/views/settings/sections/OrganizationSynchronization.vue:447`
- `/api/moduleversies/{moduleVersieUuid}/sbom` (route, 2x) `appinfo/routes.php:106`
- `/api/voorzieningen/config` (route, 2x) `appinfo/routes.php:179`
- `organisatie-participants` (data-testid, 5x) `src/components/cards/OrganisatieCard.vue:81`
- `organisatie-source` (data-testid, 3x) `src/components/cards/OrganisatieCard.vue:65`

(b) Dutch translation keys / manifest labels:
- `Gebruik` `src/views/settings/sections/ArchiMateImportExport.vue:622`
- `Organisaties` `src/manifest.json:47`
- `Contracten` `src/manifest.json:100`
- `Besluitvorming` `src/manifest.json:681`

(c) Dutch comments:
- `ORGANISATION MERGE (gemeentelijke herindeling / leveranciersovername) —` `appinfo/routes.php:289`
- `* * AangebodenGebruik API documentation` `lib/Controller/AangebodenGebruikApiDocumentation.php:3`
- `* API Endpoint: GET /api/aangeboden-gebruik/deelnemers` `lib/Controller/AangebodenGebruikController.php:468`

standard-mandated (kept):
- `selectedZaakIcon` `css/main.css:39` [ZGW API (VNG)]
- `Catalogus` `lib/Service/Settings/EmailTemplateDefaults.php:37` [ZGW API (VNG)]
- `catalogus` `lib/Service/Settings/EmailTemplateDefaults.php:58` [ZGW API (VNG)]

frozen:
- `seed-el-melding` `lib/Settings/register.d/architecture-data-model-and-ggm.json:122` [object-slug]
- `seed-rel-melding-melder` `lib/Settings/register.d/architecture-data-model-and-ggm.json:179` [object-slug]
- `seed-ab-zaakgericht-werken` `lib/Settings/register.d/architecture-decision-register.json:8` [object-slug]

(d) board ids referenced (23 distinct Dutch): SkApiDocumentatie, SkApplicatie, SkApplicaties, SkAssistentActies, SkBeheerToegang, SkContracten, SkDatakwaliteit, SkFunctiesRoadmap, SkGebruikDetail, SkGemmaPlaat, SkInGebruik, SkInstellingenGegevens ...

### portaliq

Unique Dutch identifiers by kind: identifier 701, css-class 90, data-testid 79, route 26, file-name 18, schema-property 1

(a) top identifiers:
- `mijnTranslator` (identifier, 37x) `src/site/components/collections/TimelineList.vue:30`
- `ac-beheer-select` (css-class, 22x) `css/nlds/nlds-app.css:3`
- `mijn` (identifier, 30x) `css/nlds/nlds-app.css:3`
- `con-beheer-views-filters-section` (css-class, 11x) `css/nlds/nlds-app.css:3`
- `ac-mijn-omgeving-section` (css-class, 7x) `css/nlds/nlds-app.css:3`
- `organisatie` (identifier, 7x) `css/nlds/nlds-app.css:3`
- `mijn-case-card-mandate` (data-testid, 3x) `src/site/components/mijn/CaseCard.vue:139`
- `mijn-case-card-due` (data-testid, 2x) `src/site/components/mijn/CaseCard.vue:87`
- `mijn-process-steps` (data-testid, 2x) `src/site/components/mijn/ProcessSteps.vue:21`
- `MijnHome.vue` (file-name, 1x) `src/site/components/mijn/MijnHome.vue:0`

(b) Dutch translation keys / manifest labels:
- `Een toegangsverzoek wacht op antwoord` `src/manifest.json:488`
- `Verzoek beoordelen` `src/manifest.json:503`
- `Alle verzoeken` `src/manifest.json:542`
- `Recente inzendingen` `src/manifest.json:549`

(c) Dutch comments:
- `* "summary": "Bent u het niet eens met een besluit? Maak binnen zes weken bezwaar.", * "au` `lib/Contribution/StartTileNormaliser.php:3`
- `reference carries one ("Één plek voor alle publicaties van` `lib/Controller/ContentController.php:202`
- `* "messages": {"acknowledged": { * "subject": {"nl": "Gesprekstijd bevestigd", "en": "Conf` `lib/Service/Notifications/ChangeNoticeText.php:3`

standard-mandated (kept):
- `applicaties` `css/nlds/nlds-app.css:3` [ZGW API (VNG)]
- `ac-applicaties-details--file-dropzone` `css/nlds/nlds-app.css:3` [ZGW API (VNG)]
- `ac-applicaties-details--table-row` `css/nlds/nlds-app.css:3` [ZGW API (VNG)]

Dutch legal terms:
- `hersteltermijn` `src/site/components/e/CitizenCase.vue:802` [Awb]

frozen:
- `changeproposal-telefoonnummer-in-de-wachtrij` `lib/Settings/portaliq_mock_register.json:28` [object-slug]
- `changeproposal-adres-overgenomen` `lib/Settings/portaliq_mock_register.json:50` [object-slug]
- `changeproposal-aanvrager-afgewezen` `lib/Settings/portaliq_mock_register.json:75` [object-slug]

(d) board ids referenced (67 distinct Dutch): BqBeslistabel, BqExterneToegang, BqFormulierOntwerper, DcPersoon, DqBesluit, DqDoorlooptijd, DqInstellingen, DqProcesanalyse, DqZaak, DqZaakArchivering, DqZaakBesluiten, DqZaakBetrokkenen ...

### integriq

Unique Dutch identifiers by kind: identifier 512, file-name 74, route 43, schema-property 12, data-testid 3, schema-name 2, schema-slug 2

(a) top identifiers:
- `$kenmerk` (identifier, 52x) `lib/Controller/OsoController.php:104`
- `kenmerk` (identifier, 30x) `lib/Controller/OsoController.php:114`
- `Objecten` (identifier, 42x) `lib/Controller/ObjectenApiController.php:39`
- `samenloopStrategy` (schema-property, 3x) `lib/Settings/integriq_mock_register.json:5005`
- `naam` (schema-property, 3x) `lib/Settings/integriq_mock_register.json:5155`
- `/api/admin/open-formulieren-connection` (route, 2x) `appinfo/routes.php:897`
- `berichtType` (schema-property, 2x) `lib/Settings/integriq_mock_register.json:4404`
- `/api/dso/stam/verzoeken` (route, 1x) `appinfo/routes.php:53`
- `/api/iwmo-ijw/berichten` (route, 1x) `appinfo/routes.php:257`
- `BerichtenboxValidatieClient.php` (file-name, 1x) `lib/Adapters/Berichtenbox/BerichtenboxValidatieClient.php:0`

(b) Dutch translation keys / manifest labels:
- `Samenloop` `src/dialogs/DsoActivityMappingDialog.vue:82`
- `Authenticatie` `src/views/admin/adminSettingsTabs.js:99`

(c) Dutch comments:
- `DSO / Omgevingsloket STAM koppelvlak.` `appinfo/routes.php:39`
- `VerzuimloketController::retour().` `appinfo/routes.php:273`
- `OSO (Overstapservice Onderwijs, Kennisnet) adapter (openspec/changes/` `appinfo/routes.php:276`

standard-mandated (kept):
- `/api/dso/verzoeken` `appinfo/routes.php:59` [ZGW API (VNG)]
- `/api/dso/verzoeken/{id}` `appinfo/routes.php:60` [ZGW API (VNG)]
- `/api/dso/verzoeken/{id}/status` `appinfo/routes.php:61` [ZGW API (VNG)]

Dutch legal terms:
- `sendToLeerplicht` `lib/Service/Exchange/ExchangeTargetDispatcher.php:358` [sector law (Jeugdwet, Wmo, Leerplichtwet, Omgevingswet, WBSO)]

frozen:
- `zgw-besluiten` `lib/Settings/configurations/zgw-besluiten.json:2` [ZGW API (VNG)]
- `zgw-set-besluiten` `lib/Settings/configurations/zgw-besluiten.json:33` [ZGW API (VNG)]
- `zgw-catalogi` `lib/Settings/configurations/zgw-catalogi.json:2` [ZGW API (VNG)]

(d) board ids referenced (48 distinct Dutch): DqInstellingen, DqPostvak, DqVthInstellingen, DqZaakDialogen, DqZaakEmail, IqAbonnementen, IqAfmelden, IqAppKoppelingen, IqBeheerKoppelingen, IqBeheerinstellingen, IqBerichtenverkeer, IqBetalingen ...

### openregister

Unique Dutch identifiers by kind: identifier 518, schema-property 68, route 34, schema-name 14, schema-slug 14, file-name 11, css-class 1

(a) top identifiers:
- `Verwerkingsactiviteit` (identifier, 49x) `lib/Controller/Support/ProcessingActivityHydrator.php:25`
- `VerwerkingsactiviteitMapperInterface` (identifier, 17x) `lib/Controller/Support/VerwerkingsactiviteitenControllerServices.php:25`
- `sigrid` (identifier, 7x) `scripts/component-deps.py:16`
- `naam` (schema-property, 4x) `lib/Settings/brp_register.json:289`
- `topDeleters` (css-class, 2x) `src/sidebars/deleted/DeletedSideBar.vue:351`
- `openbareRuimteNaam` (schema-property, 2x) `lib/Settings/bag_register.json:47`
- `woonplaatsNaam` (schema-property, 2x) `lib/Settings/bag_register.json:48`
- `personen` (route, 11x) `lib/Service/Integration/Providers/BrpPersonProvider.php:759`
- `/api/avg/verwerkingen` (route, 1x) `appinfo/routes.php:687`
- `/api/avg/verwerkingen/betrokkene` (route, 1x) `appinfo/routes.php:688`

(b) Dutch translation keys / manifest labels:
- `Bouwvergunning` `tests/Unit/Service/Translation/IdentityTranslationProviderTest.php:39`
- `Goedemorgen` `tests/Unit/Service/Translation/TaskProcessingTranslationProviderTest.php:98`

(c) Dutch comments:
- `* opencatalogi 13 docudesk 12 openbuild 12 openconnector 10 * hermiq 8 pipelinq 7 * softwa` `lib/Contract/ObjectServiceInterface.php:16`
- `do: "Leverancier accreditatie" before "Leverancier IBAN-wijziging"` `lib/Db/MagicMapper/MagicSearchHandler.php:6314`
- `* * TMLO (Toepassingsprofiel Metadatastandaard Lokale Overheden) archival metadata.` `lib/Db/ObjectEntity.php:410`

standard-mandated (kept):
- `/api/archival/selectielijst/import` `appinfo/routes.php:2403` [ZGW API (VNG)]
- `/api/archival/selectielijst/versions` `appinfo/routes.php:2404` [ZGW API (VNG)]
- `/api/archival/selectielijst/diff` `appinfo/routes.php:2405` [ZGW API (VNG)]

Dutch legal terms:
- `bezwaar` `tests/Unit/Service/ExampleSet/ExampleSetFlowRunsTest.php:159` [Awb]
- `/openregister/files/Open Registers/Bezwaar` `tests/Unit/Service/File/DocumentStoreMoveTest.php:253` [Awb]
- `/openregister/files/Open Registers/Bezwaar/bezwaar.pdf` `tests/Unit/Service/File/DocumentStoreMoveTest.php:254` [Awb]

frozen:
- `stephan-janssen` `lib/Settings/brp_register.json:412` [object-slug]
- `nina-overvaart` `lib/Settings/brp_register.json:455` [object-slug]
- `albert-vogel` `lib/Settings/brp_register.json:535` [object-slug]

(d) board ids referenced (92 distinct Dutch): BqAutomatiseringBewerken, BqAutomatiseringen, BqFlowsBewerken, BqPaginaOntwerper, BqPaginaOntwerperFouten, BqWidgetToevoegen, DcArchief, DcZoeken, DqAfdelingen, DqBeheerinstellingen, DqContacten, DqDagAfsluiten ...

### humaniq

Unique Dutch identifiers by kind: identifier 450, schema-property 111, file-name 16, route 6, schema-name 3, schema-slug 3

(a) top identifiers:
- `loonheffingskortingToegepast` (identifier, 22x) `lib/Payroll/CalculationInput.php:190`
- `nettoPayCents` (identifier, 12x) `lib/Payroll/CalculationResult.php:263`
- `$schaal` (identifier, 8x) `lib/Service/CaoScaleLookup.php:51`
- `caoSchaal` (schema-property, 4x) `lib/Settings/humaniq_mock_register.json:3815`
- `formatieplaatsId` (schema-property, 4x) `lib/Settings/humaniq_mock_register.json:3831`
- `tenaamstelling` (schema-property, 3x) `lib/Settings/humaniq_mock_register.json:2304`
- `Formatieplaats` (schema-name, 2x) `lib/Settings/humaniq_mock_register.json:3835`
- `Formatieplaats` (schema-slug, 2x) `lib/Settings/humaniq_mock_register.json:3835`
- `Normfunctie` (schema-name, 2x) `lib/Settings/humaniq_mock_register.json:3826`
- `Normfunctie` (schema-slug, 2x) `lib/Settings/humaniq_mock_register.json:3826`

(b) Dutch translation keys / manifest labels:
- `Werknemersverzekeringen` `src/views/ProformaPayslip.vue:102`
- `Poortwachter milestones` `src/manifest.d/hr-verzuim.json:47`
- `Nederlands` `src/manifest.effective.json:22335`

(c) Dutch comments:
- `* * `werknemersverzekeringen + zvw`.` `lib/Payroll/CalculationResult.php:156`
- `* @param string $tijdvak One of kwartaal/maand/vierweken/week/dag.` `lib/Payroll/TaxTables.php:275`
- `* * Apply the field renames (kenteken/serienummer/aanschafdatum/aanschafwaarde).` `lib/Service/AssetDialectMapper.php:188`

standard-mandated (kept):
- `/api/loonaangifte/filings/{filingId}/message` `appinfo/routes.php:57` [Loonaangifte (Belastingdienst)]
- `/api/loonaangifte/filings/{filingId}/correction` `appinfo/routes.php:58` [Loonaangifte (Belastingdienst)]
- `LoonaangifteMessageGuard` `lib/AppInfo/Application.php:46` [Loonaangifte (Belastingdienst)]

Dutch legal terms:
- `/api/loonbeslag/activate` `appinfo/routes.php:173` [payroll law]
- `/api/loonbeslag/settle` `appinfo/routes.php:174` [payroll law]
- `/api/loonbeslag/withdraw` `appinfo/routes.php:175` [payroll law]

frozen:
- `announcement-voorbeeld-title-1-1` `lib/Settings/humaniq_mock_register.json:20462` [object-slug]
- `announcement-voorbeeld-title-2-2` `lib/Settings/humaniq_mock_register.json:20478` [object-slug]
- `announcement-voorbeeld-title-3-3` `lib/Settings/humaniq_mock_register.json:20494` [object-slug]

(d) board ids referenced (48 distinct Dutch): DqDagAfsluiten, DqZaak, DqZaakMeer, HuAangiften, HuAanwezigheid, HuAvgVerzoek, HuBedrijfsmiddelen, HuBeloningsronde, HuBtwOverzicht, HuDeclaratie, HuEnquete, HuFormatie ...

### filinq

Unique Dutch identifiers by kind: identifier 328, file-name 56, css-class 32, route 19, schema-property 14, data-testid 9, component-tag 2, schema-name 2, schema-slug 2, event 1

(a) top identifiers:
- `WaarmerkRefusedException` (identifier, 28x) `lib/Controller/SigningEvidenceController.php:24`
- `Waarmerk` (identifier, 26x) `lib/Service/ContractBindings.php:243`
- `waarmerk` (identifier, 17x) `lib/Controller/WaarmerkController.php:117`
- `waarmerk-settings__hint` (css-class, 4x) `src/views/settings/WaarmerkSettings.vue:45`
- `waarmerk-seal__actions` (css-class, 3x) `src/modals/WaarmerkSealModal.vue:38`
- `waarmerk-settings__facts` (css-class, 3x) `src/views/settings/WaarmerkSettings.vue:16`
- `api/waarmerk/settings` (route, 2x) `appinfo/routes.php:424`
- `huisstijl` (schema-name, 2x) `lib/Settings/filinq_mock_register.json:1913`
- `huisstijl` (schema-slug, 2x) `lib/Settings/filinq_mock_register.json:1913`
- `api/anonymization/dossier/{dossierId}/grondslagen-pdf` (route, 1x) `appinfo/routes.php:198`

(b) Dutch translation keys / manifest labels:
- `Operatie Zilverreiger\nDossier Karekiet` `src/dialogs/CustomDictionaryImportDialog.vue:101`
- `Waarmerk` `src/views/myDocuments/MyDocumentsIndex.vue:95`
- `Archiefbeheer` `src/views/settings/Settings.vue:854`

(c) Dutch comments:
- `* * "Bewijsdocument downloaden (pdf)" and "Kopie naar dossier" (REQ-DDWMK-006).` `lib/Controller/SigningEvidenceController.php:39`
- `* * An identificatie: kenmerk and bron.` `lib/Service/MdtoXmlWriter.php:195`
- `besluit.` `lib/Service/PlainLanguageRenditionService.php:319`

standard-mandated (kept):
- `selectedZaakIcon` `css/main.css:43` [ZGW API (VNG)]
- `addInformatieobject` `lib/Service/MdtoSidecarBuilder.php:109` [ZGW API (VNG)]
- `identificatie` `lib/Service/MdtoSidecarBuilder.php:154` [ZGW API (VNG)]

Dutch legal terms:
- `testABeschikkingAndMinutesReadApartOnTheRecord` `tests/unit/EventListener/SigningRailConsolidationTest.php:104` [Awb]
- `testALetterWithoutBezwaarGetsNoWarning` `tests/unit/Service/DocumentServiceDecisionLetterTest.php:153` [Awb]
- `/Scans/bezwaar/batch.pdf` `tests/unit/Service/SeparatorSheetServiceTest.php:260` [Awb]

frozen:
- `offerte` `lib/Settings/example-sets/zuiddrecht.d/10-pipelinq-offerte-template.json:13` [object-slug]
- `uitnodiging-gesprek-vergunning` `lib/Settings/example-sets/zuiddrecht.d/20-pipelinq-letter-template.json:13` [object-slug]
- `base-voorbeeld-name-3-3` `lib/Settings/filinq_mock_register.json:4412` [object-slug]

(d) board ids referenced (55 distinct Dutch): DcRapportages, DqAanbesteding, DqCatalogus, DqDocumentenBeheer, DqDoorlooptijd, DqOverdragen, DqProcesanalyse, DqSociaalDomein, DqWerkbord, DqZaak, DqZaakBesluiten, DqZaakDocumenten ...

### learniq

Unique Dutch identifiers by kind: identifier 426, file-name 44, schema-property 44, css-class 15, route 11, schema-name 9, schema-slug 9, data-testid 3

(a) top identifiers:
- `regenerating` (identifier, 6x) `scripts/example-sets/corporate.py:33`
- `MAAND` (identifier, 6x) `scripts/example-sets/corporate.py:134`
- `SchoolAdviesRodTimingInterface` (identifier, 5x) `lib/BackgroundJob/SchoolAdviesVoorlopigRodJob.php:34`
- `rapportvergadering-review__table` (css-class, 4x) `src/views/RapportvergaderingReviewView.vue:67`
- `my-electives__keuzedelen` (css-class, 2x) `src/views/MyElectives.vue:13`
- `my-keuzedelen__line` (css-class, 2x) `src/views/MyKeuzedelen.vue:16`
- `/api/portal/werkproces-assessments` (route, 1x) `appinfo/routes.php:218`
- `/api/keuzedelen` (route, 1x) `appinfo/routes.php:323`
- `/api/keuzedelen/{offerId}/choose` (route, 1x) `appinfo/routes.php:324`
- `SchoolAdviesVoorlopigRodJob.php` (file-name, 1x) `lib/BackgroundJob/SchoolAdviesVoorlopigRodJob.php:0`

(b) Dutch translation keys / manifest labels:
- `VO schooladvies/doorstroomtoets` `src/views/AdmissionsReviewBoard.vue:253`
- `Regenerating…` `src/views/ConferenceScheduleBoard.vue:48`
- `Keuzedelen` `src/views/MyKeuzedelen.vue:12`
- `Leerjaar` `src/manifest.d/learning.json:2801`

(c) Dutch comments:
- `* * Guards the SchoolAdvies `vaststellenDefinitief` (voorlopig -> definitief) transition.` `lib/Lifecycle/SchoolAdviesFinalizeGuard.php:51`
- `"Geef toestemming voor het schoolreisje" (permission-slips T4).` `lib/Portal/ParentSitePages.php:114`
- `"Kies een tijd voor het oudergesprek van Sami": the child's` `lib/Portal/ParentSitePages.php:146`

standard-mandated (kept):
- `Documenten` `scripts/example-sets/mbo.py:642` [ZGW API (VNG)]
- `centraal` `scripts/example-sets/mbo.py:2299` [Haal Centraal (VNG/RvIG)]
- `LqExZaak` `scripts/example-sets/vo.py:2147` [ZGW API (VNG)]

Dutch legal terms:
- `LEERPLICHT_TARGET` `lib/Lifecycle/AttendanceFlagCreationHandler.php:73` [sector law (Jeugdwet, Wmo, Leerplichtwet, Omgevingswet, WBSO)]
- `LEERPLICHT_MAPPING` `lib/Lifecycle/AttendanceFlagCreationHandler.php:74` [sector law (Jeugdwet, Wmo, Leerplichtwet, Omgevingswet, WBSO)]
- `composeLeerplichtFile` `lib/Service/DataExchangePayloadBuilder.php:323` [sector law (Jeugdwet, Wmo, Leerplichtwet, Omgevingswet, WBSO)]

frozen:
- `competencyframework-voorbeeld-name-1-1` `lib/Settings/learniq_mock_register.json:185` [object-slug]
- `competencyframework-voorbeeld-name-2-2` `lib/Settings/learniq_mock_register.json:209` [object-slug]
- `competencyframework-voorbeeld-name-3-3` `lib/Settings/learniq_mock_register.json:233` [object-slug]

(d) board ids referenced (159 distinct Dutch): LqAanmeldformulier, LqAanwezigheid, LqAanwezigheidLijst, LqAccountsSamenvoegen, LqActiviteiten, LqAgendaAbonneren, LqAppInstellingen, LqBarriereMelden, LqBeheerRechten, LqBetrokkenheid, LqBpvPlaatsing, LqBpvPlaatsingen ...

### pipelinq

Unique Dutch identifiers by kind: identifier 204, file-name 43, route 30, css-class 17, data-testid 7, schema-property 6, schema-name 5, schema-slug 5, component-tag 2

(a) top identifiers:
- `verzoekreden` (identifier, 22x) `lib/Controller/BrpController.php:304`
- `lookupPersoon` (identifier, 6x) `lib/Controller/BrpController.php:432`
- `TYPE_MELDING` (identifier, 6x) `lib/Kernel/Contracts/TicketServiceInterface.php:61`
- `werkplek-agent-status__dot` (css-class, 4x) `src/components/werkplek/WerkplekAgentStatus.vue:15`
- `werkplek-agent-status__toggle` (css-class, 4x) `src/components/werkplek/WerkplekAgentStatus.vue:37`
- `werkplek-header-actions` (css-class, 3x) `src/assets/app.css:139`
- `/api/rapportage/sla` (route, 2x) `appinfo/routes.php:161`
- `/api/kassakoppeling/audit` (route, 2x) `appinfo/routes.php:465`
- `brpPersoon` (schema-name, 2x) `lib/Settings/pipelinq_register.json:50`
- `brpPersoon` (schema-slug, 2x) `lib/Settings/pipelinq_register.json:50`

(b) Dutch translation keys / manifest labels:
- `Ongeldig BSN.` `lib/Controller/BrpController.php:261`
- `Geen BRP-persoon gekoppeld aan dit contact.` `lib/Controller/BrpController.php:673`
- `Herinnering: Uw afspraak morgen om %s` `lib/Service/AppointmentEmailService.php:232`
- `Uw afspraak is bevestigd.` `lib/Service/AppointmentEmailService.php:295`

(c) Dutch comments:
- `Berichtenbox bridge (burgerportaal-mijnoverheid-bridge).` `appinfo/routes.php:740`
- `BRP / BSN — Haalcentraal Personen integration (bsn-validatie-en-brp-lookup).` `appinfo/routes.php:882`
- `Burgerportaal / MijnOverheid Berichtenbox bridge:` `lib/Listener/ListenerRegistrar.php:171`

standard-mandated (kept):
- `/api/contactmomenten/{id}` `appinfo/routes.php:198` [ZGW API (VNG)]
- `/api/cti/contactmoment/{id}/disposition` `appinfo/routes.php:264` [ZGW API (VNG)]
- `/api/cti/contactmoment/{id}/recording` `appinfo/routes.php:266` [ZGW API (VNG)]

frozen:
- `zo-scheidt-u-uw-afval` `lib/Settings/example-sets/zuiddrecht.d/43-contract-and-campaigns.json:147` [object-slug]
- `txnline-0001-koffie` `lib/Settings/pipelinq_example_register.json:234` [object-slug]
- `txnline-0001-broodje` `lib/Settings/pipelinq_example_register.json:251` [object-slug]

(d) board ids referenced (122 distinct Dutch): BqFlowsBewerken, DcRapportages, DqAanbesteding, DqArchiveren, DqBesluit, DqCatalogus, DqDoorlooptijd, DqMijnTeam, DqMijnWerk, DqNieuweZaak, DqOrganisatie, DqOrganisaties ...

### nextcloud-vue

Unique Dutch identifiers by kind: identifier 175, data-testid 24, route 8, file-name 3, event 1

(a) top identifiers:
- `melding` (event, 31x) `src/store/plugins/liveUpdates.js:65`
- `naam` (identifier, 8x) `src/components/CnRelatedObjectsWidget/CnRelatedObjectsWidget.vue:1913`
- `ondataavailable` (identifier, 3x) `src/components/CnAudioCapture/CnAudioCapture.vue:137`
- `canonicalising` (identifier, 2x) `src/components/CnDetailPage/CnDetailPage.vue:7043`
- `velden` (data-testid, 5x) `tests/components/CnAdminSettingsShellLazyTabs.spec.js:65`
- `/postvak` (route, 5x) `tests/components/CnAppNavPageMenuEntry.spec.js:58`
- `Bijlagen` (route, 4x) `e2e/files-browser-openregister.e2e.js:32`
- `cn-chips-field-remove-oosthaven.nl` (data-testid, 4x) `e2e/settings-widgets.e2e.js:197`
- `cn-field-list-row-nieuw.zuiddrecht.nl` (data-testid, 4x) `e2e/settings-widgets.e2e.js:313`
- `Bijlagen/brief.txt` (route, 2x) `e2e/files-browser-openregister.e2e.js:35`

(b) Dutch translation keys / manifest labels:
- `Gemeente` `src/components/CnIconBrowser/CnIconBrowserPanel.vue:948`

(c) Dutch comments:
- `(DqProcesanalyse "Afgehandelde zaken januari tot en met september 2026").` `src/components/CnDashboardPage/CnDashboardPage.vue:2953`
- `(DqDashboard "Hoe het team ervoor staat · oktober 2026"); `{today|<format>}`:` `src/components/CnDashboardPage/CnDashboardPage.vue:2955`
- `Toegang "Link intrekken").` `src/components/CnRecordListWidget/CnRecordListWidget.vue:2632`

standard-mandated (kept):
- `woonplaats` `src/components/CnAddressSearch/CnAddressSearch.vue:359` [BAG (Kadaster)]
- `omschrijving` `src/components/CnRelatedObjectsWidget/CnRelatedObjectsWidget.vue:1912` [ZGW API (VNG)]
- `/catalogi` `src/components/CnStatsBlock/CnStatsBlock.vue:332` [ZGW API (VNG)]

Dutch legal terms:
- `onlyBezwaar` `tests/components/CnIndexPageFolderSidebarFacets.spec.js:87` [Awb]
- `bezwaar` `tests/components/CnNotificationMatrixScope.spec.js:68` [Awb]

(d) board ids referenced (235 distinct Dutch): BqBeheerInstellingen, BqDataImporteren, BqFormulierOntwerper, BqMijnGoedkeuringen, BqNieuweApp, BqPaginaOntwerper, BqSchemaVerwijderen, BqZijbalkBewerken, DcAmendement, DcBeheer, DcBesluit, DcBesluiten ...

### decidiq

Unique Dutch identifiers by kind: identifier 156, schema-name 32, schema-slug 31, schema-property 12, file-name 5, route 3, data-testid 2, css-class 1

(a) top identifiers:
- `traject` (identifier, 6x) `lib/Controller/WorksCouncilConsultationController.php:93`
- `organisatieModus` (identifier, 3x) `src/App.vue:269`
- `TermijnagendaItem` (schema-name, 3x) `lib/Settings/register.d/50-termijnagenda.json:7`
- `Raadsinformatiebrief` (schema-name, 3x) `lib/Settings/register.d/51-raadsinformatiebrieven.json:7`
- `RegelingExportPackage` (schema-name, 3x) `lib/Settings/register.d/53-verordeningenregister.json:364`
- `$traject` (identifier, 3x) `lib/Controller/WorksCouncilConsultationController.php:93`
- `termijnagenda-item` (schema-slug, 2x) `lib/Settings/register.d/50-termijnagenda.json:8`
- `raadsinformatiebrief` (schema-slug, 2x) `lib/Settings/register.d/51-raadsinformatiebrieven.json:8`
- `MigrateKascommissieToAuditStatement.php` (file-name, 1x) `lib/Migration/MigrateKascommissieToAuditStatement.php:0`
- `decidiq-tab--kascommissie` (css-class, 1x) `src/components/tabs/MeetingAuditStatementTab.vue:27`

(b) Dutch translation keys / manifest labels:
- `Destruction certificate (verklaring van vernietiging)` `lib/Service/Records/DestructionCertificateRenderer.php:201`
- `Ondermandaten` `src/components/widgets/DelegationChainWidget.vue:108`
- `Besluitvorming` `src/integrations/CnDecisionsWidget.vue:238`
- `e.g. Vereniging De Harmonie` `src/views/settings/Settings.vue:64`

(c) Dutch comments:
- `* BOB phase order: voorstel → beeldvorming → oordeelsvorming → besluitvorming → afgerond` `lib/Kernel/Contracts/AgendaServiceInterface.php:43`
- `Ondermandaat chains (delegatie-mandaatregister, REQ-DMR-003): a` `lib/Listener/Registrar/SaveGuardSubscriptions.php:97`

standard-mandated (kept):
- `BY_BELANGHEBBENDE` `lib/Service/DecisionWithdrawalService.php:79` [ZGW API (VNG)]
- `$catalogiInstalled` `lib/Service/ParticipationPublicationService.php:451` [ZGW API (VNG)]
- `belanghebbende` `src/components/tabs/DecisionLifecycleTab.vue:237` [ZGW API (VNG)]

Dutch legal terms:
- `/api/agendas/{meetingId}/hamerstukken` `appinfo/routes.php:271` [Gemeentewet]
- `processHamerstukken` `lib/Controller/AgendaController.php:211` [Gemeentewet]
- `lib/Exception/OndermandaatRefusedException.php` `lib/Exception/OndermandaatRefusedException.php:0` [Awb]

frozen:
- `actionitem-voorbeeld-title-1-1` `lib/Settings/decidiq_mock_register.json:5905` [object-slug]
- `actionitem-voorbeeld-title-2-2` `lib/Settings/decidiq_mock_register.json:5921` [object-slug]
- `actionitem-voorbeeld-title-3-3` `lib/Settings/decidiq_mock_register.json:5937` [object-slug]

(d) board ids referenced (105 distinct Dutch): DcActie, DcAdhocOverleg, DcAgendaSjabloon, DcAgendapunt, DcAgendapuntMoties, DcAgendapuntStukken, DcAmendement, DcArchief, DcAuditverklaring, DcBeheer, DcBeheerSysteem, DcBesluit ...

### opencatalogi

Unique Dutch identifiers by kind: identifier 198, route 10, schema-property 5, file-name 4

(a) top identifiers:
- `resolveDocumentsoort` (identifier, 6x) `lib/Contract/DocumentTypeVocabularyInterface.php:43`
- `resolveSoortHandeling` (identifier, 6x) `lib/Service/DiwooValueListsInterface.php:67`
- `soortHandelingList` (identifier, 6x) `lib/Service/MetadataSuggestion/MetadataSuggestionService.php:321`
- `/api/woo/documentsoorten` (route, 2x) `appinfo/routes.php:100`
- `/api/woo/documenthandelingen` (route, 1x) `appinfo/routes.php:101`
- `/api/woo/batches/{batchId}/inventarislijst` (route, 1x) `appinfo/routes.php:108`
- `DocumentsoortenController.php` (file-name, 1x) `lib/Controller/DocumentsoortenController.php:0`
- `MoveDocumentsoortOutOfSummary.php` (file-name, 1x) `lib/Repair/MoveDocumentsoortOutOfSummary.php:0`
- `documentsoort` (schema-property, 1x) `lib/Settings/register.d/diwoo-metadata-on-the-publication.json:8`
- `fileDocumentsoorten` (schema-property, 1x) `lib/Settings/register.d/diwoo-metadata-on-the-publication.json:20`

(c) Dutch comments:
- `Catalogi` `appinfo/routes.php:28`
- `Catalogi CORS` `appinfo/routes.php:257`
- `(federated) 11 results bestuur=2, openbaarheid=1, financien=1` `docker/demo/provision.sh:560`

standard-mandated (kept):
- `/api/catalogi` `appinfo/routes.php:29` [ZGW API (VNG)]
- `/api/catalogi/{id}` `appinfo/routes.php:30` [ZGW API (VNG)]
- `/catalogi` `appinfo/routes.php:503` [ZGW API (VNG)]

Dutch legal terms:
- `zienswijzeAsk` `lib/Settings/register.d/publication-inspection-and-the-national-indexes.json:10` [Awb]

frozen:
- `informationcategory-aanbestedingen` `lib/Settings/opencatalogi_mock_register.json:28` [object-slug]
- `casetypedefinition-voorbeeld-title-1-1` `lib/Settings/opencatalogi_mock_register.json:97` [object-slug]
- `casetypedefinition-voorbeeld-title-2-2` `lib/Settings/opencatalogi_mock_register.json:119` [object-slug]

(d) board ids referenced (50 distinct Dutch): DqTermijnen, DqZaak, OcBegrippen, OcBewaartermijnen, OcBijlageToevoegen, OcCatalogi, OcCatalogus, OcCatalogusBeheer, OcCatalogusBewerken, OcDienstencatalogus, OcDirectoryToevoegen, OcInstallatie ...

### launchpad

Unique Dutch identifiers by kind: identifier 120, data-testid 3, route 3, file-name 1

(a) top identifiers:
- `beheerTabs` (identifier, 2x) `src/components/admin/AdminSettings.vue:675`
- `gemeente` (identifier, 14x) `src/components/Widgets/Renderers/__tests__/chartAndStatsHosts.spec.js:188`
- `gemeenteCode` (identifier, 13x) `src/components/Widgets/Renderers/__tests__/ActiveFiltersWidget.spec.js:28`
- `community-duurzaam42` (data-testid, 5x) `src/components/Widgets/Renderers/__tests__/CommunitiesWidget.spec.js:90`
- `https://desktop.gemeente.nl/` (route, 5x) `tests/Unit/Controller/TileLaunchControllerTest.php:184`
- `admin-shipped-template-mijn-werkdag` (data-testid, 3x) `src/components/admin/tabs/__tests__/TemplatesPage.shipped.spec.js:112`
- `tile-app-tick-app:zaaksysteem` (data-testid, 2x) `src/modals/__tests__/TileEditor.appLink.spec.js:76`
- `https://grafana.example.org` (route, 2x) `tests/Unit/Service/FoundServicesServiceTest.php:227`
- `/Documents/Notulen.docx` (route, 1x) `src/components/__tests__/TileWidget.create.spec.js:84`
- `lpvandaag-start-page.spec.ts` (file-name, 1x) `tests/e2e/lpvandaag-start-page.spec.ts:0`

(c) Dutch comments:
- `* Install mijn-werkdag.` `tests/e2e/admin-templates-shipped.spec.ts:136`
- `"De tegels van het team".` `tests/e2e/section-heading-widget.spec.ts:65`

standard-mandated (kept):
- `applicaties` `src/components/Widgets/Renderers/__tests__/ContainerWidget.sort.spec.js:25` [ZGW API (VNG)]
- `ZAAK` `src/components/admin/tabs/__tests__/AppCatalogueTab.spec.js:46` [ZGW API (VNG)]
- `tile-app-tick-url:https://zaken.example/` `src/modals/__tests__/TileEditor.appLink.spec.js:94` [ZGW API (VNG)]

Dutch legal terms:
- `raadId` `tests/e2e/icon-only-app-tiles.spec.ts:46` [Gemeentewet]
- `RAAD_HOST` `tests/e2e/icon-only-app-tiles.spec.ts:50` [Gemeentewet]
- `raad` `tests/e2e/icon-only-app-tiles.spec.ts:123` [Gemeentewet]

frozen:
- `gemeente-overzicht` `lib/Settings/launchpad_mock_register.json:117` [object-slug]
- `consultancy-werkplek` `lib/Settings/launchpad_mock_register.json:156` [object-slug]
- `Voorbeeld Slug 1` `lib/Settings/launchpad_mock_register.json:316` [object-slug]

(d) board ids referenced (55 distinct Dutch): LpAankondiging, LpAankondigingBewerken, LpAfdeling, LpBeheer, LpBeheerAlgemeen, LpBeheerAnalyse, LpBeheerBeveiliging, LpBeheerDelen, LpBeheerDemogegevens, LpBeheerDetailvelden, LpBeheerGroepsdashboards, LpBeheerKiosk ...

### buildiq

Unique Dutch identifiers by kind: identifier 70, data-testid 14, route 2

(a) top identifiers:
- `naam` (identifier, 23x) `src/components/runtime/ProcestCaseStatusPanel.vue:102`
- `datumStatusGezet` (identifier, 2x) `src/components/runtime/ProcestCaseStatusPanel.vue:69`
- `kenmerk` (identifier, 2x) `src/composables/useProcestCase.js:225`
- `smart-paste-field-naam` (data-testid, 3x) `tests/components/page-editor/FormPageEditor.smartPaste.spec.js:84`
- `smart-paste-proposal-naam` (data-testid, 3x) `tests/components/page-editor/PreviewSandbox.spec.js:477`
- `smart-paste-field-adres` (data-testid, 2x) `tests/components/page-editor/FormPageEditor.smartPaste.spec.js:94`
- `/apps/openregister/api/objects/pipelinq/onderwerp` (route, 1x) `tests/composables/useDebugLog.spec.js:19`
- `/Eisen tuinvergunning.md` (route, 1x) `tests/services/documentPicker.spec.js:32`

(b) Dutch translation keys / manifest labels:
- `bouwvergunning` `src/components/page-editor/fields/AppliesToPanel.vue:69`
- `Uw gegevens` `src/components/page-editor/fields/FormLayoutBuilder.vue:51`
- `uw-gegevens` `src/components/page-editor/fields/FormLayoutBuilder.vue:61`
- `Uw aanvraag is ontvangen. U hoort binnen acht weken van ons.` `src/components/page-editor/fields/RegistrationFormEditor.vue:192`

(c) Dutch comments:
- `* opencatalogi 13 docudesk 12 openbuild 12 openconnector 10 * hermiq 8 pipelinq 7 * softwa` `tests/Stubs/Contract/ObjectServiceInterface.php:27`
- `_zoek` `tests/composables/useProcestCase.spec.js:92`

standard-mandated (kept):
- `Rol van de aanvrager` `src/components/page-editor/fields/FormLayoutBuilder.vue:157` [ZGW API (VNG)]
- `statustypeOmschrijving` `src/components/runtime/ProcestCaseStatusPanel.vue:102` [ZGW API (VNG)]
- `identificatie` `src/components/runtime/ProcestCaseStatusPanel.vue:179` [ZGW API (VNG)]

frozen:
- `hello-message-voorbeeld-title-1-1` `lib/Settings/buildiq_mock_register.json:28` [object-slug]
- `hello-message-voorbeeld-title-2-2` `lib/Settings/buildiq_mock_register.json:37` [object-slug]
- `hello-message-voorbeeld-title-3-3` `lib/Settings/buildiq_mock_register.json:46` [object-slug]

(d) board ids referenced (88 distinct Dutch): BqActiesBewerken, BqAgentBewerken, BqAppActies, BqAppBereik, BqAppInstellingen, BqAppInstellingenpagina, BqAppKaartpagina, BqAppKopieren, BqAppVerwijderen, BqAppWerking, BqAutomatiseringBewerken, BqAutomatiseringTesten ...

### hermiq

Unique Dutch identifiers by kind: identifier 59, route 17, schema-property 9, file-name 5, css-class 2

(a) top identifiers:
- `AlgoritmekaderMapperInterface` (identifier, 4x) `lib/Controller/AiFeatureController.php:42`
- `AlgoritmekaderMapper` (identifier, 5x) `lib/Service/AlgoritmekaderMapper.php:43`
- `ondataavailable` (identifier, 5x) `src/components/DictateButton.vue:46`
- `AlgoritmekaderMapperInterface.php` (file-name, 1x) `lib/Kernel/Contracts/AlgoritmekaderMapperInterface.php:0`
- `AlgoritmekaderMapper.php` (file-name, 1x) `lib/Service/AlgoritmekaderMapper.php:0`
- `generate-opengemeenten-icons.mjs` (file-name, 1x) `scripts/generate-opengemeenten-icons.mjs:0`
- `ai-feature-register__algo--gepubliceerd` (css-class, 1x) `src/views/AiFeatureRegister.vue:704`
- `ai-feature-register__algo--ingetrokken` (css-class, 1x) `src/views/AiFeatureRegister.vue:708`
- `zaaknummer` (schema-property, 1x) `lib/Settings/hermiq_mock_register.json:2629`
- `categorie` (schema-property, 1x) `lib/Settings/hermiq_mock_register.json:2664`

(b) Dutch translation keys / manifest labels:
- `Algoritmeregister` `src/views/AiFeatureRegister.vue:289`

(c) Dutch comments:
- `* * "Vragen voordat een agent namens mij mailt of iets verstuurt".` `lib/Service/PersonalPreferences.php:38`
- `* * "Melding als een run klaar is".` `lib/Service/PersonalPreferences.php:52`
- `227 icons. 3 skipped: bezwaar-en-beroep, f-1, meeuwenoverlast` `src/icons/openGemeentenIcons.js:8`

standard-mandated (kept):
- `verzoek` `lib/Repair/SeedMaturityExampleSkills.php:309` [ZGW API (VNG)]
- `omschrijving` `lib/Settings/hermiq_mock_register.json:2660` [ZGW API (VNG)]

frozen:
- `agent-voorbeeld-name-1-1` `lib/Settings/hermiq_mock_register.json:28` [object-slug]
- `agent-voorbeeld-name-2-2` `lib/Settings/hermiq_mock_register.json:60` [object-slug]
- `agent-voorbeeld-name-3-3` `lib/Settings/hermiq_mock_register.json:92` [object-slug]

(d) board ids referenced (23 distinct Dutch): DqInstellingenAlgemeen, DqZaakAssistent, HmAgentBewerken, HmAlgoritmeregister, HmBeheer, HmContexten, HmEvaluatie, HmGeheugen, HmGoedkeuringen, HmKoppelingen, HmMijnInstellingen, HmPlakkenOmInTeVullen ...

### hydra

Unique Dutch identifiers by kind: identifier 86, route 19, file-name 3

(a) top identifiers:
- `/zoeken?_page=1` (route, 3x) `scripts/tilburg-woo-ui/shoot.mjs:59`
- `wilco` (identifier, 2x) `scripts/create-labels.sh:53`
- `onderwerp` (identifier, 2x) `scripts/films/woo-journeys.mjs:128`
- `zaakafhandelapp` (identifier, 2x) `scripts/fleet-sync/info-xml.sh:52`
- `/mijn-omgeving` (route, 2x) `scripts/tilburg-woo-ui/shoot.mjs:82`
- `/beheer` (route, 2x) `scripts/tilburg-woo-ui/shoot.mjs:83`
- `generate-toegankelijkheidsverklaring.sh` (file-name, 1x) `scripts/generate-toegankelijkheidsverklaring.sh:0`
- `regen-sbom.sh` (file-name, 1x) `scripts/regen-sbom.sh:0`
- `test-regen-sbom.sh` (file-name, 1x) `scripts/test-regen-sbom.sh:0`

(c) Dutch comments:
- `(valtimo/openzaak/opentalk/openklant), external repos (Softwarecatalogus,` `scripts/fleet-sync/sync.sh:99`
- `verklaring per the Besluit digitale toegankelijkheid overheid (mandatory` `scripts/generate-toegankelijkheidsverklaring.sh:9`
- `[--en] \` `scripts/generate-toegankelijkheidsverklaring.sh:30`

standard-mandated (kept):
- `omschrijving` `scripts/films/woo-journeys.mjs:128` [ZGW API (VNG)]
- `openzaak` `scripts/fleet-sync/info-xml.sh:55` [ZGW API (VNG)]
- `openklant` `scripts/fleet-sync/info-xml.sh:55` [ZGW API (VNG)]

frozen:
- `zaakregister` `scripts/test-fixtures/effective-manifest/broken/lib/Settings/brokenapp_register.json:7` [ZGW API (VNG)]

(d) board ids referenced (42 distinct Dutch): BqAppInstellingenpagina, DcBeheerSysteem, DqBeheerGeavanceerd, DqBeheerinstellingen, DqInstellingenAlgemeen, DqVthInstellingen, DqZijbalk, FqInstellingen, HmBeheer, HuInstellingen, IqBeheerKoppelingen, IqBeheerinstellingen ...

### keepiq

Unique Dutch identifiers by kind: identifier 53, route 2

(a) top identifiers:
- `voornaam` (identifier, 2x) `browser-extension/src/autofill/fields.ts:603`
- `achternaam` (identifier, 2x) `browser-extension/src/autofill/fields.ts:604`
- `telefoon` (identifier, 2x) `browser-extension/src/autofill/fields.ts:42`
- `Bank/Sparen` (route, 4x) `tests/Unit/Service/MigrationWorkPageRecordTest.php:139`
- `Werk` (route, 1x) `tests/Unit/Service/MigrationWorkPageRecordTest.php:141`

standard-mandated (kept):
- `vervaldatum` `browser-extension/src/autofill/fields.ts:431` [ZGW API (VNG)]

(d) board ids referenced (64 distinct Dutch): KqApparaatGoedkeuren, KqApplicatie, KqApplicatieRegistreren, KqApplicaties, KqArchief, KqBeheerAlgemeen, KqBeheerApplicaties, KqBeheerAudit, KqBeheerBeleid, KqBeheerMensen, KqBeveiligdBericht, KqBevestigMetHoofdwachtwoord ...

### planninq

Unique Dutch identifiers by kind: identifier 38, file-name 1, route 1

(a) top identifiers:
- `bram` (identifier, 6x) `tests/e2e/board-filters.spec.ts:30`
- `/Projecten/Overleg/Presentielijst.docx` (route, 4x) `tests/vitest/taskLinkedFiles.spec.js:12`
- `BRAM` (identifier, 3x) `tests/e2e/board-filters.spec.ts:22`
- `VERGUNNING` (identifier, 2x) `tests/e2e/shared-workflow.spec.ts:29`
- `projects-view-borden.spec.ts` (file-name, 1x) `tests/e2e/projects-view-borden.spec.ts:0`

standard-mandated (kept):
- `zaakUuid` `src/views/TaskDetail.vue:1062` [ZGW API (VNG)]

Dutch legal terms:
- `bezwaar` `tests/e2e/shared-workflow.spec.ts:97` [Awb]

frozen:
- `demo-workflow-vergunningverlening` `lib/Settings/planninq_mock_register.json:1853` [object-slug]
- `demo-workflow-communicatie` `lib/Settings/planninq_mock_register.json:1923` [object-slug]

(d) board ids referenced (64 distinct Dutch): DcRapportages, DqAanbesteding, DqCatalogus, DqDoorlooptijd, DqOverdragen, DqProcesanalyse, DqSociaalDomein, DqWerkbord, DqZaak, DqZaakGerelateerd, DqZaaktypeOverzicht, DqZaaktypeVelden ...

### larpinq

Unique Dutch identifiers by kind: identifier 24

(a) top identifiers:
- `karel` (identifier, 6x) `tests/e2e/care-details.spec.ts:44`
- `joris` (identifier, 4x) `tests/e2e/help-desk.spec.ts:27`
- `$joris` (identifier, 3x) `tests/unit/Service/RegistrationChangeServiceTest.php:165`

(c) Dutch comments:
- `(openregister#3270, zaakafhandelapp#619).` `appinfo/routes.php:159`

standard-mandated (kept):
- `selectedZaakIcon` `css/main.css:43` [ZGW API (VNG)]

frozen:
- `ability-voorbeeld-name-1-1` `lib/Settings/larpinq_mock_register.json:28` [object-slug]
- `ability-voorbeeld-name-2-2` `lib/Settings/larpinq_mock_register.json:39` [object-slug]
- `ability-voorbeeld-name-3-3` `lib/Settings/larpinq_mock_register.json:50` [object-slug]

(d) board ids referenced (26 distinct Dutch): LrAanmelding, LrAanmeldingen, LrBeheerinstellingen, LrEvenement, LrEvenementInchecken, LrFactie, LrInstellen, LrKarakter, LrKarakterStatistieken, LrKarakterbladDownloaden, LrKarakters, LrPersoonlijkeInstellingen ...

### thematiq

Unique Dutch identifiers by kind: identifier 17, route 2, file-name 2

(a) top identifiers:
- `Nieuw` (identifier, 1x) `css/workplace-apps/deck.css:390`
- `behandeling` (identifier, 1x) `css/workplace-apps/deck.css:401`
- `controle` (identifier, 1x) `css/workplace-apps/deck.css:411`
- `/apps/thematiq/img/logos/voorbeeld.svg` (route, 1x) `tests/Unit/Service/AssistantMarkServiceTest.php:119`
- `/zonder-label` (route, 1x) `tests/Unit/Service/NotFoundCopyServiceTest.php:193`
- `acties.spec.ts` (file-name, 1x) `tests/e2e/livepass/acties.spec.ts:0`
- `example-gemeente-set.spec.ts` (file-name, 1x) `tests/e2e/spec-coverage/example-gemeente-set.spec.ts:0`

(c) Dutch comments:
- `* * VNG (Vereniging Nederlandse Gemeenten) Design Tokens` `css/tokens/vng.css:1`
- `* * Basisschool De Wilgenboom Design Tokens` `css/tokens/wilgenboom.css:1`
- `Basisschool De Wilgenboom palette` `css/tokens/wilgenboom.css:40`

standard-mandated (kept):
- `generateRijkshuisstijl` `scripts/build-tokens.js:24` [NL Design System (component library names)]

(d) board ids referenced (65 distinct Dutch): DqDagAfsluiten, DqKop, DqMijnTeam, DqMijnWerk, DqPostvak, DqTaak, DqTermijnen, DqWerkbord, DqZaak, DqZaakContact, DqZaaktypeOverzicht, DqZaken ...

### versioniq

Unique Dutch identifiers by kind: identifier 5, file-name 2

(a) top identifiers:
- `VersRange` (identifier, 3x) `lib/Service/Advisory/NcscDocument.php:163`
- `$vers` (identifier, 2x) `lib/Service/Advisory/VersRange.php:43`
- `VersRange.php` (file-name, 1x) `lib/Service/Advisory/VersRange.php:0`
- `vers` (identifier, 1x) `lib/Service/Advisory/VersRange.php:44`
- `VersRangeTest.php` (file-name, 1x) `tests/unit/Service/Advisory/VersRangeTest.php:0`

(d) board ids referenced (9 distinct Dutch): VqAppVersies, VqAutomatischeUpdates, VqBeveiligingsadviezen, VqBronnen, VqHistorie, VqInstalleren, VqInstellingen, VqOntdekken, VqVersieTerugzetten

