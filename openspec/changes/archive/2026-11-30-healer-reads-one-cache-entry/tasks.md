# Tasks

## 1. Server

- [x] 1.1 `MagicMetadataColumnHealer`: healthy-table map (one cache entry per version, read once per process); healthy inspections add, failures and `forget()` remove (re-read first); per-table keys stay the fallback; `reset()` clears the process copy.

## 2. Verification

- [x] 2.1 PHPUnit: `MagicMetadataColumnHealerMapTest` (many tables, one read; expired or missing entry falls back to the table's key; inspection adds; forget re-reads and removes; a failed heal removes), `MagicMetadataColumnHealerBehaviourTest` updated for the second write.
- [x] 2.2 Live on the sandbox reference stack with a fleet's registers: `GET /api/dashboard` TTFB before and after, body identical, in the PR body.
