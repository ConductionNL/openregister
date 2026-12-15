# routes-attribute-routing: what the move must respect (pool cc-8, 15 Dec 2026)

Measured on openregister main a1c27bc4 / feature/refactoring e2bc93ed, against nextcloud/server stable32
`lib/private/Route/Router.php` and `lib/private/AppFramework/Routing/RouteParser.php`.

## How Nextcloud registers attribute routes
- `Router::getAttributeRoutes()` scans ONLY files directly in `lib/Controller/` whose name ends in
  `Controller.php` (non-recursive DirectoryIterator) and reflects `OCA\OpenRegister\Controller\<File>`.
- Route name = class short name minus `Controller` + `#` + method; RouteParser lowercases the whole
  Symfony name, so `Objects#index` and `objects#index` are the same route. Snake-case names differ:
  `linked_entity#x` -> `openregister.linked_entity.x`, attribute -> `openregister.linkedentity.x`
  (5 routes; grep linkToRoute/linkToOCSRouteAbsolute before moving LinkedEntity).
- `#[ApiRoute]` is an OCS route (`/ocs/v2.php/apps/openregister/...`). openregister's `/api/...`
  routes are index.php routes: use `#[FrontpageRoute]`, never `#[ApiRoute]`.
- Attribute routes are added BEFORE routes.php, in DirectoryIterator order (filesystem order, not
  sorted) across files and method declaration order within a class.

## Consequences for openregister
1. Not movable by attribute (stay in routes.php, or the class moves first):
   - 49 controllers in component directories (Notifications 18, Search 14, Files 9, AppHost 7, Mcp 1);
   - every `Settings\...` controller in lib/Controller/Settings/ (69 routes, namespaced names).
2. Route order. routes.php (1291 entries after folding) has 120 order-dependent pairs (a later route's
   pattern also matches an earlier route's URL), 73 across controllers; 40 of those are
   `dashboard#catchAll`, which stays last in routes.php and is safe. The other 33 pairs shadow when the
   generic route moves to an attribute while the specific one stays in routes.php, and are
   nondeterministic when both are attributes in different files. Generic routes involved:
   objects#create/#index/#show/#postPatch/#destroy (`/api/objects/{register}/{schema}[/{id}]`),
   schemas#show, registers#show, configurations#show, flow#show, fileExtraction#show,
   linkedEntity#removeObjectLink. Rule for the batches: a generic route moves only together with
   requirements that exclude the specific URLs, or last, or not at all.
3. `ApiPathAliases::withVersionedPaths()` folds every `/api/x` route into `/api{action}/x` with
   `requirements: ['action' => '(?:/v1)?'], defaults: ['action' => '']`, and folds the 9 deprecated
   `resources` into plain routes. An attribute must spell the folded URL itself, and every reader of
   `ApiPathAliases::expanded()` (OpenAPI/route parity) must also read attributes.
4. Fleet gates: .github#1068 teaches gates 5 and 14 and the routed-controller table to read attributes
   (control pair proves the old runner passed an unguarded attribute-routed method). Still
   routes.php-only: check_contract_coverage, check_csrf_callers, check_public_endpoint_throttling,
   check_orphaned_write_capability, sig_file_floor, gates 25/30 (next PR on .github).

## Alternative worth a coordinator look
Splitting routes.php into per-group files under appinfo/routes/ (routes.php = `array_merge` of
`require`s) keeps registration order, the /v1 folding and every reader intact, and only needs the gates
to follow the requires. Whether the external scan then sees smaller units is the open question.

## Readers of routes.php inside openregister (step before any batch)
82 files name routes.php. Real readers (not comments) that would lose moved routes:
`lib/Service/Observability/RouteTemplates.php` (endpoint labels at runtime), `lib/AppHost/Routes.php`,
`ApiPathAliases::expanded()` callers, 12 tests in tests/Unit/Architecture (RouteTableIsUnique,
RouteNameUniqueness, route-reachability tests), 3 in tests/Unit/Contract, 18 in tests/Unit/Controller,
tests/e2e/ci (11), tests/integration (4), tests/newman. A shared `declared routes` reader (attributes +
routes.php, the same collection the snapshot test builds) should replace their `require routes.php`
before the first batch, or each batch breaks a handful of them.

## Snapshot test
`tests/Unit/Architecture/RouteTableSnapshotTest.php` (branch cloud/routes-attr-0 on openregister):
builds the effective table as Nextcloud 32 does (attributes, then routes.php), compares name / verb /
URL / requirements / defaults / postfix with a snapshot of main, and fails when an order-dependent
pair is reversed or split over two attribute files.

## Done so far (15 Dec, cc-8)
- .github#1068 (MERGE PLEASE): gates 5 and 14 read attribute routes.
- openregister#15995 merged: RouteTableSnapshotTest + snapshot. #15996 merged: DeclaredRoutes::expanded() for 31 tests.
- .github#1069 (MERGE PLEASE after #1068): contract coverage + orphaned write read attributes.
- Next: .github follow-up for the remaining checkers (csrf callers, throttling,
  sig_file_floor, gate 30); then batch 1 = a self-contained lib/Controller group with no order pairs
  (e.g. setup#*, exampleSet#*), moved with the folded /api{action} URL, snapshot test green.
