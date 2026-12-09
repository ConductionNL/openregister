## Why

A failed MCP tool call had two shapes (#14263, split out of #1798).
`McpToolsService::callTool` answers the MCP `CallToolResult` shape
(`content` + `isError`); `McpProviderBridge` answered
`{isError, error, message}`. Worse, the chat path never saw the bridge's
failures: `__call` hands LLPhant JSON text, so the streaming wrapper's
`tool_result` frame said `isError: false`, and `ToolRegistryFacade::invokeTool`
reported any envelope a tool returned without throwing as a success.

## What Changes

- One envelope, `McpToolErrorEnvelope::of($code, $message)`: `content` with one
  text item, `isError: true`, and the `error` code and `message` kept beside
  them so older readers still work.
- `McpProviderBridge` answers `internal_error`, `unknown_function` and
  `encode_failed` with it.
- `StreamingToolInstanceWrapper` and `ToolRegistryFacade::invokeTool` recognise
  the envelope, also as JSON text, and report `isError: true`.

## Impact

- Affected specs: `ai-mcp` (REQ-005 modified).
- Affected code: `lib/Mcp/Tool/McpToolErrorEnvelope.php` (new),
  `lib/Mcp/Tool/McpProviderBridge.php`, `lib/Mcp/Tool/StreamingToolInstanceWrapper.php`,
  `lib/Mcp/Service/Mcp/ToolRegistryFacade.php`.
- API: the bridge's error results gain `content`; `error` and `message` stay.
  `ToolRegistryFacade::invokeTool` now answers `isError: true` for a returned
  error envelope (it answered `false`).
