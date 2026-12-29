## MODIFIED Requirements

### Requirement: Tier 1 Discovery Catalog
The system SHALL expose a public endpoint at `GET /api/mcp/v1/discover` that returns a compact JSON catalog of all capability areas without requiring authentication, enabling AI agents to understand the full API surface in a single request.

#### Scenario: Agent discovers available capabilities
@e2e exclude an HTTP contract (200 JSON catalogue on public GET /api/mcp/v1/discover) with no screen of its own; asserted by PHPUnit
- **GIVEN** the MCP discovery endpoint is deployed
- **WHEN** an unauthenticated client sends `GET /api/mcp/v1/discover`
- **THEN** the response MUST be HTTP 200 with Content-Type `application/json`
- **AND** the response MUST include a `version` field with value `"1.0"`
- **AND** the response MUST include a `name` field with value `"OpenRegister"`
- **AND** the response MUST include a `description` field summarizing the platform
- **AND** the response MUST include a `base_url` field with the app's base path generated via `IURLGenerator`
- **AND** the response MUST include a `capabilities` array with at least 9 entries

#### Scenario: Capability entry structure
@e2e exclude an HTTP contract (id, name, description, href on each capability of GET /api/mcp/v1/discover) with no screen of its own; asserted by PHPUnit
- **GIVEN** the discovery endpoint returns a capabilities array
- **WHEN** an agent reads a capability entry
- **THEN** each entry MUST contain `id` (kebab-case string), `name` (human-readable label), `description` (one concise sentence), and `href` (absolute URL to Tier 2 detail built from route `openregister.mcp.discoverCapability`)

#### Scenario: Authentication object in discovery response
@e2e exclude an HTTP contract (authentication object in GET /api/mcp/v1/discover) with no screen of its own; asserted by PHPUnit
- **GIVEN** the discovery endpoint is called
- **WHEN** the response is returned
- **THEN** the response MUST include an `authentication` object with `type` set to `"basic"`, a `description` explaining Nextcloud Basic Auth and session cookies, and a `header` field showing the expected `Authorization` header format

#### Scenario: CORS preflight for public discovery
@e2e exclude an HTTP contract (CORS headers on OPTIONS /api/mcp/v1/discover) with no screen of its own; asserted by PHPUnit
- **GIVEN** the discovery endpoint is annotated with `@PublicPage` and `@CORS`
- **WHEN** a browser or agent sends an OPTIONS preflight request to `/api/mcp/v1/discover`
- **THEN** the response MUST include CORS headers allowing cross-origin access
- **AND** the GET request MUST NOT require CSRF tokens (annotated `@NoCSRFRequired`)

#### Scenario: Internal server error handling
@e2e exclude an HTTP contract (500 with error field when McpController::discover() throws) with no screen of its own; asserted by PHPUnit
- **GIVEN** the `McpDiscoveryService::getCatalog()` method throws an exception
- **WHEN** the `McpController::discover()` method catches the exception
- **THEN** the response MUST be HTTP 500 with an `error` field containing the exception message

### Requirement: Capability Coverage
The discovery catalog MUST cover at minimum these capability areas: registers, schemas, objects, search, files, audit, bulk, webhooks, views. The retired chat engine has no capability: its routes are removed, and chat is served by hermiq. Each capability MUST have a corresponding builder method in `McpDiscoveryService` that returns endpoints and context.

#### Scenario: All core capabilities present
@e2e exclude an HTTP contract (nine core capability ids in GET /api/mcp/v1/discover) with no screen of its own; asserted by PHPUnit
- **GIVEN** the discovery endpoint is called
- **WHEN** the capabilities array is returned
- **THEN** it MUST contain entries with IDs: `registers`, `schemas`, `objects`, `search`, `files`, `audit`, `bulk`, `webhooks`, `views`
- **AND** it MUST NOT contain a `chat` entry

#### Scenario: Each capability has a builder method
@e2e exclude a PHP service call (a build{Name}Capability() method per capability id) with no screen of its own; asserted by PHPUnit
- **GIVEN** the `McpDiscoveryService` class is inspected
- **WHEN** `getCapabilityDetail()` dispatches via the `$builders` map
- **THEN** each capability ID MUST map to a private `build{Name}Capability()` method that returns an array with `id`, `name`, `description`, `context`, and `endpoints` keys

#### Scenario: Search capability covers all search modes
@e2e exclude an HTTP contract (all search mode endpoints in GET /api/mcp/v1/discover/search) with no screen of its own; asserted by PHPUnit
- **GIVEN** the search capability detail is returned
- **WHEN** the agent reads the endpoints array
- **THEN** it MUST include endpoints for keyword search (`GET /api/search`), semantic search (`POST /api/search/semantic`), hybrid search (`POST /api/search/hybrid`), and file search variants (keyword, semantic, hybrid)
