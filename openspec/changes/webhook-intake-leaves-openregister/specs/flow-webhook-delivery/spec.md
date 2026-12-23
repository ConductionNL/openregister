## ADDED Requirements

### Requirement: The incoming webhook address forwards to integriq during the alias period (REQ-FWD-ALIAS-001)

From the release that ships the forwarding until the release that removes the receiver,
OpenRegister's `/api/flows/hooks/{token}[/{path}]` MUST pass the raw call to integriq's
`WebhookIntakeInterface` when integriq is enabled and return its answer unchanged, without
admitting the call itself. When integriq is not enabled the existing receiver MUST answer as
before. `FlowWebhookAddresses::webhookUrl` MUST answer integriq's address when integriq is enabled.

#### Scenario: A provider on the old address still reaches its flow
@e2e exclude public endpoint with no screen, covered by PHPUnit with a fake intake
- **GIVEN** integriq is enabled and a provider posts to the old OpenRegister address
- **WHEN** the call arrives
- **THEN** integriq's intake receives the raw bytes and headers and its answer is returned

## REMOVED Requirements

### Requirement: A webhook trigger authenticates its caller

**Reason:** admission and verification move to integriq (`webhook-intake-in-integriq`,
REQ-WHI-002). Removed in the release after the alias period, not before.
**Migration:** callers keep the same `verification` config on the trigger node; integriq reads it
and calls `verifyHmac`.
