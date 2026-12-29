## ADDED Requirements

### Requirement: Webhook delivery health MUST be readable in one request

The health read MUST return one row per webhook the caller may see, so a page needs no call per webhook.

#### Scenario: Health rows for every webhook
@e2e exclude an HTTP contract (GET /api/webhooks/health) with no screen of its own; asserted by PHPUnit
- **GIVEN** an administrator and two webhooks with delivery history
- **WHEN** `GET /api/webhooks/health` is called
- **THEN** the response MUST hold one row per webhook with `id`, `name` (the URL when the webhook has no name), `successful`, `failed` and `pendingRetries`
- **AND** `pendingRetries` MUST count only that webhook's failed deliveries waiting for a retry

#### Scenario: An owner sees only their own webhooks
@e2e exclude an HTTP contract (GET /api/webhooks/health scoped to the owner) with no screen of its own; asserted by PHPUnit
- **GIVEN** a person who holds the webhook ownership right and owns one webhook
- **WHEN** `GET /api/webhooks/health` is called
- **THEN** the response MUST hold only the rows of the webhooks they own

#### Scenario: A caller without any webhook right is refused
@e2e exclude an HTTP contract (403 on GET /api/webhooks/health) with no screen of its own; asserted by PHPUnit
- **GIVEN** a person who is neither an administrator nor holds the webhook ownership right
- **WHEN** `GET /api/webhooks/health` is called
- **THEN** the response MUST be 403
