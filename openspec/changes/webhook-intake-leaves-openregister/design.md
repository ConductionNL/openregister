# Design: webhook-intake-leaves-openregister

## D1 · `FlowRunStarterInterface`

```php
interface FlowRunStarterInterface {
    public function start(FlowRunStart $start): FlowRunStarted;
}
```

`FlowRunStart` (value object, so the method keeps to the 2-parameter bound): `flowId`, `trigger`
(for webhooks `webhook`), `context` (the bound request), `idempotencyKey` (nullable), `mode`
(`queued` or `sync`). `FlowRunStarted`: `runId`, `repeat` (true when the key was seen), and for a
sync run the declared response (`FlowWebhookResponse`).

The implementation wraps `FlowRunServiceInterface::queueRun` and the synchronous path the
controller uses today. It is generic: any app may start a run, the webhook is only the first
caller.

## D2 · `FlowWebhookTargetReaderInterface`

`find(string $token): ?FlowWebhookTarget` with `flowId`, `nodeId`, `config` (the node's
`authentication`, `verification`, `deliveryId`, `challenge`, `maxBytes`) and `enabled`. It reads
what `FlowWebhookSecrets::find` and `FlowWebhookTargets` read today. It never returns a secret:
secrets stay behind `credentialRef` and `verifyHmac`.

## D3 · Deduplication moves into the starter

The idempotency key is remembered with `IdempotentAnswerStoreInterface` under scope
`flow-run-start`, binding = the flow id. For one release the starter also reads the old scope
`flow-webhook-delivery` and the `openregister-flow-hooks` cache, so a delivery repeated across the
switch answers its first run id. The old scope and cache are not written any more.

## D4 · Order

| Step | Repo | Release |
|---|---|---|
| 1. Contracts D1, D2 and their implementations | openregister | M |
| 2. integriq intake, traffic log, page | integriq | N (needs step 1) |
| 3. Forwarding alias and `webhookUrl` answering integriq's address | openregister | M or M+1, after integriq N is released |
| 4. Ensure pass moves registrations (no code, runs daily) | integriq | during the alias period |
| 5. Remove the receiver and its routes | openregister | M+2 (open question 2) |

Step 5 MUST NOT ship before a release in which the forwarding has run, and it MUST NOT ship while
integriq's traffic page still shows `via: alias` deliveries from the last 14 days (checked by hand
by the release owner; listed in the release notes).

## D5 · Forwarding during the alias period

The OpenRegister route reads the raw body and headers, resolves `WebhookIntakeInterface` from
integriq's container with `IAppManager::isEnabledForUser` guarding the call, and returns integriq's
answer unchanged. When integriq is not enabled, the existing receiver runs. No second admission:
integriq admits. The forwarded call is marked `via: alias` in integriq's log.

## D6 · Data migration

None needed (open question 4): there is no incoming delivery table. Outgoing `WebhookLog` rows are
not touched. Token records in appconfig (`flow_hook_<token>`) stay where they are and are read by
D2.

## D7 · The flow editor

The `openregister.trigger-webhook` node shows the integriq address. When integriq is not enabled
the node shows "Incoming webhooks need integriq" (open question 3) and the flow can still be
saved; nothing is received.
