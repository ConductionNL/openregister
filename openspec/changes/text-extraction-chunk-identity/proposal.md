---
kind: code
depends_on: []
---

# Proposal: text-extraction-chunk-identity

## Summary

A text-extraction chunk job reads its objects as the system, with no session user, so every object in the chunk is extracted whoever wrote it. Who may see an object is still decided when search results are read.

## Why

Since openregister#4241, object text extraction in background mode is queued in chunks (`ObjectTextExtractionChunkJob`). Like every deferred listener job, a chunk runs as the actor `ListenerDeferralService` captured on the first `defer()` call of the process. One cron process can run several flows, each under its own `runAs` identity. All their objects land in chunks that run as the first flow's identity, and `MagicMapper::find()` reads with RBAC on, so objects that identity may not read fail one by one and are never extracted. Search then misses them.

Extraction is indexing, not a read on somebody's behalf. A trusted system read (`MagicRbacHandler::isTrustedSystemCaller()`) needs both no session user and an active system-operation scope, so the chunk job clears the user and runs inside `SystemOperationContext` for the extraction, then restores both.

## What changes

- `ObjectTextExtractionChunkJob` takes the `SystemOperationContextInterface` and runs the extraction of its chunk with the session user cleared, inside the system-operation scope. The previous user is restored in a `finally`.
- Nothing else changes: entries, chunking, the kill switch and the per-object job stay as they are.

## Out of scope

The bare numeric id as entry and dedupe key, and as `source_id` of the extraction index, is not unique across magic tables. That is a larger change to the extraction index and has its own story.

## Story

ConductionNL/openregister#17389 (refined from openregister#4241).
