## 1. Query boundary

- [x] 1.1 `MagicRbacHandler::hasConditionalRulesBypassingMultitenancy()` lifts the filter only for an admin or a held marked rule without match.
- [x] 1.2 `MagicRbacHandler::hasCrossOrganisationBranch()`, `getCrossOrganisationBranch()` and `getCrossOrganisationBranchSql()` widen the filter by the held marked rules' matches (replaces the public-only branch).
- [x] 1.3 `publicReadLiftsOrganisationFilter()` lifts only for anonymous callers and admins; `MagicSearchHandler::resolveMultitenancyFlag()` and `ObjectService::searchMultitenancy()` follow it.
- [x] 1.4 Every read path takes the decision from the same methods: list (QueryBuilder), union search, facets, count, single read, aggregation (falls back to the list when a branch exists).

## 2. Authoring

- [x] 2.1 `Schema::validateAuthorizationRule()` refuses a non-boolean `crossOrganisation`.
- [x] 2.2 `DepartmentMatrixCompiler` carries a row's marker into the compiled rule; the decision reads the resolved block.
- [x] 2.3 Schema and register lookups read `{"group": "public"}` with no match as public (`ReadRuleTenancy::readsPublicUnconditionally()`).

## 3. Migration

- [x] 3.1 Repair step `MarkImplicitCrossOrganisationReadRules`, post-migration.

## 4. Tests

- [x] 4.1 Tenancy probe across list, union, facets, single read and aggregation for each rule kind, marked and unmarked.
- [x] 4.2 Repair step, validator and compiler unit tests.

## 5. Fleet

- [x] 5.1 One marker PR per app with an intended crossing, stacked on this change.
  BLOCKED on each app's own decision which read rules are meant to cross (handed over 5 Dec 08:37Z); buildiq done (buildiq#2084), the repair step marks the stored rules meanwhile.
  integriq done (integriq#4363, 5 Dec, lane integriq-1): `exchange_rate` and `addresses` (reference data stored once) carry the marker; every other integriq read rule is tenant data or admin-only and stays unmarked.
  stackiq done (5 Dec, app lane stackiq, checked on development): the public catalogue reads (published organisations, modules, connections, services, reference models and reviews), provider and consumer reads of usage and connections, the catalogue admins' contract, AI system and technology component reads and an assignee's own attestation requests carry the marker (stackiq#1416 and the later builds). The two unmarked rules with a match (`attestationRound` / `attestationRequest`, `scopeOrganisation` = `$organisation`) are meant to stay inside the caller's organisation.
  filinq done (filinq#2679, 5 Dec, lane filinq): `selectielijstEntry` (the instance's selectielijst), `documentFinalityRule` and `intakeRoutingRule` (a consuming app's declarations about its record types) and `fieldFillProfile` (what the owning app lets a model suggest) carry the marker; register 8.118.0. Every other filinq read rule is tenant data, admin-only or a self-match and stays unmarked. Full filinq unit suite green (8815).
  dossiq done, no marker needed (6 Dec, lane dossiq-4, checked on development fdafd835): its 148 schema read rules hold no `public` rule; they are staff, sensitive, privacy, social-domain and admin groups over tenant case data, and self-matches (`$userId` on absentee, substitute, createdBy, assignee, accessUsers, `$user.groups` on accessGroups), all meant to stay inside the caller's organisation. The `dossiq-background-service` group is the write account of cron jobs, whose reads run without RBAC (`BackgroundServiceAccount`), so it needs no crossing either. No dossiq PR.
  pipelinq done (pipelinq#4669, 6 Dec, lane dossiq-4): the two `public` read rules on `product` (a published, current service) carry the marker; register 1.16.0. Its other 70 read rules (sales, the system user, plain authenticated, call review, self-matches, the background service) are tenant data or self-matches and stay unmarked.
  portaliq done (portaliq#3792, 6 Dec, lane dossiq-4): the public read rules of `menu`, `glossaryTerm` and a published `page` carry the marker; register 0.177.0. Staff, admin and the report owner's self-matches stay unmarked.
  launchpad done, no marker needed (6 Dec, lane dossiq-4, development f2c4711): its three read rules are Dashboard audience matches (audienceUsers, audienceGroups, audienceEveryone), meant to stay inside the caller's organisation. No launchpad PR.
  opencatalogi done (checked 6 Dec, lane dossiq-4, development 7cd5f4e): all 16 of its `public` read rules (theme, catalog, publication, documentReference, notice, knowledgeArticle and the rest of the public surface) already carry the marker; the admin, plain authenticated and moderator rules stay unmarked. No new PR.
  decidiq done, no new PR (checked 6 Dec, lane dossiq-4, development 76a5b75): its 28 `public` read rules (published decisions, participatory budgets, public consultations and approved reactions, publication payloads, board evaluations and the published register fragments) already carry the marker; the `$organisation` matches bind `_organisation` itself and the administrator, secretariat, member and plain authenticated rules stay unmarked. The register-level `public` read is the register, not its rows.
  humaniq done (humaniq#1434, 6 Dec, lane dossiq-4): the `public` read rule on a published `Vacancy` carries the marker (REQ-RCV-005, a visitor has no organisation); register 0.71.0, mock mirrored, Settings PHPUnit 106 OK. HR, payroll, admin, plain authenticated, the authenticated published-vacancy read and the self and manager matches stay unmarked.
  hermiq, keepiq, larpinq, learniq, planninq, shillinq, thematiq and versioniq done, no marker needed (checked 6 Dec, lane dossiq-4, each on its development head): none has a `public` read rule or a match that binds a field to the caller's organisation; their read rules are named groups, plain `authenticated` and self or role matches over tenant data (keepiq, thematiq and versioniq declare no read rules). learniq's `client-organisation` is the case the proposal names: its plain group rules now narrow, as intended.
  With these, every fleet app with a register (19) is checked; the repair step marks stored rules on existing instances.
  decidiq done, no new marker needed (checked 6 Dec, lane decidiq, development 76a5b757): all 28 conditional `public` read rules (Decision's published rule, the publicationDate-gated public surfaces such as ParticipatoryBudget, PublicConsultation, BoardEvaluation, Toezegging, Raadsinformatiebrief, Regeling, GoverningDocument, MandateRemuneration, MeetingBroadcast and the rest of register.d) already carry the marker. The governance-body rules on MeetingPack, AgendaItem and DigitalDocument bind `governanceBody` through `$memberOf` over participant rows, so they cross by shape, as intended (a body member reads the body's papers). The closed agenda-item and document rules pin `_organisation` to `$organisation` and stay inside. The register baseline's plain `public` read is the unconditional public rule. No decidiq PR.

> 5 Dec (or-04): the rbac-scopes delta archives now. The MODIFIED block keeps the eight scenarios the canonical spec still had, each rewritten to this change's rule (a rule crosses only with `"crossOrganisation": true`): the crossing examples carry the marker, the ones that stay inside are unchanged. `openspec archive` dry run on a copy: + 2, ~ 1, applied. 5.1 stays open (DECISION or-x1).
