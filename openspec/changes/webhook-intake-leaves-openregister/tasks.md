# Tasks: webhook-intake-leaves-openregister

Spec only in this PR. Implementation waits on Ruben's answers in `proposal.md`.

- [ ] 1. `FlowRunStarterInterface`, `FlowRunStart`, `FlowRunStarted` and the implementation over `FlowRunServiceInterface`, idempotency under scope `flow-run-start` with a read of the old scope (REQ-FECS-WH-001). Test: `tests/Unit/Service/Flow/FlowRunStarterTest.php`.
- [ ] 2. `FlowWebhookTargetReaderInterface` and its implementation over `FlowWebhookSecrets` and `FlowWebhookTargets` (REQ-FECS-WH-002). Test: asserts no secret in the answer.
- [ ] 3. After integriq ships its intake: the forwarding alias in `FlowWebhookController` and `webhookUrl` answering integriq's address (REQ-FWD-ALIAS-001). Test: controller test with a fake intake, and with integriq disabled.
- [ ] 4. Flow editor: "Incoming webhooks need integriq" on the trigger node when integriq is off (design D7). Test: vitest on the node form.
- [ ] 5. After the alias period (release M+2): remove `FlowWebhookController`, `Controller/Support/FlowWebhook*`, `WebhookProfileVerifier`, `WebhookVerificationProfile`, `WebhookCall`, `FlowWebhookRequest`, the four `/api/flows/hooks/*` routes and their tests; and in a follow-up change remove the requirement "A webhook trigger authenticates its caller" from `flow-webhook-delivery` (not in this change, so archiving it early cannot drop a requirement that still holds). Release note names the removal.
- [ ] 6. Docs: the flow trigger docs point at integriq for incoming webhooks.
