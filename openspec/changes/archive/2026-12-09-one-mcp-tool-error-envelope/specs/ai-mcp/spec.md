## MODIFIED Requirements

### Requirement: REQ-005 — Dotted-id to safe-name round-trip and invocation forwarding

The bridge MUST expose each MCP tool under two function names: the raw dotted MCP id (e.g., `decidesk.createMeeting`) AND a safe alias produced by replacing every `.` with `_` (e.g., `decidesk_createMeeting`). LLM tool-call invocations using either form MUST route back to the same `IMcpToolProvider::invokeTool($mcpId, $arguments)` call. The bridge's `__call(functionName, args)` magic method MUST be the dispatch entry from LLPhant's `$toolInstance->{$functionName}(...$args)` call site; it MUST flatten single-array argument lists to the MCP arguments object shape and forward to `executeFunction`. Every error the bridge answers MUST use the MCP `CallToolResult` error shape that `McpToolsService::callTool` uses: `content` holding one `text` item with the message, and `isError: true`; the bridge MUST keep its machine-readable `error` code and the `message` beside them (`McpToolErrorEnvelope::of($code, $message)`). When the provider throws, the bridge MUST log at error level and return that envelope with code `internal_error` and the exception message. When the function name cannot be resolved, it MUST return code `unknown_function` with message `No MCP tool registered for function: {name}`. When `__call` cannot JSON-encode a result, it MUST return the envelope with code `encode_failed`, JSON-encoded. A result that carries `isError: true`, as an array or as JSON text, MUST be reported as a failure by the chat stream's `tool_result` frame (`StreamingToolInstanceWrapper`) and by `ToolRegistryFacade::invokeTool` (`isError: true` in its envelope), even when the tool did not throw.

#### Scenario: Raw MCP id routes back to the provider
- **GIVEN** a bridge wrapping a provider with descriptor id `decidesk.listMeetings`
- **WHEN** LLPhant invokes `bridge('decidesk.listMeetings', ['limit' => 5])` via `__call` or `executeFunction`
- **THEN** the bridge MUST resolve the MCP id back to `'decidesk.listMeetings'`
- **AND** MUST call `$provider->invokeTool('decidesk.listMeetings', ['limit' => 5])`
- **AND** MUST return the provider's result verbatim

#### Scenario: Safe alias routes back to the same MCP id
- **GIVEN** the same bridge with descriptor id `decidesk.listMeetings`
- **WHEN** LLPhant invokes `bridge('decidesk_listMeetings', ['limit' => 5])`
- **THEN** `resolveMcpId('decidesk_listMeetings')` MUST return `'decidesk.listMeetings'`
- **AND** the call MUST forward to `$provider->invokeTool('decidesk.listMeetings', ['limit' => 5])`

#### Scenario: Provider throwable becomes a structured isError envelope
- **GIVEN** a provider whose `invokeTool` throws `RuntimeException('boom')`
- **WHEN** `bridge->executeFunction('decidesk.listMeetings', $args)` is called
- **THEN** the bridge MUST catch the throwable
- **AND** MUST log at error level with message `'[McpProviderBridge] Provider invocation failed'` and context containing `function`, `mcpId`, `error`
- **AND** MUST return `['content' => [['type' => 'text', 'text' => 'boom']], 'isError' => true, 'error' => 'internal_error', 'message' => 'boom']`
- **AND** MUST NOT re-throw

#### Scenario: Unresolvable function name returns unknown_function envelope
- **GIVEN** a bridge wrapping a provider with NO descriptor matching `'ghost.tool'`
- **WHEN** `bridge->executeFunction('ghost.tool', [])` is called
- **THEN** the result MUST be `['content' => [['type' => 'text', 'text' => 'No MCP tool registered for function: ghost.tool']], 'isError' => true, 'error' => 'unknown_function', 'message' => 'No MCP tool registered for function: ghost.tool']`
- **AND** the provider's `invokeTool` MUST NOT be called

#### Scenario: __call flattens single-array argument list
- **GIVEN** a bridge wrapping any provider
- **WHEN** LLPhant invokes the bridge via `$bridge->decidesk_listMeetings(['limit' => 5])` (one argument, an associative array)
- **THEN** the `__call` magic method MUST detect the single-array shape
- **AND** MUST pass the inner array as the MCP `$arguments` map (not a positional list)

#### Scenario: An error envelope answered as JSON text is a failed tool call
- **GIVEN** a chat tool reached through the bridge, whose `__call` answers the `unknown_function` envelope as JSON text
- **WHEN** the chat stream wrapper emits its `tool_result` frame
- **THEN** the frame's `isError` MUST be `true`
- **AND** `ToolRegistryFacade::invokeTool` for a tool that returns an error envelope without throwing MUST answer `isError: true`

#### Notes
- The safe-alias indirection exists because OpenAI and Ollama function-name validators reject `.` (and several Ollama models reject `:` too). LLPhant inherits those validators, so even though MCP ids are dotted by spec, the chat path must round-trip through an underscore alias. The mapping is bidirectional and lossless when the raw id contains no underscores; ambiguity is acceptable because the bridge is per-provider and providers don't typically use both `.` and `_` in the same id.
- The envelope is `McpToolsService::callTool`'s soft-error shape (`content` + `isError`), so downstream consumers (the SSE streaming wrapper, the chat orchestrator, the LLM follow-up message, an MCP client) detect failures uniformly. The extra `error` and `message` keys are allowed by MCP's `Result` type and keep older readers working (#14263, which reconciled the two shapes).
