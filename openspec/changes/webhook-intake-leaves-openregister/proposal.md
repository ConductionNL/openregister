# webhook-intake-leaves-openregister

Counterpart: integriq `openspec/changes/webhook-intake-in-integriq/`. integriq takes over first;
OpenRegister's receiver is removed last.

## Open questions for Ruben

Not decided here. The design assumes the default until answered.

1. **Outgoing webhooks stay?** `Webhook`, `WebhookLog`, `/api/webhooks/*` and the `/webhooks`,
   `/webhooks/logs` pages are OpenRegister posting its own events OUT. They are not the incoming
   flow hooks. Default: they stay in OpenRegister, untouched by this change.
2. **Alias period.** Default: the old addresses forward to integriq for two minor releases, then
   are removed. Or a fixed date?
3. **OpenRegister without integriq.** After removal, an instance with OpenRegister and no
   integriq has no incoming webhook trigger. Default: accepted; the flow editor shows the webhook
   trigger as "needs integriq", like other app-contributed triggers. Or keep a minimal receiver?
4. **Rows to migrate.** OpenRegister stores no incoming delivery log today, only dedup entries
   (24 hours in the distributed cache, or the `IdempotentAnswerStore` scope
   `flow-webhook-delivery`). Default: nothing is migrated; the dedup scope is read by the new
   contract so a delivery repeated across the switch still answers its first run. Confirm that
   no historic traffic needs to be reconstructed.

## Why

Ruben, 23 Dec 2026: integriq receives webhooks, logs incoming traffic and triggers flows;
OpenRegister keeps the flow engine and the credential broker.

## What changes

- **New Kernel contract `FlowRunStarterInterface`** (`lib/Kernel/Contracts/`): start a flow run
  with a trigger name, a context and an idempotency key; answer the run id, the existing run id
  for a key seen before, or the synchronous response. Today only
  `Service\Flow\FlowRunServiceInterface::queueRun` exists, which is not a Kernel contract and has
  no idempotency.
- **New Kernel contract `FlowWebhookTargetReaderInterface`**: token to `{flowId, nodeId, config}`,
  so integriq can resolve the addresses OpenRegister stamps. Token stamping on save
  (`FlowWebhookSecrets`) stays.
- **`CredentialBrokerHmacInterface::verifyHmac(HmacCheck)` is unchanged** and stays free of
  webhook concepts.
- **Phase B, release M:** `flowWebhook#receive` and `flowWebhook#challenge` forward the raw call
  to integriq's `WebhookIntakeInterface` when integriq is enabled, and keep today's behaviour when
  it is not. `FlowWebhookAddresses::webhookUrl` answers integriq's address when integriq is
  enabled.
- **Phase C, release M+2:** removed: `FlowWebhookController`, `Controller/Support/FlowWebhook*`
  (Admission, Answers, CallReaders, ControllerServices, DeliveryStores, Queueing, Running,
  Targets), `Service/Flow/WebhookProfileVerifier`, `WebhookVerificationProfile`, `WebhookCall`,
  `FlowWebhookRequest`, and the four routes at `/api/flows/hooks/*`. Kept: the
  `openregister.trigger-webhook` node type (the flow engine still runs it), `FlowWebhookSecrets`,
  `FlowWebhookTokens` and `FlowWebhookResponse` (the run's declared response).

## Impact

- Kernel: two new contracts, both small.
- Breaking only at Phase C, after the alias period, and only for callers that were not moved.
- ADRs: 003, 016, 022, 031, 063. Nothing provider-named.
