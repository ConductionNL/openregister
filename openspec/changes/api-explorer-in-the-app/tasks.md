# Tasks: api-explorer-in-the-app

Spec: `specs/graphql-api/spec.md#requirement-req-apix-001-the-api-can-be-tried-from-inside-the-app` for every task.

## 1. Bundle the GraphQL explorer and drop unpkg.com

- [x] 1.1 Add `graphiql` 5.x with its peers `react` and `react-dom` 18 and `graphql` 16 to `package.json` (versions checked with `npm view` before adding), and a webpack entry `graphqlExplorer` in `webpack.config.js` pointing at a new `src/graphqlExplorer.js`. That file mounts GraphiQL with a fetcher that posts to `generateUrl('/apps/openregister/api/graphql')` through `@nextcloud/axios`, so the session and `requesttoken` are sent. Built: graphiql 5.4, react/react-dom 18.3, graphql 16.15; the fetcher is `src/services/graphqlExplorerFetcher.js` (jest spec beside it). The entry and its editor workers are kept out of the shared vendor chunk, so the main app page does not load React or the editor.
- [x] 1.2 In `lib/Controller/GraphQLController.php`, make `explorer()` return a `TemplateResponse` on a new `templates/graphqlExplorer.php` that loads the bundled entry with `Util::addScript('openregister', 'openregister-graphqlExplorer')`. Remove the inline HTML (the `graphiql@3` stylesheet and scripts from unpkg.com) and the `addAllowedScriptDomain('https://unpkg.com')`, `'unsafe-inline'`, style and font domain entries. Built in `lib/Search/Controller/GraphQLController.php` (where the controller lives); the template loads the entry through `ScriptManifestLoader::addEntryScripts`, which falls back to `Util::addScript('openregister', 'openregister-graphqlExplorer')`. The policy is Nextcloud's default plus `worker-src 'self'` for the editor's workers.
- [x] 1.3 Red first: extend `tests/Unit/Controller/GraphQLControllerExplorerTest.php` so the explorer response's CSP holds no `unpkg.com` and no `'unsafe-inline'`. Asserted for `script-src` (and no `'unsafe-eval'` anywhere): Nextcloud's default `style-src` keeps `'unsafe-inline'` on every page, so the whole-policy assertion would refuse the default policy itself.
- [x] 1.4 `tests/e2e/ci/api-explorer.spec.ts`: open `/apps/openregister/api/graphql/explorer`, run `{ __typename }`, read the result, and assert no request left the instance.

## 2. API page with try-it and samples

- [x] 2.1 Register a page in `src/manifest.json`: `id: registerApi`, `route: /registers/:id/api`, `type: custom`, `component: RegisterApi`, with a `_note` naming REQ-APIX-001.
  - Done: page `registerApi` in `src/manifest.json` and `RegisterApi` in `src/registry.js` (`registry.spec.js` lists it); `npm run check:manifest` passes.
- [x] 2.2 `src/views/register/RegisterApi.vue`: read `/api/registers/{id}/oas` and list each schema's operations (list, read, create, update, patch, delete). "Try it" fills the path and body, runs the call as the signed-in user through `@nextcloud/axios`, and shows the status and JSON response. A link opens the GraphQL explorer from task 1.
  - Done: `src/views/register/RegisterApi.vue` over `src/services/registerApiOperations.js` (the schema operations under `/objects/` of the register's OpenAPI document, grouped by schema). Path parameters and a JSON body are typed per operation; Send request runs it through `@nextcloud/axios` and shows the status and the JSON, an error answer included; curl and fetch samples come from `apiSamples()` against the document's server; the GraphQL explorer is linked on this instance. Tests: `RegisterApi.spec.js` (9), `registerApiOperations.spec.js` (8).
- [x] 2.3 `src/services/apiSamples.js`: a pure function from an operation, its parameters and the instance URL to a curl sample (with an app password placeholder) and a `fetch` sample. `RegisterApi.vue` shows both under each operation. Built as the pure function; `RegisterApi.vue` shows the samples once task 2.2 exists.
- [x] 2.4 Add an "API" action to the register screen header in `src/views/register/RegisterDetail.vue` that routes to `registerApi`.
  - Done: an "API page" button in the register screen's header actions, shown once the register is known. Tests: `RegisterDetail.mount.spec.js` (the button routes to `registerApi` with the register id; no button while the register is missing).
- [x] 2.5 Red first: `src/services/apiSamples.spec.js` asserts the curl and fetch samples for a list and a create call.
- [x] 2.6 Extend `tests/e2e/ci/api-explorer.spec.ts`: from the register screen open API, run the list operation on a seeded schema, see the seeded object in the response and the curl sample for the same call.
  - 2026-11-29: `tests/e2e/ci/api-explorer.spec.ts`, 2/2 on NC 34 + PostgreSQL 16 with a fresh build. 1.4: the explorer page answers 200, GraphiQL mounts, `{ __typename }` run with Ctrl+Enter posts to `/apps/openregister/api/graphql` and answers `data.__typename: "Query"`, the response pane shows it, and every request the page made has the instance's origin (the recorder is checked to have seen the GraphQL call). 2.6: from the register screen's `API page` action to `/registers/{id}/api`, the seeded schema's `GET /objects/<register>/<schema>` operation is sent, answers `Response: 200` with the seeded object's title, and its curl sample names the same path.

## 3. Verification

- [ ] 3.1 Each task above has a PHPUnit or jest test that is red before the code and green after.
- [ ] 3.2 Run `composer check:strict`, `npm run lint`, `stylelint`, `test:l10n`, `check:specs` and the hydra gates once before push.
- [ ] 3.3 `openspec validate api-explorer-in-the-app --strict`.
