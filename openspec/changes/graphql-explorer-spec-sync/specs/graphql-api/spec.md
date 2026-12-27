# graphql-api Specification (delta)

## MODIFIED Requirements

### Requirement: The GraphQL endpoint MUST include an interactive GraphiQL explorer
A GraphiQL IDE MUST be served at `/api/graphql/explorer` for developers to explore the schema and test queries. `GraphQLController.explorer()` MUST answer a template response that loads the explorer from the app's own bundle, so the explorer works on an instance whose content security policy blocks outside scripts.

#### Scenario: Access GraphQL IDE
- @e2e exclude the page itself is covered by REQ-APIX-001's explorer e2e; the response shape is a controller contract asserted by phpunit:Controller\GraphQLControllerExplorerTest::testTheExplorerIsTheBundledTemplate and phpunit:Controller\GraphQLControllerExplorerTest::testTheTemplateLoadsTheBundledEntryAndNoOutsideScript
- **GIVEN** an authenticated user navigates to `/api/graphql/explorer`
- **WHEN** `GraphQLController.explorer()` is called (annotated with `@NoAdminRequired`, `@NoCSRFRequired`)
- **THEN** a `TemplateResponse` on the `graphqlExplorer` template MUST be returned with status 200
- **AND** the template MUST load the bundled `graphqlExplorer` entry and MUST NOT load any script from outside the instance
- **AND** the bundled explorer MUST post queries to the endpoint URL (`/apps/openregister/api/graphql`) through the Nextcloud HTTP client, which sends the CSRF `requesttoken` header
- **AND** `defaultEditorToolsVisibility` MUST be set to `true`

#### Scenario: Content Security Policy for explorer
- @e2e exclude a response header with no screen of its own; asserted by phpunit:Controller\GraphQLControllerExplorerTest::testThePolicyAllowsNoOutsideOrInlineScript
- **GIVEN** the explorer is served from the app bundle
- **WHEN** `explorer()` sets the content security policy
- **THEN** the policy MUST NOT allow `https://unpkg.com` or any other outside script domain
- **AND** `script-src` MUST NOT allow `'unsafe-inline'`, and no directive MUST allow `'unsafe-eval'`
- **AND** `worker-src` MUST be `'self'`, for the editor's workers
