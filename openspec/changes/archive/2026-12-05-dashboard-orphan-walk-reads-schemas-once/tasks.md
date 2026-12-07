# Tasks

## 1. Server

- [x] 1.1 `DashboardService::preloadLinkedSchemas()` before the orphaned walk's per-register schema finds.

## 2. Verification

- [x] 2.1 PHPUnit: `DashboardServiceOrphanWalkPreloadTest` (one bulk read of the linked numeric ids first; a failed bulk read falls back to the single finds).
- [x] 2.2 Live on the sandbox reference stack with a fleet's registers: answers identical, TTFB before and after, in the PR body.
