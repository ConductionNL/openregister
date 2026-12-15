# routes-attribute-routing log

## 2026-12-15T09:32:49Z ag-8: step 1 survey (no PR yet)
openregister main appinfo/routes.php = 2704 lines. Read-only survey; nothing moved.

### Design constraints found before any batch
1. **Not ApiRoute.** `#[ApiRoute]` registers OCS routes (/ocs/v2.php/apps/openregister/...), which changes every URL. These are index.php routes, so the attribute is `#[FrontpageRoute(verb, url, requirements, defaults)]` (NC 29+). The prompt's "ApiRoute" applies only to routes that already live under ocs (none found in routes.php's `routes`/`resources`).
2. **The version alias wrapper.** routes.php is `return ApiPathAliases::withVersionedPaths([...])`: every unversioned `/api/<path>` becomes ONE route `/api{action}/<path>` with `action` in {'', '/v1'} (lib/Middleware/Support/ApiPathAliases.php; RENAMED list and StandardProtocolPaths excluded). An attribute route bypasses that wrapper, so each moved route must spell the aliased form itself (`url: '/api{action}/setup/status', requirements: ['action' => ...]` exactly as withVersionedPaths emits it) or lose its /api/v1/ path. Batch 0 should add a helper/constant for that requirement and a test that every attribute route under /api/ carries it unless versioned/standard.
3. **Runtime readers of routes.php** (they would silently see fewer routes): lib/Service/Observability/RouteTemplates.php (require of appinfo/routes.php for endpoint labels, line ~157), lib/Middleware/Support/ApiPathAliases::expanded() consumers, lib/Middleware/Support/LeanRouter.php (list checked against routes.php), lib/AppHost/ObservabilityWiring.php, lib/AppHost/Routes.php (the leaf-app route builder: leaf apps' routes.php is one statement built by OR; unaffected by OR's own move but must keep working). Each needs to read the router's collected table (attributes + file) before batch 1.
4. **Ordering.** `dashboard#catchAll` `/{path}` with `(?!api/).+` is last in routes.php; check where NC32's router puts attribute routes relative to file routes and resources (Router::loadRoutes / RouteParser) before moving any route that a catch-all could shadow.
5. **Tests reading routes.php** (about 40): tests/Unit/Support/DeclaredRoutes.php (the shared reader: `ApiPathAliases::expanded(routes: require appinfo/routes.php)`), tests/Unit/Architecture/* (RouteTableIsUnique, RouteNameUniqueness, WriteRoutesRequireRequestToken, RouteParametersAvoidRouterKeys, ...Reachable), tests/Unit/Controller/*Route*Test, Platform/RoutePostureTest, scripts/newman-route-coverage.py (+ tests/.newman-route-baseline.json). Most go through DeclaredRoutes, so teaching DeclaredRoutes to add attribute routes covers them; grep the rest.

### Fleet gates reading routes.php (.github hydra-gates @ 608d2afb)
- run-hydra-gates.sh inline: gate 5 route-auth, gate 14 route-reachability, gate 25 contract-coverage, gate 30 public-monitoring, gate 46 spec-anchor (incidental), gate 125 dialog-shell (incidental).
- helpers with NO attribute support: check_contract_coverage.py, check_orphaned_write_capability.py (gate 57: a routed method counts as called), check_public_endpoint_throttling.py, controller_resolver.py, sig_file_floor.py, check_csrf_callers.py, lint-router-history-mode.sh, check_newman_reach.py.
- helpers that already read ApiRoute/FrontpageRoute: check_orphan_auth.py, check_openregister_dependency_shape.py (reuse their parser).
- Risk if skipped: gate 14 would report every attribute-routed method as unrouted (FAIL, loud) but gate 5 route-auth and gate 57 would quietly lose subjects.

### Next
Step 1 proper: one PR on ConductionNL/.github teaching gates 5, 14, 25, 30, 57 and the throttling/contract helpers to read `#[FrontpageRoute]`/`#[ApiRoute]` (shared parser in controller_resolver.py, test per gate proving an attribute route is checked). Then OR batch 0: DeclaredRoutes + RouteTemplates + LeanRouter read the collected table, the version-alias helper, and the route-table snapshot test.
