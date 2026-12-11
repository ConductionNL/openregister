# Tasks

## 1. Emitted paths

- [x] 1.1 Flow node `optionsFrom` and `FlowWebhookSecrets::address()` name `/api/v1/`.
- [x] 1.2 Task (`TaskVtodoDocument`, `TaskVtodoRenderer`) and event (`VeventCodec`) `LINK`s name `/api/v1/objects/`.
- [x] 1.3 `ObjectResourceProvider` and `UrnService::objectApiUrl()` name `/api/v1/objects/`.

## 2. Recognised paths

- [x] 2.1 `CloudEventFormatter` takes the subject from `/api/v1/objects/...` too.
- [x] 2.2 `ObjectPreviewFormatter` recognises and invalidates the `api-v1` shape; `UrnService` resolves it.
- [x] 2.3 `SchemaChangeNoticeService::routePrefixes()` counts callers on both paths.

## 3. Verification

- [x] 3.1 Unit tests for every changed path.
- [x] 3.2 Live on the sandbox reference stack: a `/api/v1/` webhook address and the flow `optionsFrom` reads answer like their unversioned paths.
