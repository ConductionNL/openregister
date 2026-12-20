---
retrofit: true
status: in-progress
---

# AI MCP — LLPhant Tool Bridge

## Purpose


OpenRegister exposes Model Context Protocol (MCP) tools to LLPhant-driven chat agents through two cooperating mechanisms: (1) an event-driven `ToolRegistry` that lets every installed Nextcloud app contribute LLPhant `ToolInterface` instances to the chat agent's tool-loop, and (2) an `McpProviderBridge` adapter that lifts `IMcpToolProvider` implementations (the per-app MCP plugin contract) into LLPhant function descriptors. The bridge handles the impedance mismatch between MCP's dot-namespaced tool ids and LLPhant/OpenAI/Ollama function-name constraints (no dots), and collapses JSON-Schema nullable types into the scalar strings LLPhant's `Parameter` accepts.

This capability sits between `mcp-discovery` (the JSON-RPC MCP server — see `openspec/specs/mcp-discovery/spec.md`) and `chat-ai` (the chat orchestrator — see `openspec/specs/chat-ai/spec.md` and the in-flight `ai-chat-companion-orchestrator` change). Where `mcp-discovery` exposes tools to external MCP clients over JSON-RPC, `ai-mcp` exposes the same tools to the local chat orchestrator via LLPhant.

## In-flight Changes (ADR-063 — MCP as Platform Abstraction)

Per **ADR-063** (hydra), apps stop shipping their own MCP tool code; OpenRegister
becomes the single MCP registry + server, deriving tools from schema declarations
and PHP attributes. Three chained changes deliver OpenRegister's half:

- `or-mcp-schema-dialect` — **shipped** (see `REQ-DIALECT-001`–`REQ-DIALECT-003`
  below). Defines the declarative `x-openregister-mcp` schema dialect (opt-in,
  coarse CRUD verb template) + its save-time validation. Emits no tools yet.
- `or-mcp-derived-tool-provider` — **shipped** (see `REQ-DERIVED-001`–`REQ-DERIVED-006`
  below). `SchemaDerivedToolProvider` emits `{appId}.{schema}.{verb}` tools
  through the existing `IMcpToolProvider` ABI (one instance per owning app),
  feeding both this bridge and the JSON-RPC surface; hand-written > derived
  precedence (ordering + self-suppression); writes via `ObjectService` (RBAC
  intact); every invocation audited via the hash-chained `AuditTrail`
  (EU AI Act art.12/14).
- `or-mcp-tool-attribute` — **shipped** (see `REQ-ATTR-001`–`REQ-ATTR-004`
  below; ADR-063 chain 3/3 — the chain is now COMPLETE). Net-new `#[McpTool]`
  attribute + reflection scanner registering annotated service methods as
  `{appId}.{toolName}`, executed in-process in the owning app (ADR-041, no
  cross-app RPC), same audit + RBAC as the derived provider; attributed↔derived
  id collisions are rejected at discovery, hand-written still wins over
  attributed.
- [`or-mcp-attribute-hints`](../../changes/archive/2026-07-13-or-mcp-attribute-hints/)
  _(archived 2026-07-13)_ — **shipped** (see `REQ-ATTR-001` modified,
  `REQ-ATTR-005` added). `#[McpTool]` gains optional
  `readOnlyHint`/`destructiveHint`/`idempotentHint`/`scope` params, reusing
  `McpAnnotationValidator::HINT_KEYS`/`SCOPES` verbatim; `AttributeToolScanner`
  forwards whatever is set (additively, never defaulted) and rejects an
  unrecognised `scope` at scan time; both serving surfaces carry the values
  through unchanged (`McpProviderBridge` needed no code change). Closes #374.

## Requirements

### Requirement: REQ-001 — Event-dispatched cross-app tool registration

`ToolRegistry` MUST be the single in-process registry of LLPhant `ToolInterface` instances available to chat agents. On the first read (`getTool`, `getTools`, or `getAllTools`), `ToolRegistry` MUST dispatch a typed `ToolRegistrationEvent` whose listeners may call `$event->registerTool(...)` to contribute one tool each. The dispatch MUST happen at most once per registry instance (lazy-load via a `$loaded` flag set after the first dispatch). After dispatch, subsequent accessor calls MUST NOT re-dispatch the event.

#### Scenario: Tools are loaded lazily on first access
@e2e exclude a PHP service rule (ToolRegistry lazily dispatches ToolRegistrationEvent on first read) with no screen of its own; asserted by PHPUnit
- **GIVEN** a fresh `ToolRegistry` instance and one external app listening on `ToolRegistrationEvent`
- **WHEN** any caller invokes `getTool($id)`, `getTools($ids)`, or `getAllTools()` for the first time
- **THEN** `ToolRegistry::loadTools()` MUST dispatch a typed `ToolRegistrationEvent`
- **AND** the listener MUST have an opportunity to call `$event->registerTool(...)`
- **AND** the registry MUST log `'[ToolRegistry] Loaded tools'` at info level with the registered tool count and tool ids

#### Scenario: Subsequent accesses do not re-dispatch
@e2e exclude a background event rule (ToolRegistrationEvent dispatched at most once per registry instance) with no screen of its own; asserted by PHPUnit
- **GIVEN** a `ToolRegistry` instance whose `loadTools()` has already run
- **WHEN** any further accessor (`getTool`, `getTools`, `getAllTools`) is called
- **THEN** the event MUST NOT be dispatched again
- **AND** the result MUST reflect the same set of tools registered during the first dispatch

#### Scenario: Event delegates registration to the registry
@e2e exclude a background listener rule (ToolRegistrationEvent::registerTool forwards to ToolRegistry) with no screen of its own; asserted by PHPUnit
- **GIVEN** a listener receives a `ToolRegistrationEvent`
- **WHEN** the listener calls `$event->registerTool($id, $tool, $metadata)`
- **THEN** the event MUST forward the call to the wrapped `ToolRegistry::registerTool` with the same arguments

#### Notes
- The lazy-load gate is required because `ToolRegistry` is registered in the DI container before listening apps have booted. Forcing eager load at construction would race with `Application::boot()` in peer apps.
- The dispatched event MUST be the same instance throughout — the registry passes `$this` into the event constructor so all listeners share one registration target.

### Requirement: REQ-002 — Tool id format and metadata validation

`ToolRegistry::registerTool` MUST enforce a dotted id format with a lowercase Nextcloud app id as the first segment and one or more mixed-case identifier segments after it (regex `^[a-z0-9_]+(\.[a-zA-Z0-9_]+)+$`), rejecting ids that fail the pattern. Two-segment ids (`{appId}.{toolName}`, e.g. `openbuild.createApp`) and three-segment schema-derived ids (`{appId}.{schema}.{verb}`, e.g. `pipelinq.lead.search` — ADR-063 chain 2/3, `or-mcp-derived-tool-provider`) are both valid. Registrations MUST NOT silently overwrite — re-registering an already-known id MUST throw `InvalidArgumentException`. The metadata array MUST contain the four required keys `name`, `description`, `icon`, `app`; missing any key MUST also throw `InvalidArgumentException`. The same widened pattern MUST govern `ToolRegistrationListener`'s bridge-side id gate so a derived provider's tools are not silently dropped from the chat surface.

#### Scenario: Valid dotted id with camelCase right side is accepted
@e2e exclude a background listener rule (ToolRegistry accepts the id openbuild.createApp) with no screen of its own; asserted by PHPUnit
- **GIVEN** the registry has not yet seen tool id `openbuild.createApp`
- **WHEN** a listener calls `registerTool('openbuild.createApp', $tool, $fullMetadata)`
- **THEN** the registry MUST store the tool under that id
- **AND** the registry MUST log `'[ToolRegistry] Tool registered'` at info level with id, name, app fields

#### Scenario: Three-segment schema-derived id is accepted
@e2e exclude a background listener rule (ToolRegistry accepts the three-segment id pipelinq.lead.search) with no screen of its own; asserted by PHPUnit
- **GIVEN** the registry has not yet seen tool id `pipelinq.lead.search`
- **WHEN** a listener calls `registerTool('pipelinq.lead.search', $tool, $fullMetadata)`
- **THEN** the registry MUST store the tool under that id

#### Scenario: Id without a dot is rejected
@e2e exclude a server-side validation rule (registerTool throws InvalidArgumentException on an id without a dot) with no screen of its own; asserted by PHPUnit
- **GIVEN** any registration attempt
- **WHEN** the id supplied is `mytool` (no dot)
- **THEN** `registerTool` MUST throw `InvalidArgumentException` with message `"Invalid tool ID format: mytool. Must be 'app_name.tool_name'"`

#### Scenario: Uppercase left-side app id is rejected
@e2e exclude a server-side validation rule (registerTool throws InvalidArgumentException on an uppercase app id) with no screen of its own; asserted by PHPUnit
- **GIVEN** any registration attempt
- **WHEN** the id supplied is `MyApp.tool` (uppercase before the dot)
- **THEN** `registerTool` MUST throw `InvalidArgumentException` — the left side MUST be lowercase since it maps to a Nextcloud app id

