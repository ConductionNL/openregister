# Every MCP tool provider an app registers is kept

## Why

`McpToolsService::addProvider()` kept one provider per app id and dropped any further one with a debug log line. An app that ships two providers (a workspace provider and a CRM provider, as reported in #4476) lost the second without a visible trace. Story #17384.

## What changes

`addProvider()` skips a provider only when one of the same class with the same app id is already registered. That keeps the dual-path case (the event listener and the app's own boot registering the same provider) idempotent, and keeps a second provider class of the same app.

The skip log line is unchanged; `McpToolsServiceGoldenTest` pins it.
