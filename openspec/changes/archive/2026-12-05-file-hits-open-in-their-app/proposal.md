---
kind: code
depends_on: []
---
# Proposal: file-hits-open-in-their-app

## Summary

An employee types a word from a document into Nextcloud's search bar. OpenRegister's search finds the file through its extracted text and shows it as a file hit, but the hit opens the object the file is attached to, not the document. An app that has its own view of a document (filinq's My documents opens the viewer from `?file=<id>`) cannot say so: the deep link registry has a route for objects and one for tasks, none for files. This change lets an app register a route for the files attached to the objects of a schema, and the file hits use it.

## Halves this closes

Item 3 of ConductionNL/openregister#11037 ("a way for an app to give a file hit its deep link, as `deepLinks` does for objects"). Items 1 and 2 are on main (`scoped-file-content-search`, `content-search-index`'s file arm in `ObjectsProvider`). The consumer is filinq `work-content-search` task 2.4 (REQ-WCS-004).

## What is there

- `DeepLinkRegistration` carries `urlTemplate` (objects) and `taskUrlTemplate` (tasks, `flow-task-search-provider`), resolved by `DeepLinkRegistryService::resolveUrl()` and `::resolveTaskUrl()`.
- `GenericDeepLinkRegistrationListener` reads an app's `src/manifest.json` `deepLinks` entries.
- `ObjectsProvider::fileEntries()` builds a file hit from `FileHitSearch` and links it to the owning object's `resourceUrl`.

## What changes

- `DeepLinkRegistration` gains an optional file route (`withFileUrlTemplate()`) with `{fileId}`, `{objectUuid}`, `{register}` and `{schema}` placeholders, resolved by `resolveFileUrl()` and by `AppDeepLinksInterface::resolveFileUrl()` on the registry.
- A manifest `deepLinks` entry may name `fileUrlTemplate`; the generic listener carries it into the registry.
- The search result formatter answers a file's route (`fileUrl()`); a file hit links to the owning app's file route when the object's (register, schema) pair registered one, else to the object as today. A route with a placeholder left unfilled, or a registry that fails, falls back to the object.

## What does not change

Who may see a file hit: it is still reached only through its readable object (RBAC and tenancy, `FileHitSearch::readableOwner()`). The route only decides where a hit the caller may already see opens.

## ADRs

- ADR-022: the index and the hits stay OpenRegister's; the app supplies only a route.
- ADR-031: declarative, a manifest field beside the existing deep links.
