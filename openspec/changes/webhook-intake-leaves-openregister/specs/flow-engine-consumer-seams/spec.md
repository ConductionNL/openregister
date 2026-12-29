## ADDED Requirements

### Requirement: Another app can start a flow run through a Kernel contract (REQ-FECS-WH-001)

OpenRegister MUST expose `FlowRunStarterInterface::start(FlowRunStart)` in `lib/Kernel/Contracts/`.
It MUST start a run of the named flow with the given trigger name and context, queued or
synchronous, and answer the run id. When the same idempotency key is given again for the same flow,
it MUST answer the first run id with `repeat: true` and start no run. A synchronous start of a flow
that declares a response MUST answer that response. The contract MUST NOT name any provider.

#### Scenario: A repeated key starts one run
@e2e exclude Kernel contract with no screen, covered by PHPUnit
- **GIVEN** a start with key `k` that answered run `r`
- **WHEN** the same flow is started again with key `k`
- **THEN** the answer is run `r` with `repeat: true` and no run is queued

#### Scenario: A delivery remembered under the old scope is still a repeat
@e2e exclude Kernel contract with no screen, covered by PHPUnit
- **GIVEN** a delivery remembered under scope `flow-webhook-delivery` before the upgrade
- **WHEN** the same delivery is started through the contract within the transition release
- **THEN** the first run id is answered

### Requirement: Another app can resolve a webhook trigger address (REQ-FECS-WH-002)

OpenRegister MUST expose `FlowWebhookTargetReaderInterface::find(token)`, answering the flow id,
node id, the node's admission config and whether the flow is enabled, or null for an unknown token.
It MUST NOT answer a secret.

#### Scenario: A known token resolves without its secret
@e2e exclude Kernel contract with no screen, covered by PHPUnit
- **GIVEN** a saved flow with a webhook trigger
- **WHEN** another app looks up its token
- **THEN** it receives the flow, node and config, and no secret value
