---
kind: code
---

# Proposal: chat-engine-remains

## Summary

OpenRegister's own chat engine was retired by `or-chat-engine-decommission`: hermiq runs agents and conversations now. What stayed behind were the five chat, agents and conversation controllers, their routes, the middleware that forwarded them to hermiq, the proxy chain behind it, their support classes, a settings tile that asked for chat usage counts, and the tables those controllers wrote. This change removes them, so no unused routes, controllers or tables stay to maintain and secure.

Ruben closed hermiq's migration window on 28 December 2026 (openregister#17233, decision (a)): data on installs that never turned on hermiq's engine is accepted as lost.

## What changes

- Removed: `AgentsController`, `ChatController`, `ChatHealthController`, `ChatStreamController`, `ConversationController`, their routes and their `Controller/Support` classes.
- Removed: `ChatCompatMiddleware`, `ChatProxyHandler` and its interface, `ChatProxyEndpoint`, `ChatProxiedResponseException` and `ChatFamilyControllerInterface`. They served only those controllers, not MCP streaming or the LLM settings test.
- Removed: the agent, conversation and message counts on the LLM settings page and the store action that called `GET /api/chat/stats`.
- Removed: tables nothing reads any more, with a migration that drops them.
- Cut down: `Mcp/Service/ChatService` and `ChatServiceInterface` keep only `testChat()`, the LLM settings page's chat test. `processMessage()`, `missingRightIn()` and the title methods lost their last caller with the controllers (hermiq's Talk turns run hermiq's own engine), so they go, and with them the handlers only they used: `ContextRetrievalHandler`, `ConversationManagementHandler`, `MessageHistoryHandler`, `ChatServiceStores`, `ChatServiceHandlers`, `ConversationStores`, `ChatProviderConfigs`, `PromptTarget`, `RetrievedSource` and `ChatReply`.
- Removed: the `Conversation` and `Message` entities, their mappers and interfaces, the conversation value objects (`NewConversation`, `ConversationScope`, `TitleClaim`) and the three conversation events with their webhook catalogue entries. Nothing writes a conversation any more, so those events can never fire. Migration `Version1Date20261229070000` drops `openregister_messages` and `openregister_conversations`.
- Removed: the `chat` capability from MCP discovery, which pointed agents at the removed routes (`mcp-discovery` requirements "Tier 1 Discovery Catalog" and "Capability Coverage" are modified), and the Newman collections, Playwright spec and harness that tested the removed chat, conversation and agent routes.
- Kept: the agents table, because MCP's "act as agent" (`McpAgentScope`, `AgentTool`) still reads it.

## Out of scope

Resolving MCP agents from hermiq, which would let the agents table go too. That is its own story.