#### Scenario: Duplicate registration is rejected
@e2e exclude a background listener rule (registerTool throws on a duplicate tool id) with no screen of its own; asserted by PHPUnit
- **GIVEN** the registry already holds tool id `decidesk.listMeetings`
- **WHEN** a second listener attempts to register the same id
- **THEN** `registerTool` MUST throw `InvalidArgumentException` with message `"Tool already registered: decidesk.listMeetings"`

#### Scenario: Missing metadata keys are rejected
@e2e exclude a server-side validation rule (registerTool throws on missing name/description/icon/app metadata) with no screen of its own; asserted by PHPUnit
- **GIVEN** a registration attempt with valid id and tool instance
- **WHEN** the metadata array is missing any of `name`, `description`, `icon`, `app`
- **THEN** `registerTool` MUST throw `InvalidArgumentException` with message `"Missing required metadata field: {fieldName}"` for the first missing field detected

#### Notes
- The right-hand side of the dotted id accepts both camelCase and snake_case to match the MCP convention used by per-app providers (e.g., `decidesk.listRecentMeetings`, `openbuild.create_app`).
- The validation order is: id format → duplicate check → metadata fields. The duplicate check uses `null`-coalescence rather than `isset()` to treat explicit `null` entries the same as missing entries.

### Requirement: REQ-003 — Id-keyed agent tool selection with warn-and-skip

`ToolRegistry::getTools(array $ids)` MUST return an associative map `[id => ToolInterface]` containing only the tools whose ids are known to the registry. For any requested id that is not registered, the registry MUST log a `'[ToolRegistry] Tool not found'` warning with the missing id and MUST omit the entry from the result (no exception). `getTool($id)` MUST return `null` when the id is unknown (no exception). `getAllTools()` MUST return the full metadata map keyed by id without including the `ToolInterface` instances themselves.

#### Scenario: Multi-id selection returns the known intersection
@e2e exclude a PHP service call (ToolRegistry::getTools warns and skips unknown ids) with no screen of its own; asserted by PHPUnit
- **GIVEN** the registry has tools `decidesk.listMeetings` and `openbuild.createApp` registered
- **WHEN** an agent configuration calls `getTools(['decidesk.listMeetings', 'openbuild.createApp', 'ghost.gone'])`
- **THEN** the result MUST contain exactly two entries: the two known tools
- **AND** the registry MUST log `'[ToolRegistry] Tool not found'` at warning level with `id: 'ghost.gone'`
- **AND** no exception MUST be thrown

#### Scenario: Unknown single-id lookup returns null
@e2e exclude a PHP service call (ToolRegistry::getTool returns null for an unknown id) with no screen of its own; asserted by PHPUnit
- **GIVEN** the registry does NOT hold tool id `unknown.thing`
- **WHEN** a caller invokes `getTool('unknown.thing')`
- **THEN** the result MUST be `null` (no exception)

#### Scenario: All-tools listing returns metadata-only
@e2e exclude a PHP service call (ToolRegistry::getAllTools returns metadata without ToolInterface instances) with no screen of its own; asserted by PHPUnit
- **GIVEN** the registry holds two tools
- **WHEN** `getAllTools()` is called
- **THEN** the result MUST be a map keyed by id where each value is the registered metadata array
- **AND** the result MUST NOT contain any `ToolInterface` instance

#### Notes
- Graceful degradation is intentional: agent configurations may reference tools whose owning app was disabled between conversations. The chat agent MUST still respond, minus the missing tool.
- `getAllTools()` is the surface used by the agent-configuration UI to render the tool picker; the `ToolInterface` instances themselves are not serialisable.

### Requirement: REQ-004 — IMcpToolProvider to LLPhant ToolInterface adaptation

`McpProviderBridge` MUST wrap a single `IMcpToolProvider` and expose it through the LLPhant `ToolInterface`. `getName()` MUST return the provider's `getAppId()` so all MCP tools cluster under one tool-group name. `getDescription()` MUST return a fixed-format string `"MCP-bridged tools from the {appId} app."`. `getFunctions()` MUST iterate `$provider->getTools()` and produce one LLPhant function descriptor per MCP descriptor, dropping descriptors with empty `id`. When the bridge has been narrowed via `setOnlyMcpId(...)`, `getFunctions()` MUST return at most one descriptor — the one matching the whitelisted MCP id. JSON-Schema nullable types (`['type' => ['string', 'null']]`) MUST be collapsed to a scalar string type via `sanitiseSchema` + `collapseType` before being passed through to LLPhant.

#### Scenario: Bridge surfaces all provider tools as LLPhant functions
@e2e exclude a PHP service call (McpProviderBridge::getFunctions emits one LLPhant descriptor per MCP tool) with no screen of its own; asserted by PHPUnit
- **GIVEN** an `IMcpToolProvider` whose `getAppId()` returns `decidesk` and whose `getTools()` returns 3 descriptors
- **WHEN** an LLPhant tool-loop calls `bridge->getFunctions()`
- **THEN** the result MUST contain 3 function descriptors, one per source MCP descriptor
- **AND** each LLPhant descriptor MUST contain `name`, `mcpId`, `description`, `parameters` keys
- **AND** `mcpId` MUST preserve the raw dotted MCP id verbatim

#### Scenario: Bridge can be narrowed to a single MCP id
@e2e exclude a PHP service call (McpProviderBridge::setOnlyMcpId narrows getFunctions to one descriptor) with no screen of its own; asserted by PHPUnit
- **GIVEN** a bridge wrapping a provider with 3 tool descriptors
- **WHEN** `bridge->setOnlyMcpId('decidesk.listMeetings')` has been called, then `getFunctions()` invoked
- **THEN** the result MUST contain exactly 1 function descriptor whose `mcpId` equals `'decidesk.listMeetings'`
- **AND** the other 2 descriptors MUST be omitted from the result

#### Scenario: Descriptors with empty id are skipped
@e2e exclude a PHP service call (McpProviderBridge::getFunctions skips empty-id descriptors) with no screen of its own; asserted by PHPUnit
- **GIVEN** a provider whose `getTools()` includes one descriptor with `id` equal to `''` or unset
- **WHEN** `getFunctions()` is called
- **THEN** the empty-id descriptor MUST be omitted from the result with no exception

#### Scenario: Name and description follow the fixed format
@e2e exclude a PHP service call (McpProviderBridge getName/getDescription fixed format) with no screen of its own; asserted by PHPUnit
- **GIVEN** a provider whose `getAppId()` returns `opencatalogi`
- **WHEN** `bridge->getName()` and `bridge->getDescription()` are called
- **THEN** `getName()` MUST return `'opencatalogi'`
- **AND** `getDescription()` MUST return `'MCP-bridged tools from the opencatalogi app.'`

#### Scenario: Nullable JSON-Schema type is collapsed
@e2e exclude a PHP service call (McpProviderBridge::sanitiseSchema collapses nullable JSON-Schema types) with no screen of its own; asserted by PHPUnit
- **GIVEN** a provider whose `inputSchema` declares `properties.name.type = ['string', 'null']`
- **WHEN** `bridge->getFunctions()` builds the LLPhant descriptor
- **THEN** `sanitiseSchema` MUST replace the array with the scalar string `'string'`
- **AND** the LLPhant `Parameter` constructor MUST receive a scalar type (no TypeError)

#### Notes
- The `setOnlyMcpId` narrowing exists because `ToolRegistry` enforces a two-part `{app}.{tool}` id format that cannot accept the bare app id. The registration listener therefore creates one bridge instance per `(provider, function)` pair and narrows each instance with `setOnlyMcpId` so the dotted MCP id can be registered under the registry's id format.
- `setAgent` attaches an optional `Agent` context to the bridge but does NOT alter invocation behavior in the current implementation — it is exposed for future per-agent permission scoping. Observed-but-currently-unused: flagged for future tightening.
- LLPhant's `Parameter` constructor requires a scalar string `type`. JSON-Schema `nullable` types (e.g., `['string', 'null']`) MUST be collapsed via `sanitiseSchema` → `collapseType` before being passed through, picking the first non-`null` string type and falling back to `'string'`. This MUST be applied recursively to `properties[].type` arrays.

### Requirement: REQ-005 — Dotted-id to safe-name round-trip and invocation forwarding

