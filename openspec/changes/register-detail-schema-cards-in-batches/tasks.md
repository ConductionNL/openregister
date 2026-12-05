# Tasks

## 1. Client

- [x] 1.1 `src/services/renderInBatches.js` (`renderInBatches`, `whenIdle`): a rendered count grown in batches; `RegisterDetail` renders `renderedSchemas` (the first `renderedSchemaCount` of `loadedSchemas`), restarts the batches when the list changes without shrinking, and stops them on unmount.

## 2. Verification

- [x] 2.1 Jest: `renderInBatches.spec.js`, `RegisterDetail.logic.spec.js` (batches, refresh, unmount); the register view specs unchanged and green.
- [x] 2.2 Live on the sandbox reference stack with a fleet's registers: long tasks, page totals and first content before and after, in the PR body.
