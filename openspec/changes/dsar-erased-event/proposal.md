---
kind: code
---

# Proposal: dsar-erased-event

## Summary

A leaf app (Pipelinq, for example) keeps personal data outside OpenRegister, such as BSN rows in its own tables. When OpenRegister carries out a data-subject erasure, that app has no way to hear of it and erase its own copy. OpenRegister now dispatches `DataSubjectErasedEvent` after `POST /api/gdpr/erase` has carried out a real (not dry-run) erasure, carrying the subject, the type filter, the erase mode that was carried out and the summary.

## Why

Art. 17 asks that a subject's data is erased everywhere the organisation keeps it. OpenRegister erases what it stores; without an announcement, every leaf app would have to poll or duplicate the subject discovery. Story: ConductionNL/openregister#20891; consumer: ConductionNL/pipelinq#6303.

## What changes

- New event class `OCA\OpenRegister\Event\DataSubjectErasedEvent` with read-only getters.
- `DataSubjectRequestController::erase()` dispatches it after a real run, with the mode the service reports it carried out; a dry run dispatches nothing.

## Out of scope

The Pipelinq listener (pipelinq#6303).