The bridge MUST expose each MCP tool under two function names: the raw dotted MCP id (e.g., `decidesk.createMeeting`) AND a safe alias produced by replacing every `.` with `_` (e.g., `decidesk_createMeeting`). LLM tool-call invocations using either form MUST route back to the same `IMcpToolProvider::invokeTool($mcpId, $arguments)` call. The bridge's `__call(functionName, args)` magic method MUST be the dispatch entry from LLPhant's `$toolInstance->{$functionName}(...$args)` call site; it MUST flatten single-array argument lists to the MCP arguments object shape and forward to `executeFunction`. Every error the bridge answers MUST use the MCP `CallToolResult` error shape that `McpToolsService::callTool` uses: `content` holding one `text` item with the message, and `isError: true`; the bridge MUST keep its machine-readable `error` code and the `message` beside them (`McpToolErrorEnvelope::of($code, $message)`). When the provider throws, the bridge MUST log at error level and return that envelope with code `internal_error` and the exception message. When the function name cannot be resolved, it MUST return code `unknown_function` with message `No MCP tool registered for function: {name}`. When `__call` cannot JSON-encode a result, it MUST return the envelope with code `encode_failed`, JSON-encoded. A result that carries `isError: true`, as an array or as JSON text, MUST be reported as a failure by the chat stream's `tool_result` frame (`StreamingToolInstanceWrapper`) and by `ToolRegistryFacade::invokeTool` (`isError: true` in its envelope), even when the tool did not throw.

#### Scenario: Raw MCP id routes back to the provider
@e2e exclude a PHP service call (McpProviderBridge routes the dotted MCP id to invokeTool) with no screen of its own; asserted by PHPUnit
- **GIVEN** a bridge wrapping a provider with descriptor id `decidesk.listMeetings`
- **WHEN** LLPhant invokes `bridge('decidesk.listMeetings', ['limit' => 5])` via `__call` or `executeFunction`
- **THEN** the bridge MUST resolve the MCP id back to `'decidesk.listMeetings'`
- **AND** MUST call `$provider->invokeTool('decidesk.listMeetings', ['limit' => 5])`
- **AND** MUST return the provider's result verbatim

#### Scenario: Safe alias routes back to the same MCP id
@e2e exclude a PHP service call (McpProviderBridge resolves the underscore alias to the dotted MCP id) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same bridge with descriptor id `decidesk.listMeetings`
- **WHEN** LLPhant invokes `bridge('decidesk_listMeetings', ['limit' => 5])`
- **THEN** `resolveMcpId('decidesk_listMeetings')` MUST return `'decidesk.listMeetings'`
- **AND** the call MUST forward to `$provider->invokeTool('decidesk.listMeetings', ['limit' => 5])`

#### Scenario: Provider throwable becomes a structured isError envelope
@e2e exclude a PHP service call (McpProviderBridge turns a provider throwable into an internal_error envelope) with no screen of its own; asserted by PHPUnit
- **GIVEN** a provider whose `invokeTool` throws `RuntimeException('boom')`
- **WHEN** `bridge->executeFunction('decidesk.listMeetings', $args)` is called
- **THEN** the bridge MUST catch the throwable
- **AND** MUST log at error level with message `'[McpProviderBridge] Provider invocation failed'` and context containing `function`, `mcpId`, `error`
- **AND** MUST return `['content' => [['type' => 'text', 'text' => 'boom']], 'isError' => true, 'error' => 'internal_error', 'message' => 'boom']`
- **AND** MUST NOT re-throw

#### Scenario: Unresolvable function name returns unknown_function envelope
@e2e exclude a PHP service call (McpProviderBridge returns an unknown_function envelope) with no screen of its own; asserted by PHPUnit
- **GIVEN** a bridge wrapping a provider with NO descriptor matching `'ghost.tool'`
- **WHEN** `bridge->executeFunction('ghost.tool', [])` is called
- **THEN** the result MUST be `['content' => [['type' => 'text', 'text' => 'No MCP tool registered for function: ghost.tool']], 'isError' => true, 'error' => 'unknown_function', 'message' => 'No MCP tool registered for function: ghost.tool']`
- **AND** the provider's `invokeTool` MUST NOT be called

#### Scenario: __call flattens single-array argument list
@e2e exclude a PHP service rule (McpProviderBridge::__call flattens a single-array argument list) with no screen of its own; asserted by PHPUnit
- **GIVEN** a bridge wrapping any provider
- **WHEN** LLPhant invokes the bridge via `$bridge->decidesk_listMeetings(['limit' => 5])` (one argument, an associative array)
- **THEN** the `__call` magic method MUST detect the single-array shape
- **AND** MUST pass the inner array as the MCP `$arguments` map (not a positional list)

#### Scenario: An error envelope answered as JSON text is a failed tool call
@e2e exclude a chat-stream rule (tool_result frame and ToolRegistryFacade::invokeTool report isError) with no screen of its own; no chat screen exists in OpenRegister; asserted by PHPUnit
- **GIVEN** a chat tool reached through the bridge, whose `__call` answers the `unknown_function` envelope as JSON text
- **WHEN** the chat stream wrapper emits its `tool_result` frame
- **THEN** the frame's `isError` MUST be `true`
- **AND** `ToolRegistryFacade::invokeTool` for a tool that returns an error envelope without throwing MUST answer `isError: true`

