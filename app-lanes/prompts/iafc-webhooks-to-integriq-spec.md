# Lane iafc-webhooks-to-integriq-spec: spec the move of webhook intake from OpenRegister to integriq (23 Dec 2026, priority 1)

First read `app-lanes/prompts/iafc/COMMON.md`, and follow it. This lane writes SPECS ONLY, no implementation. Load the `writing` skill before writing prose.

## Ruben's decision (23 Dec 2026, his words)
"webhooks do feel like something integriq and not open register should handle" and "integriq should be the one to trigger flows, and also log incoming webhook traffic". Confirmed by Ruben: spec the move first.

So:
- **integriq owns:** receiving webhooks (the public addresses), admission, verification, logging of incoming webhook traffic (the log page), delivery storage, queueing, and starting the flow run.
- **OpenRegister keeps:** the flow engine (runs a flow when integriq starts it, through a Kernel contract) and the credential broker, whose `CredentialBrokerHmacInterface::verifyHmac(HmacCheck)` stays a generic "signature + stored secret answers a bool" primitive with no webhook concepts.

## What exists today (openregister tag v2.2.0-beta.7)
- `lib/Controller/FlowWebhookController.php` plus `lib/Controller/Support/FlowWebhook*` (Admission, Answers, CallReaders, ControllerServices, DeliveryStores, Queueing, Running, Targets), added 14 Nov in 7149845565d (flow-calendar-and-webhook-triggers).
- `lib/Service/Flow/WebhookProfileVerifier.php`: webhook authentication profiles (beta.7, 70c11c80e44).
- Routes in `appinfo/routes.php` around line 993 (incoming-webhook flow triggers, the path variant, the GET challenge) and the UI pages `/webhooks`, `/webhooks/logs`.
- The flow trigger type `webhook` in the flow definitions and every configuration package that declares one (integriq `configurations/github-issues`, the Jira/Tempo packages, intake).
- integriq's own receivers (`lib/Service/JiraTempoSync/*WebhookReceiver.php`, `lib/Service/Intake/WebhookConnection.php`, GitHub App) and lane `iafc-integriq-broker-port` (porting them to `verifyHmac`).

## Deliver
One OpenSpec change per repo, cross-referencing each other, in ONE PR each (spec-only):
- integriq `openspec/changes/webhook-intake-in-integriq/`: proposal, design, specs, tasks. Cover the address scheme (and whether the existing OR webhook URLs keep working: registered webhooks at GitHub, Jira, Tempo must not break; propose a redirect or alias period and say how long), admission, verification via `verifyHmac`, traffic log (what is logged, retention, never the body's secrets), delivery storage and retry, queueing, starting a flow run through an OR Kernel contract, the UI move, and how configuration packages declare a webhook trigger afterwards.
- openregister `openspec/changes/webhook-intake-leaves-openregister/`: what OR exposes (a "start a flow run with this payload" Kernel contract, if one does not exist yet), what is removed and in which release, the data migration of existing webhook delivery and log rows, and the order: integriq takes over first, OR's receiver is removed last.
- List open questions for Ruben at the top of each proposal; do not decide them yourself.

## Do NOT
Write no implementation code; do not touch OR's receiver. Do not merge: the coordinator (local session apps-extra-11) merges.

## Finished
Both spec PRs open. Append their links and the open questions to `iafc/RESULTS.md`, create `accounts/done/iafc-webhooks-to-integriq-spec`, say finished.
