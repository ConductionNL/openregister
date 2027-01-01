# Tasks

## 1. Server

- [x] 1.1 `countAll()` (FindAllNewestFirstTrait), `WebhookLogMapper::countByWebhook()`, `EndpointLogMapper::countByEndpoints()`, declared on the mapper interfaces.
- [x] 1.2 `WebhooksController::logPage()`, `EndpointsController::logPage()` and `EndpointLogMapper::findPage()` count with them instead of reading every row.

## 2. Verification

- [x] 2.1 PHPUnit: `WebhooksControllerAllLogsGoldenTest` and `EndpointsControllerAnswersGoldenTest` re-recorded (every answer unchanged, only the recorded mapper calls), `EndpointsControllerAllLogsScopeTest`, `LogListCountsTest` (migrated SQLite: counts equal the unbounded lists).
- [x] 2.2 Live on the sandbox reference stack with 20,000 webhook logs: answers identical, TTFB before and after, in the PR body.