#### Notes
- The safe-alias indirection exists because OpenAI and Ollama function-name validators reject `.` (and several Ollama models reject `:` too). LLPhant inherits those validators, so even though MCP ids are dotted by spec, the chat path must round-trip through an underscore alias. The mapping is bidirectional and lossless when the raw id contains no underscores; ambiguity is acceptable because the bridge is per-provider and providers don't typically use both `.` and `_` in the same id.
- The envelope is `McpToolsService::callTool`'s soft-error shape (`content` + `isError`), so downstream consumers (the SSE streaming wrapper, the chat orchestrator, the LLM follow-up message, an MCP client) detect failures uniformly. The extra `error` and `message` keys are allowed by MCP's `Result` type and keep older readers working (#14263, which reconciled the two shapes).

### Requirement: REQ-DIALECT-001 — The `x-openregister-mcp` schema dialect

OpenRegister MUST recognise a top-level `x-openregister-mcp` annotation key on
each schema, a member of the `x-openregister-*` dialect family (ADR-031), used to
declare — per schema, opt-in — which coarse CRUD MCP tools that schema exposes.
The key MUST be added to `Schema::ANNOTATION_VOCABULARY` so it is folded into the
schema's `configuration` on import rather than dropped as an unknown key. This
change defines and validates the declaration only; it MUST NOT emit any MCP tool
or alter any serving surface (that is the `or-mcp-derived-tool-provider` change).

The dialect object shape is:

- `enabled` (boolean, REQUIRED when the block is present) — the opt-in gate.
- `tools` (object, OPTIONAL) — keys MUST be a subset of the fixed verb set
  `{search, get, create, update, delete}`. Per-verb value is an object with
  optional `description` (string), `scope` (enum `read|create|update|delete`),
  and boolean MCP annotation hints `readOnlyHint` / `destructiveHint` /
  `idempotentHint`. The `search` verb additionally accepts `filters` (a list of
  strings, each naming an existing property on the schema).

The default posture MUST be OFF: a schema with no `x-openregister-mcp` block, or
with `enabled:false`, exposes no MCP tools.

#### Scenario: Dialect key is retained into configuration on import
@e2e exclude a server-side import rule (x-openregister-mcp folded into schema configuration) with no screen of its own; the schema screens do not show configuration annotation keys; asserted by PHPUnit
- **GIVEN** a register seed schema carrying a top-level `x-openregister-mcp` block
- **WHEN** the schema is imported
- **THEN** `x-openregister-mcp` MUST be folded into the schema's `configuration`
- **AND** it MUST NOT appear in the dropped-unknown-key warning emitted by `SchemaMapper::logDroppedAnnotationKeys()`

#### Scenario: Default OFF — absent block exposes nothing
@e2e exclude a server-side storage rule (no x-openregister-mcp block stores no configuration entry) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with no `x-openregister-mcp` key
- **WHEN** the schema is saved
- **THEN** the save MUST succeed
- **AND** the schema's `configuration` MUST NOT contain an `x-openregister-mcp` entry

#### Scenario: enabled:false is a valid opt-out
@e2e exclude a server-side storage rule (enabled:false x-openregister-mcp block stored verbatim) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema whose `x-openregister-mcp` block is `{ "enabled": false }`
- **WHEN** the schema is saved
- **THEN** the save MUST succeed
- **AND** the block MUST be stored verbatim in `configuration`

### Requirement: REQ-DIALECT-002 — Save-time validation of the dialect shape

OpenRegister MUST validate the `x-openregister-mcp` block at schema-save time via
a dedicated `McpAnnotationValidator`, invoked from `SchemaMapper::cleanObject()`
alongside the sibling dialect validators. A malformed block MUST fail the schema
save with a single aggregated, human-readable error message, consistent with the
existing `x-openregister-*` validators. The validator MUST check *types and
shape only* — it MUST NOT treat any MCP hint value as a security decision.

#### Scenario: enabled must be boolean
@e2e exclude a server-side validation rule (x-openregister-mcp enabled must be boolean) with no screen of its own; the Upload schema dialog shows only the HTTP status, not the violation; asserted by PHPUnit
- **GIVEN** a schema whose `x-openregister-mcp` block sets `"enabled": "yes"`
- **WHEN** the schema is saved
- **THEN** the save MUST fail with an error naming the schema and the `enabled` type violation

#### Scenario: Unknown verb key is rejected
@e2e exclude a server-side validation rule (x-openregister-mcp unknown verb key rejected) with no screen of its own; the Upload schema dialog shows only the HTTP status, not the violation; asserted by PHPUnit
- **GIVEN** a `tools` object containing a key `list` (not in `{search,get,create,update,delete}`)
- **WHEN** the schema is saved
- **THEN** the save MUST fail with an error identifying the unrecognised verb `list`

#### Scenario: search filter must reference an existing property
@e2e exclude a server-side validation rule (x-openregister-mcp search filter must name an existing property) with no screen of its own; the Upload schema dialog shows only the HTTP status, not the violation; asserted by PHPUnit
- **GIVEN** a `search` verb whose `filters` lists `assignee`, but the schema has no `assignee` property
- **WHEN** the schema is saved
- **THEN** the save MUST fail with an error naming the unknown filter property `assignee`

#### Scenario: filters are permitted only on the search verb
@e2e exclude a server-side validation rule (x-openregister-mcp filters allowed on search only) with no screen of its own; the Upload schema dialog shows only the HTTP status, not the violation; asserted by PHPUnit
- **GIVEN** a `create` verb config that includes a `filters` array
- **WHEN** the schema is saved
- **THEN** the save MUST fail with an error stating `filters` is valid on `search` only

#### Scenario: scope must be a known enum value
@e2e exclude a server-side validation rule (x-openregister-mcp scope must be a known enum value) with no screen of its own; the Upload schema dialog shows only the HTTP status, not the violation; asserted by PHPUnit
- **GIVEN** a verb config whose `scope` is `"admin"`
- **WHEN** the schema is saved
- **THEN** the save MUST fail with an error naming the invalid `scope` value

#### Scenario: MCP hints are validated by type, not trusted by value
@e2e exclude a server-side validation rule (x-openregister-mcp hints type-checked, not trusted) with no screen of its own; asserted by PHPUnit
- **GIVEN** a `delete` verb declaring `"destructiveHint": false`
- **WHEN** the schema is saved
- **THEN** the save MUST succeed (the boolean type is valid)
- **AND** the specification MUST record that the authoritative destructiveness gate at invoke time is OpenRegister RBAC, not this hint

#### Scenario: A well-formed full block saves and round-trips
@e2e exclude a server-side storage rule (a full x-openregister-mcp block round-trips through configuration) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `enabled:true` and all five verbs configured with valid `description`, `scope`, hints, and (for `search`) `filters` referencing real properties
- **WHEN** the schema is saved and re-read
- **THEN** the save MUST succeed
- **AND** the `x-openregister-mcp` block MUST be returned unchanged from `configuration`

### Requirement: REQ-DIALECT-003 — Coarse CRUD template, not per-endpoint

The dialect MUST express only a fixed, coarse five-verb CRUD template per schema
(`search`, `get`, `create`, `update`, `delete`) reusing the schema itself as the
tool input/output schema. It MUST NOT provide a mechanism to declare arbitrary
per-REST-endpoint tools. Non-CRUD, behaviour-specific tools are out of scope for
this declarative dialect and are the domain of the `#[McpTool]` service attribute
(`or-mcp-tool-attribute`).

#### Scenario: The verb set is closed
@e2e exclude a server-side validation rule (x-openregister-mcp verb set is closed to search/get/create/update/delete) with no screen of its own; asserted by PHPUnit
- **GIVEN** any `x-openregister-mcp.tools` object
- **WHEN** it is validated
- **THEN** only keys within `{search, get, create, update, delete}` MUST be accepted
- **AND** there MUST be no supported syntax for declaring a custom-named CRUD tool in this change

### Requirement: REQ-DERIVED-001 — SchemaDerivedToolProvider emits declarative CRUD tools through the existing ABI

OpenRegister MUST provide a `SchemaDerivedToolProvider` implementing the existing
`IMcpToolProvider` ABI (`lib/Mcp/IMcpToolProvider.php`) that reads every schema's
validated `x-openregister-mcp` block and, for each schema with `enabled:true`,
emits one tool per declared verb with id `{appId}.{schema}.{verb}`. The schema
itself MUST be reused as the tool `inputSchema` (and as the element shape of
`outputSchema`/`structuredContent` for read verbs, MCP 2025-06-18). The ABI MUST
NOT change: derived tools are served through `getTools()` / `invokeTool()` like
any provider. To preserve the ABI's "id prefix MUST equal `getAppId()`"
invariant, one derived provider instance MUST be registered per owning app that
has at least one opted-in schema, its `getAppId()` returning that owning app id.

#### Scenario: Opted-in schema yields one tool per declared verb
@e2e exclude a PHP service call (SchemaDerivedToolProvider::getTools emits one tool per declared verb) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema `lead` in app `pipelinq` with `x-openregister-mcp.enabled:true` and all five verbs declared
- **WHEN** the derived provider's `getTools()` runs
- **THEN** it MUST return descriptors with ids `pipelinq.lead.search`, `pipelinq.lead.get`, `pipelinq.lead.create`, `pipelinq.lead.update`, `pipelinq.lead.delete`
- **AND** each descriptor id MUST satisfy the ABI's `{getAppId()}.` prefix check

#### Scenario: Disabled and absent schemas emit nothing
@e2e exclude a PHP service call (SchemaDerivedToolProvider::getTools skips disabled and absent blocks) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `x-openregister-mcp.enabled:false` and another schema with no `x-openregister-mcp` block
- **WHEN** `getTools()` runs
- **THEN** neither schema MUST contribute any tool descriptor

#### Scenario: tools subset narrows the emitted verbs
@e2e exclude a PHP service call (SchemaDerivedToolProvider::getTools emits only the declared verbs) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema whose `x-openregister-mcp.tools` declares only `search` and `get`
- **WHEN** `getTools()` runs
- **THEN** exactly two descriptors (`.search`, `.get`) MUST be emitted for that schema

### Requirement: REQ-DERIVED-002 — Both serving surfaces are fed from one derivation

The derived tools MUST appear on BOTH MCP serving surfaces from a single
provider set: the JSON-RPC `McpToolsService` (`tools/list` / `tools/call`) and
the chat/LLPhant path via `ToolRegistry` + `McpProviderBridge`, readable through
`ToolRegistryFacade::listTools()` / `invokeTool()`. The same invocation path and
the same precedence MUST govern both surfaces.

#### Scenario: A derived tool is listed on the JSON-RPC surface
@e2e exclude an MCP JSON-RPC contract (tools/list lists derived tools) with no screen of its own; asserted by PHPUnit
- **GIVEN** an opted-in schema `pipelinq.lead`
- **WHEN** an MCP client calls `tools/list` via `McpToolsService`
- **THEN** `pipelinq.lead.search` (and the other declared verbs) MUST be present in the catalog

#### Scenario: The same derived tool is visible to the chat facade
@e2e exclude a PHP service call (ToolRegistryFacade::listTools includes derived tools) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same opted-in schema
- **WHEN** a consumer calls `ToolRegistryFacade::listTools()`
- **THEN** the derived tool MUST be present (bridged via `McpProviderBridge`, dotted id and `_`-alias forms both resolving to the same tool)

### Requirement: The facade describes tools for a PERSON without changing what the model is sent

`ToolRegistryFacade` MUST expose `describeTools()` alongside `listTools()`, and
the two MUST return different shapes.

`listTools()`' descriptors are handed to the LLM as function definitions — a
tool loop passes them straight through — so they MUST carry `name`,
`description` and `parameters` and nothing else. Adding keys there puts them
into a tool-calling payload, which strict provider APIs reject.

`describeTools()` MUST additionally carry `app`, `tool`, `group` and `right`,
because an editor rendering the catalogue can otherwise only show raw function
ids. Which APP contributed a tool is known only to the registry — it is the
first segment of the registry id — and a consumer deriving it from the name
prefix would be inventing a mapping the registry already owns.

`right` MUST be one of `create`, `read`, `update`, `delete` or `special`, and
anything the naming convention does not cover MUST be `special` rather than
guessed into a CRUD bucket. A tool filed under the wrong right tells an
administrator granting access something confident and false.

`tool` MUST identify the FUNCTION, not its group: grouping collapses
`cms_create_page` and `cms_create_menu` into one label, and a picker with two
identical rows is one nobody can choose from.

This widens the governed facade surface from two public methods to three
(gate-27 / ADR-022).

#### Scenario: The model's descriptors are unchanged
@e2e exclude a PHP service call (ToolRegistryFacade::listTools descriptors carry only name/description/parameters) with no screen of its own; asserted by PHPUnit
- **GIVEN** any registered tool
- **WHEN** `listTools()` is called
- **THEN** each descriptor MUST carry only `name`, `description` and `parameters`

#### Scenario: Every described tool is distinguishable
@e2e exclude a PHP service call (ToolRegistryFacade::describeTools labels are distinct) with no screen of its own; the Agents screen labels tools from the catalogue name, not describeTools; asserted by PHPUnit
- **GIVEN** the full registry
- **WHEN** `describeTools()` is called
- **THEN** every `app | tool | right` label MUST be distinct

### Requirement: REQ-DERIVED-003 — Hand-written provider tools take precedence over derived tools

On a tool-id collision, a hand-written per-app `IMcpToolProvider` tool MUST win
over the derived tool, on both surfaces, so apps migrate schema-by-schema without
breakage. The derived provider MUST be consulted after per-app providers AND MUST
self-suppress any derived tool whose id a hand-written provider already exposes,
so the derived duplicate is absent from `tools/list` rather than merely shadowed.

#### Scenario: Hand-written tool wins on collision
@e2e exclude a server-side catalogue rule (hand-written MCP tool wins over the derived duplicate) with no screen of its own; asserted by PHPUnit
- **GIVEN** app `pipelinq` ships a hand-written provider exposing `pipelinq.lead.search` AND its `lead` schema is opted into the dialect
- **WHEN** the catalog is built on either surface
- **THEN** the hand-written `pipelinq.lead.search` MUST be the one served
- **AND** the derived `pipelinq.lead.search` MUST NOT appear as a duplicate

#### Scenario: Non-colliding derived verbs still emit
@e2e exclude a server-side catalogue rule (non-colliding derived verbs still emitted) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same app hand-writes only `pipelinq.lead.search` while opting all five verbs into the dialect
- **WHEN** the catalog is built
- **THEN** `pipelinq.lead.get/create/update/delete` MUST be served as derived tools
- **AND** only `pipelinq.lead.search` comes from the hand-written provider

### Requirement: REQ-DERIVED-004 — Search verb: filters, pagination, projection, truncation

The derived `search` tool MUST accept only the query filters declared in
`x-openregister-mcp.tools.search.filters`, MUST support pagination with a bounded
default and maximum page size, MUST support optional field projection, and MUST
apply truncation defaults so a search cannot return an unbounded, token-exploding
payload. The response MUST carry enough paging metadata (total count / has-more)
for an agent to page deliberately.

#### Scenario: Only declared filters are honoured
@e2e exclude a server-side rule (derived search tool rejects undeclared filters) reached only by an MCP tool call, no screen of its own; asserted by PHPUnit
- **GIVEN** a `search` verb whose `filters` are `["status","assignee"]`
- **WHEN** an agent calls the tool with `{ "status": "open", "unknownField": "x" }`
- **THEN** the `status` filter MUST be applied
- **AND** the undeclared `unknownField` MUST NOT silently filter results (rejected with a tool error, per design)

#### Scenario: Pagination is bounded
- **GIVEN** a `search` call with no `pageSize`
- **WHEN** the tool executes
- **THEN** a bounded default page size MUST be applied
- **AND** a request for a page size above the hard maximum MUST be clamped to the maximum
- @e2e exclude covered by tests/Unit/Mcp/BuiltIn/SchemaDerivedToolProviderTest.php::testSearchDefaultsToBoundedPageSize and ::testSearchClampsPageSizeToMax (phpunit)

#### Scenario: Results are truncated to keep token cost sane
- **GIVEN** a matching set larger than one page
- **WHEN** the tool returns
- **THEN** the payload MUST be limited to the page size
- **AND** the response MUST indicate more results exist (has-more / total count)
- @e2e exclude covered by tests/Unit/Mcp/BuiltIn/SchemaDerivedToolProviderTest.php::testSearchTruncatesLongStringsAndReportsHasMore (phpunit)

#### Scenario: Derived reads carry the schema's virtual calculations
@e2e exclude a server-side rule (derived search/get tools carry virtual calculations) reached only by an MCP tool call, no screen of its own; asserted by PHPUnit
- **GIVEN** a schema declaring `x-openregister-calculations` with `materialise: false` (for example a lead's `daysSinceActivity`)
- **WHEN** an agent calls the derived `search` or `get` tool
- **THEN** each returned object MUST carry those calculated values, as the REST read gives them with `_extend=calculations`
- **AND** an agent MUST NOT need a separate aggregation tool to read a value the schema already declares

### Requirement: REQ-DERIVED-005 — Writes go through ObjectService with RBAC intact

The derived `create` / `update` / `delete` tools MUST perform their writes
through `ObjectService` in the caller's ambient Nextcloud session — no system or
service account, no impersonation, no IDOR bypass. The dialect `scope` and the
MCP hints are advisory only; the authoritative authorization gate is
`ObjectService`'s RBAC enforcement, identical to the REST/UI path.

#### Scenario: Write is authorized exactly as the REST path
@e2e exclude an authorisation rule (derived create tool writes through ObjectService RBAC) reached only by an MCP tool call, no screen of its own; asserted by PHPUnit
- **GIVEN** an acting identity permitted to create `pipelinq.lead` objects
- **WHEN** the `pipelinq.lead.create` tool is invoked
- **THEN** the create MUST be performed via `ObjectService`
- **AND** the object MUST be created with the same RBAC/ownership semantics as a REST create

#### Scenario: Unauthorized write fails, no bypass
@e2e exclude an authorisation rule (unauthorised derived delete fails in the isError envelope) reached only by an MCP tool call, no screen of its own; asserted by PHPUnit
- **GIVEN** an acting identity NOT permitted to delete a given `pipelinq.lead` object
- **WHEN** `pipelinq.lead.delete` is invoked on that object id
- **THEN** the invocation MUST fail with the same authorization error as the REST path
- **AND** the error MUST be returned in the tool's `isError` envelope, not silently succeed

### Requirement: REQ-DERIVED-006 — Every invocation is audited (EU AI Act art.12/14)

EVERY tool invocation routed through the derived provider MUST write exactly one
immutable audit record capturing: the acting identity (the agent's registered
non-human identity when present, else the NC user id + username), the full
`toolId`, a digest of the parameters (not raw argument values), and a result
summary (object count / affected ids / `isError` + error class), plus a
timestamp. The record MUST be written through OpenRegister's existing immutable,
hash-chained audit-trail abstraction (`AuditTrail` / `AuditHashService`, ADR-022)
so it is tamper-evident and consumable by an oversight surface.

#### Scenario: A read invocation is audited
@e2e exclude an audit storage rule (one hash-chained audit record per derived read invocation) triggered only by an MCP tool call, no screen of its own; asserted by PHPUnit
- **GIVEN** an agent invokes `pipelinq.lead.search`
- **WHEN** the tool returns
- **THEN** exactly one audit record MUST be written with the agent identity, `toolId` `pipelinq.lead.search`, a params digest, and a result summary
- **AND** the record MUST be chained into the tamper-evident audit trail

#### Scenario: A params digest, not raw params, is stored
@e2e exclude an audit storage rule (audit record stores a params digest, not raw params) triggered only by an MCP tool call, no screen of its own; asserted by PHPUnit
- **GIVEN** a `create` invocation whose arguments contain personal data
- **WHEN** the audit record is written
- **THEN** the stored parameter field MUST be a digest/summary
- **AND** the raw argument values MUST NOT be persisted verbatim in the audit record

#### Scenario: A failed invocation is still audited
@e2e exclude an audit storage rule (failed derived invocation still audited) triggered only by an MCP tool call, no screen of its own; asserted by PHPUnit
- **GIVEN** an invocation that fails authorization
- **WHEN** the `isError` envelope is returned
- **THEN** an audit record MUST still be written recording the attempt, the acting identity, the `toolId`, and the `isError` result summary

### Requirement: REQ-ATTR-001 — The `#[McpTool]` service-method attribute

OpenRegister MUST provide a net-new PHP attribute `#[McpTool]` (targeting
methods, php-mcp/server style) that marks a public service method in an installed
app for exposure as an MCP tool. The attribute MUST accept optional `name`
(default: the method name) and optional `description` (default: the method's
docblock summary). The attribute MUST also accept optional
`readOnlyHint`/`destructiveHint`/`idempotentHint` (booleans, the keys in
`McpAnnotationValidator::HINT_KEYS`) and optional `scope` (a string, one of
`McpAnnotationValidator::SCOPES`) — all four default to `null`/omitted and
carry no inferred or fabricated value when the author does not set them. The
tool `inputSchema` MUST be inferred from the method's parameter type hints
and docblock `@param` tags; the `outputSchema` MUST be inferred from the
return type / `@return` where available. The attribute MUST be honoured only
on public methods.

#### Scenario: Attribute with defaults infers name and description
@e2e exclude a server-side discovery rule (#[McpTool] defaults name and description) with no screen of its own; asserted by PHPUnit
- **GIVEN** a public method `createLead(string $email)` annotated `#[McpTool]` with a docblock summary
- **WHEN** the method is discovered
- **THEN** the tool name MUST default to `createLead`
- **AND** the description MUST default to the docblock summary line

#### Scenario: inputSchema is inferred from type hints and @param
@e2e exclude a server-side discovery rule (#[McpTool] inputSchema inferred from type hints) with no screen of its own; asserted by PHPUnit
- **GIVEN** a method `#[McpTool] logContactmoment(string $subject, ?string $note = null)`
- **WHEN** its descriptor is built
- **THEN** the inferred `inputSchema` MUST declare `subject` (string, required) and `note` (string, optional/nullable)

#### Scenario: Non-public attributed method is ignored
@e2e exclude a server-side discovery rule (non-public #[McpTool] method ignored with a warning) with no screen of its own; asserted by PHPUnit
- **GIVEN** a `protected` or `private` method carrying `#[McpTool]`
- **WHEN** discovery runs
- **THEN** no tool MUST be registered for it
- **AND** a warning MUST be logged

#### Scenario: Hint and scope params are optional and independently settable
@e2e exclude a PHP attribute rule (#[McpTool] hint and scope params independently settable) with no screen of its own; asserted by PHPUnit
- **GIVEN** a method `#[McpTool(destructiveHint: true, scope: 'delete')]`
- **WHEN** the attribute is constructed
- **THEN** `destructiveHint` MUST be `true` and `scope` MUST be `'delete'`
- **AND** `readOnlyHint`/`idempotentHint` MUST remain `null`

#### Scenario: An unannotated hint/scope param stays omitted, never defaulted
@e2e exclude a server-side discovery rule (unset #[McpTool] hint/scope params stay omitted) with no screen of its own; asserted by PHPUnit
- **GIVEN** a method `#[McpTool]` with none of the four new params set
- **WHEN** its descriptor is built
- **THEN** the descriptor MUST carry NO `readOnlyHint`/`destructiveHint`/`idempotentHint`/`scope` key
- **AND** no value MUST be inferred or fabricated for any of them

### Requirement: REQ-ATTR-002 — Reflection scanner registers attributed tools in the same catalog

OpenRegister's MCP discovery MUST include a reflection scanner that, for each
installed app's declared scannable service classes, finds public methods carrying
`#[McpTool]` and registers one tool per attributed method with id
`{appId}.{toolName}` into the SAME catalog as schema-derived tools — served on
BOTH surfaces (the JSON-RPC `McpToolsService` and the chat/`ToolRegistry`/facade
path) via the existing `IMcpToolProvider`-shaped registration and
`McpProviderBridge`. No new serving surface is introduced.

#### Scenario: Attributed method becomes a catalog tool on both surfaces
@e2e exclude a server-side discovery rule (attributed tool listed by McpToolsService and ToolRegistryFacade) with no screen of its own; asserted by PHPUnit
- **GIVEN** app `pipelinq` exposes a scannable service method `#[McpTool] createLead(...)`
- **WHEN** MCP discovery runs
- **THEN** `pipelinq.createLead` MUST appear in `McpToolsService::listTools()`
- **AND** `pipelinq.createLead` MUST appear in `ToolRegistryFacade::listTools()`

#### Scenario: Attributed ids are disjoint from derived ids
@e2e exclude a server-side catalogue rule (attributed and derived ids coexist) with no screen of its own; asserted by PHPUnit
- **GIVEN** app `pipelinq` has both a derived `pipelinq.lead.search` and an attributed `pipelinq.createLead`
- **WHEN** the catalog is built
- **THEN** both tools MUST coexist without collision (three-part derived id vs two-part attributed id)

#### Scenario: Attributed↔derived id collision is a discovery-time error
@e2e exclude a server-side discovery rule (attributed id clashing with a derived id rejected with a logged error) with no screen of its own; asserted by PHPUnit
- **GIVEN** a developer names an attributed tool such that its id equals a derived tool id
- **WHEN** discovery runs
- **THEN** the ambiguous attributed tool MUST be rejected/skipped with a logged error
- **AND** the developer-facing message MUST indicate the id clashes with a derived tool

### Requirement: REQ-ATTR-003 — Attributed methods execute in-process in the owning app (ADR-041, no cross-app RPC)

Invoking an attributed tool `{appId}.{toolName}` MUST resolve the owning app's
service from that app's own DI container and call the attributed method
in-process, in the owning app's runtime, in the caller's ambient Nextcloud
session. There MUST be NO HTTP call, message bus, or OpenRegister-side
re-implementation of the method. OpenRegister is the registry/catalog and the
blessed inbound door (`ToolRegistryFacade`); the behaviour executes inside the
app that owns it. OpenRegister MUST NOT impersonate or elevate the acting
principal.

#### Scenario: Invocation is a direct in-process method call
@e2e exclude a server-side execution rule (attributed tool invoked in-process, no cross-app RPC) with no screen of its own; asserted by PHPUnit
- **GIVEN** an attributed tool `pipelinq.createLead` in the catalog
- **WHEN** it is invoked via `tools/call` or the facade
- **THEN** OpenRegister MUST resolve pipelinq's owning service and call `createLead(...)` in-process
- **AND** MUST NOT perform any cross-app HTTP/RPC request to reach the method

#### Scenario: The owning app's method owns its authorization
@e2e exclude an authorisation rule (owning app method rejects an unauthorised attributed invocation) reached only by an MCP tool call, no screen of its own; asserted by PHPUnit
- **GIVEN** an attributed method that performs a privileged action
- **WHEN** it is invoked by an unauthorized principal
- **THEN** the owning app's own authorization/IDOR check (e.g. via `ObjectService`) MUST reject it
- **AND** OpenRegister MUST NOT have bypassed, impersonated, or elevated the principal

### Requirement: REQ-ATTR-004 — Attributed-tool invocations obey the same audit + RBAC rules as derived tools

Every attributed-tool invocation MUST write exactly one immutable audit record —
acting identity (agent non-human id when present, else NC user id + username),
`toolId` `{appId}.{toolName}`, a params digest (not raw arguments), and a result
summary — through the same immutable, hash-chained audit-trail abstraction
(`AuditTrail`/`AuditHashService`) the derived provider uses. Read, write, and
failed invocations MUST all be audited. RBAC/IDOR enforcement is the owning
method's responsibility in the ambient session, identical to the derived
provider's "no impersonation, no elevation" contract.

#### Scenario: Attributed invocation is audited identically to a derived invocation
@e2e exclude an audit storage rule (one hash-chained audit record per attributed invocation) triggered only by an MCP tool call, no screen of its own; asserted by PHPUnit
- **GIVEN** an agent invokes `pipelinq.createLead`
- **WHEN** the tool returns
- **THEN** exactly one audit record MUST be written with the agent identity, `toolId` `pipelinq.createLead`, a params digest, and a result summary
- **AND** the record MUST be chained into the same tamper-evident audit trail as derived-tool invocations

#### Scenario: A failed attributed invocation is still audited
@e2e exclude an audit storage rule (failed attributed invocation still audited) triggered only by an MCP tool call, no screen of its own; asserted by PHPUnit
- **GIVEN** an attributed invocation that throws or is rejected by the owning method's authorization
- **WHEN** the `isError` envelope is returned
- **THEN** an audit record MUST still be written recording the attempt, acting identity, `toolId`, and the `isError` result summary

### Requirement: REQ-ATTR-005 — Attribute-declared hints/scope reach both MCP surfaces

`AttributeToolScanner` MUST forward any `readOnlyHint`, `destructiveHint`,
`idempotentHint`, and/or `scope` declared on `#[McpTool]`, additively and
unmodified, into the tool descriptor it builds, and
`AttributeToolProvider::getTools()` MUST carry those keys through
unchanged. The same descriptor keys MUST be visible on BOTH the JSON-RPC
surface (`McpToolsService::listTools()`) and the chat/facade surface
(`ToolRegistryFacade::listTools()`, reached through the existing
`McpProviderBridge`, which already forwards any descriptor key present in
`McpAnnotationValidator::HINT_KEYS`/`SCOPES` regardless of which provider
produced it). An explicit `scope` value not present in
`McpAnnotationValidator::SCOPES` MUST be rejected at scan time (logged, the
offending tool skipped) rather than registered with an invalid value.
These fields remain ADVISORY UX metadata only — OpenRegister RBAC and the
owning service method's own authorization (REQ-ATTR-003) remain the sole
authoritative invoke-time gate; no hint or scope value MUST alter
invocation behavior.

#### Scenario: Declared hints/scope appear in the descriptor
@e2e exclude a server-side discovery rule (AttributeToolScanner forwards declared hints/scope) with no screen of its own; asserted by PHPUnit
- **GIVEN** app `pipelinq` exposes `#[McpTool(readOnlyHint: false, destructiveHint: true, scope: 'delete')] deleteLead(string $id)`
- **WHEN** `AttributeToolScanner` builds the descriptor
- **THEN** the descriptor MUST include `readOnlyHint: false`, `destructiveHint: true`, and `scope: 'delete'`

#### Scenario: Hints/scope reach the JSON-RPC surface
@e2e exclude a PHP service call (McpToolsService::listTools carries attribute hints/scope) with no screen of its own; asserted by PHPUnit
- **GIVEN** the descriptor from the previous scenario is registered via `AttributeToolProvider`
- **WHEN** `McpToolsService::listTools()` is called
- **THEN** the `pipelinq.deleteLead` entry MUST carry the same `destructiveHint` and `scope` values

#### Scenario: Hints/scope reach the chat/facade surface
@e2e exclude a PHP service call (ToolRegistryFacade::listTools carries attribute hints/scope) with no screen of its own; asserted by PHPUnit
- **GIVEN** the descriptor from the first scenario is registered via `AttributeToolProvider`
- **WHEN** `ToolRegistryFacade::listTools()` is called (through `McpProviderBridge`)
- **THEN** the `pipelinq.deleteLead` function entry MUST carry the same `destructiveHint` and `scope` values

#### Scenario: Unknown scope value is rejected at scan time
@e2e exclude a server-side discovery rule (AttributeToolScanner rejects an unknown scope) with no screen of its own; asserted by PHPUnit
- **GIVEN** a method `#[McpTool(scope: 'wipe-everything')]`
- **WHEN** `AttributeToolScanner` scans the declaring class
- **THEN** no tool MUST be registered for that method
- **AND** a warning MUST be logged naming the invalid `scope` value

#### Scenario: Hints remain advisory, not a gate
@e2e exclude an authorisation rule (readOnlyHint does not bypass the service method's authorisation) reached only by an MCP tool call, no screen of its own; asserted by PHPUnit
- **GIVEN** a tool descriptor carries `readOnlyHint: true`
- **WHEN** the tool is invoked and the owning service method itself denies authorization
- **THEN** the invocation MUST still fail with the service method's authorization error
- **AND** the `readOnlyHint` value MUST NOT bypass, weaken, or otherwise affect that outcome

### Requirement: REQ-ATTR-006 — A curated attribute tool declares its reach

`#[McpTool]` MUST accept an optional `reach` parameter whose value, when set, is one of `ToolReachResolver::ORDER` (`self`, `user`, `instance`, `external`). `AttributeToolScanner` MUST reject a declared `reach` outside that vocabulary at scan time (logged, the offending tool skipped, sibling tools unaffected), and MUST forward a valid declared `reach` into the descriptor under `ToolReachResolver::REACH_KEY` only when the author set it, never inferred. `AttributeToolProvider::getTools()` MUST carry the key through unchanged, so the value reaches `ToolReachResolver::resolve()` on both the JSON-RPC and the chat/facade surface. An undeclared `reach` on a two-segment curated id MUST still resolve to `external` (agent-capability-reach), and a declared `reach` MUST NOT remove a tool from the gated set that `ToolGrantResolver::isWriteOrDestructive()` already gates.

#### Scenario: A declared reach appears in the descriptor
- **GIVEN** app `dossiq` exposes `#[McpTool(readOnlyHint: true, scope: 'read', reach: 'user')] getWorkload(string $userId)`
- **WHEN** `AttributeToolScanner` builds the descriptor
- **THEN** the descriptor MUST include `reach: 'user'`
@e2e exclude Descriptor-shape assertion with no UI surface; asserted by AttributeToolScannerTest.

#### Scenario: An undeclared reach stays omitted and fails closed
@e2e exclude a server-side rule (undeclared reach omitted and ToolReachResolver resolves external) with no screen of its own; asserted by PHPUnit
- **GIVEN** a method `#[McpTool(scope: 'update')] reassignCase(string $id)` on app `dossiq`
- **WHEN** the descriptor is built and its reach resolved
- **THEN** the descriptor MUST NOT carry a `reach` key
- **AND** `ToolReachResolver::resolve('dossiq.reassignCase', $descriptor)` MUST return `external`

#### Scenario: An unrecognised reach is rejected at scan time
- **GIVEN** a method `#[McpTool(reach: 'everyone')]`
- **WHEN** `AttributeToolScanner` scans the declaring class
- **THEN** no tool MUST be registered for that method
- **AND** a warning MUST be logged naming the invalid `reach`
@e2e exclude Malformed-attribute path with no UI surface; asserted by AttributeToolScannerTest.

#### Scenario: A declared reach arrives at the resolver on both surfaces
@e2e exclude a PHP service rule (declared reach resolves to user on McpToolsService and ToolRegistryFacade) with no screen of its own; asserted by PHPUnit
- **GIVEN** the `getWorkload` descriptor is registered via `AttributeToolProvider`
- **WHEN** it is read from `McpToolsService::listTools()` and from `ToolRegistryFacade::listTools()`
- **THEN** `ToolReachResolver::resolve()` MUST return `user` for both entries
- **AND** `ToolGrantResolver::requiresGrant()` MUST return false for a tool that is also read-only

### Requirement: REQ-ATTR-007 — A curated attribute tool forwards free-form annotations

`#[McpTool]` MUST accept an optional `annotations` map whose keys are non-empty strings and whose values are scalars, and whose keys MUST NOT be one of the five tool-hint keys the MCP specification reserves in a descriptor's `annotations` object (`readOnlyHint`, `destructiveHint`, `idempotentHint`, `openWorldHint`, `title`; compared case-insensitively), because the map is forwarded to external clients under that key and a client could trust a hint OpenRegister's own checks contradict. `AttributeToolScanner` MUST reject a malformed map at scan time (logged, the offending tool skipped, sibling tools unaffected) and MUST forward a non-empty map into the descriptor under `annotations`; an empty map MUST NOT be forwarded. `AttributeToolProvider::getTools()` and `McpProviderBridge::getFunctions()` MUST carry the key through unchanged, so a consumer reads the same map on the JSON-RPC surface and on `ToolRegistryFacade::listTools()`. OpenRegister MUST NOT interpret any mark: a mark is a claim, and grant resolution, reach and RBAC MUST NOT change because of one.

#### Scenario: A declared mark appears on both surfaces
@e2e exclude a PHP service rule (declared annotations map carried on McpToolsService and ToolRegistryFacade) with no screen of its own; asserted by PHPUnit
- **GIVEN** app `dossiq` exposes `#[McpTool(scope: 'create', action: 'create', annotations: ['citizenIntake' => true])] fileCase(string $title)`
- **WHEN** the descriptor is read from `McpToolsService::listTools()` and from `ToolRegistryFacade::listTools()`
- **THEN** both entries MUST carry `annotations: {citizenIntake: true}`, `scope: 'create'` and `action: 'create'`

#### Scenario: No declaration, no key
- **GIVEN** a method `#[McpTool(scope: 'update')] reassignCase(string $id)`
- **WHEN** its descriptor is built
- **THEN** the descriptor MUST NOT carry an `annotations` key
@e2e exclude Descriptor-shape assertion with no UI surface; asserted by AttributeToolScannerTest.

#### Scenario: A reserved MCP hint key is rejected at scan time
- **GIVEN** a method `#[McpTool(scope: 'update', annotations: ['readOnlyHint' => true])]`
- **WHEN** `AttributeToolScanner` scans the declaring class
- **THEN** no tool MUST be registered for that method
- **AND** a warning MUST be logged naming `annotations` and the offending key
@e2e exclude Malformed-attribute path with no UI surface; asserted by AttributeToolScannerTest.

#### Scenario: A malformed map is rejected at scan time
- **GIVEN** a method `#[McpTool(annotations: ['citizenIntake' => ['nested' => true]])]`
- **WHEN** `AttributeToolScanner` scans the declaring class
- **THEN** no tool MUST be registered for that method
- **AND** a warning MUST be logged naming `annotations`
@e2e exclude Malformed-attribute path with no UI surface; asserted by AttributeToolScannerTest.

### Requirement: REQ-006 — ToolRegistryFacade is the public read/invoke surface for cross-app tool-loop consumers

`OCA\OpenRegister\Service\Mcp\ToolRegistryFacade` MUST be OpenRegister's
supported public API for another Conduction app's engine to read and invoke the
chat-side tool registry (`ToolRegistry` + `McpProviderBridge`) without
depending on OR's internal wiring directly. The facade MUST expose exactly two
public methods and MUST NOT change `ToolRegistry`, `McpProviderBridge`,
`ToolRegistrationListener`, `McpToolsService`, or the `IMcpToolProvider` ABI.

`listTools(array $toolWhitelist = []): array` MUST return one LLPhant-shaped
function descriptor per callable function across every registered `ToolRegistry`
entry (built-in tools AND MCP-bridged per-app tools), flattening registry-id-level
tools that expose multiple functions. When `$toolWhitelist` is non-empty, only
descriptors whose owning registry id is in the whitelist MUST be returned; an
empty whitelist MUST return every discovered tool's functions (matching hydra
ADR-035 Decision 4's `Agent.toolWhitelist` default-empty semantics).

`invokeTool(string $toolId, array $arguments): array` MUST resolve `$toolId`
against the same flattened index `listTools()` builds, matching either a
descriptor's function `name` (the LLPhant-safe form, e.g.
`decidesk_listMeetings`) or its `mcpId` (the dotted registry-id form, e.g.
`decidesk.listMeetings`) so both the LLM-echoed function name and the
whitelist-stored dotted id route to the same tool. It MUST then call the
owning tool's `executeFunction($toolId, $arguments)` and return
`['result' => <value>, 'isError' => bool]`. An unknown `$toolId` MUST return
`['result' => ['error' => 'Unknown tool: {id}'], 'isError' => true]` without
throwing. A `\Throwable` raised by `executeFunction()` MUST be caught, logged
at error level, and returned as `['result' => ['error' => <message>], 'isError'
=> true]` — never re-thrown past the facade boundary.

Neither method MAY accept a user-impersonation, acting-user, or agent-context
parameter. `invokeTool()` MUST execute in the caller's ambient Nextcloud
request/session context only — no elevation, no substitution of a system or
service account, matching hydra ADR-034 Decision 7 and the `no impersonation`
contract `IMcpToolProvider::invokeTool()` already documents.

#### Scenario: listTools flattens a multi-function built-in tool
@e2e exclude a PHP service call (ToolRegistryFacade::listTools flattens a multi-function tool) with no screen of its own; asserted by PHPUnit
- **GIVEN** `ToolRegistry` holds a built-in tool registered under
  `openregister.register` whose `getFunctions()` returns 5 descriptors
- **WHEN** `ToolRegistryFacade::listTools()` is called with no whitelist
- **THEN** the result MUST include all 5 of that tool's function descriptors
  alongside descriptors from every other registered tool

#### Scenario: listTools narrows by whitelist
@e2e exclude a PHP service call (ToolRegistryFacade::listTools narrows by whitelist) with no screen of its own; asserted by PHPUnit
- **GIVEN** `ToolRegistry` holds two registered tools, `decidesk.listMeetings`
  (bridge, 1 function) and `openregister.register` (built-in, 5 functions)
- **WHEN** `ToolRegistryFacade::listTools(['decidesk.listMeetings'])` is called
- **THEN** the result MUST contain only the function descriptor from
  `decidesk.listMeetings`
- **AND** none of `openregister.register`'s 5 descriptors MUST appear

#### Scenario: listTools with an empty whitelist returns everything
@e2e exclude a PHP service call (ToolRegistryFacade::listTools with an empty whitelist returns all) with no screen of its own; asserted by PHPUnit
- **GIVEN** `ToolRegistry` holds any number of registered tools
- **WHEN** `ToolRegistryFacade::listTools([])` (or `listTools()` with the
  default) is called
- **THEN** the result MUST include every registered tool's function descriptors
  — empty whitelist means all discovered tools allowed

#### Scenario: invokeTool delegates to the owning tool
@e2e exclude a PHP service call (ToolRegistryFacade::invokeTool delegates to executeFunction) with no screen of its own; asserted by PHPUnit
- **GIVEN** a registered tool whose `getFunctions()` includes a descriptor
  named `decidesk_listMeetings`
- **WHEN** `ToolRegistryFacade::invokeTool('decidesk_listMeetings', ['limit' =>
  5])` is called
- **THEN** the facade MUST call that tool's `executeFunction('decidesk_listMeetings',
  ['limit' => 5])`
- **AND** MUST return `['result' => <executeFunction's return>, 'isError' =>
  false]`

#### Scenario: invokeTool accepts the dotted mcpId form
- **GIVEN** a registered bridge tool whose descriptor has `name`
  `decidesk_listMeetings` and `mcpId` `decidesk.listMeetings`
- **WHEN** `ToolRegistryFacade::invokeTool('decidesk.listMeetings', ['limit' =>
  5])` is called
- **THEN** the facade MUST resolve the dotted id to the same owning tool
- **AND** MUST call that tool's `executeFunction('decidesk.listMeetings',
- @e2e exclude MCP facade with no screen of its own; asserted by phpunit:Mcp\Service\Mcp\ToolRegistryFacadeTest::testInvokeToolAcceptsDottedMcpIdForm
  ['limit' => 5])` (the tool's own resolver handles either form)

#### Scenario: invokeTool with an unknown id returns a not-found envelope
@e2e exclude a PHP service call (ToolRegistryFacade::invokeTool returns an Unknown tool envelope) with no screen of its own; asserted by PHPUnit
- **GIVEN** no registered tool exposes a function named `ghost.tool`
- **WHEN** `ToolRegistryFacade::invokeTool('ghost.tool', [])` is called
- **THEN** the result MUST be `['result' => ['error' => 'Unknown tool:
  ghost.tool'], 'isError' => true]`
- **AND** no tool's `executeFunction()` MUST be called

#### Scenario: invokeTool catches a Throwable from the owning tool
@e2e exclude a PHP service call (ToolRegistryFacade::invokeTool catches a Throwable) with no screen of its own; asserted by PHPUnit
- **GIVEN** a registered tool whose `executeFunction()` throws
  `RuntimeException('boom')` for function name `decidesk_listMeetings`
- **WHEN** `ToolRegistryFacade::invokeTool('decidesk_listMeetings', [])` is
  called
- **THEN** the facade MUST catch the throwable and log at error level
- **AND** MUST return `['result' => ['error' => 'boom'], 'isError' => true]`
- **AND** MUST NOT let the exception propagate past the facade

#### Scenario: No impersonation parameter exists on the public contract
@e2e exclude a PHP signature rule (ToolRegistryFacade::invokeTool has no impersonation parameter) with no screen of its own; asserted by PHPUnit
- **GIVEN** the `ToolRegistryFacade` public method signatures
- **WHEN** `invokeTool()` is inspected
- **THEN** its signature MUST be exactly `(string $toolId, array $arguments):
  array` — no `$userId`, `$actingUser`, or agent parameter
- **AND** the call MUST execute using only the ambient Nextcloud request/session
  context, never a substituted identity

#### Notes
- This requirement is the OpenRegister-side half of the cross-repo chain
  narrated in `hermiq/openspec/changes/agent-engine-schemas/design.md`
  Appendix A. The consuming engine (`agent-engine-port`, Hermiq) is a separate,
  not-yet-materialized change in Hermiq's own repo.
- `listTools()`'s parameter type (`array`, not the appendix's literal
  `?string`) is a deliberate ground-truth correction against hydra ADR-035
  Decision 4's `Agent.toolWhitelist: string[]` field — see this change's
  design.md.
- The facade does not set `setAgent()` on the underlying tool instances; see
  design.md's Non-Goals for the accepted trade-off this implies for
  `AbstractTool`-derived built-in tools' view-scoped filtering.

### Requirement: A derived tool entry may declare its reach

A verb entry of the `x-openregister-mcp` dialect MAY carry a `reach` key whose value MUST be one of `self`, `user`, `instance` or `external` (`ToolReachLevels::ORDER`). The schema save MUST refuse any other value with the error code `mcp-bad-reach`. The tool derived from that verb MUST carry the declared value on its descriptor under `reach`, the key `ToolReachResolver` reads, and a verb that declares no `reach` MUST NOT get one invented. `reach` is advisory and MUST NOT gate invocation.

#### Scenario: a declared reach reaches the descriptor
@e2e exclude a server-side rule (declared x-openregister-mcp reach carried on the derived descriptor) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema whose `x-openregister-mcp` tools declare `get` with `reach: user` and `update` with `reach: instance`
- **WHEN** the derived tools are listed
- **THEN** the `get` descriptor carries `reach: user` and the `update` descriptor `reach: instance`
- **AND** a `delete` verb that declares no reach carries no `reach` key

#### Scenario: an unknown reach is refused
@e2e exclude a server-side validation rule (schema save refused with mcp-bad-reach) with no screen of its own; the Upload schema dialog shows only the HTTP status, not the code; asserted by PHPUnit
- **WHEN** a schema is saved with a verb entry declaring `reach: everyone`
- **THEN** the save is refused with `mcp-bad-reach`

### Requirement: REQ-AGENT-001 — An invocation made for an agent names the agent

An MCP caller acting for an agent MUST be able to name that agent through `OCA\OpenRegister\Contract\ActingAgentContextInterface::run(agentId, operation)`. Every audit row inserted while the frame is open MUST carry `resultSummary.agentId`, stamped before the insert so the hash chain seals it. The row's `user` MUST stay the signed-in user. Outside a frame no `agentId` is written. Frames nest (the innermost agent is current), close when the operation returns or throws, and an empty agent id MUST be refused.

#### Scenario: a tool call inside a frame names the agent
@e2e exclude an audit storage rule (acting-agent frame stamps resultSummary.agentId) with no screen of its own; asserted by PHPUnit

- **GIVEN** a caller runs `shillinq.receipt.book` inside `run('agent-7', ...)`
- **WHEN** the invocation is audited
- **THEN** the `mcp.book` row's `resultSummary` holds `agentId: agent-7`
- **AND** its `user` is the signed-in user

#### Scenario: a tool call outside a frame names no agent
@e2e exclude an audit storage rule (no agentId outside an acting-agent frame) with no screen of its own; asserted by PHPUnit

- **GIVEN** no acting-agent frame is open
- **WHEN** a tool invocation is audited
- **THEN** its `resultSummary` has no `agentId`

#### Scenario: a failing call still closes the frame
@e2e exclude a PHP service rule (ActingAgentContext frame closes when the operation throws) with no screen of its own; asserted by PHPUnit

- **GIVEN** the operation inside `run()` throws
- **WHEN** the exception passes through
- **THEN** `current()` returns null afterwards
