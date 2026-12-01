# Tasks

## 1. Server

- [x] 1.1 `AuditTrailStatistics::totalsOfEveryPair()` and `AuditTrailMapper(Interface)::statisticsTotalsOfEveryPair()`: one grouped read over every stored pair, null on failure.
- [x] 1.2 `DashboardService`: instance totals, register and pair totals and orphaned audit totals from that read; the reads of before when it is null.

## 2. Verification

- [x] 2.1 PHPUnit: `AuditTrailStatisticsPerPairTest` (one grouped query, no filter; failure is null), `DashboardServiceAuditPairTotalsTest` (every entry from one read, orphans by valid combination, memo per answer, fallback).
- [x] 2.2 Live on the sandbox reference stack with a fleet's registers: TTFB before and after, answer byte-identical, in the PR body.
