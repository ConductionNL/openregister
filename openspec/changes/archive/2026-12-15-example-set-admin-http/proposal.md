---
kind: code
---

# Proposal: example-set-admin-http

## Summary

An administrator loads, checks and removes an example set from the browser. Today every example set is reachable only through `occ openregister:example-set:*`, so a setup wizard cannot offer demo data and an admin without a shell cannot load it. This change gives the example-set loader an admin HTTP path next to the occ commands, and a PHP service interface other apps call in-process from their own setup controller.

## Why

- `ExampleSetInstallCommand`, `ExampleSetRemoveCommand` and `ExampleSetListCommand` are the only callers of the installer, the remover and the catalogue.
- The installer acts as cast accounts only from occ or a background job (`ExampleSetActingAs::refusal()`), so running it inside an admin's web request fails part way.
- Two installs of one set at the same time erase each other's record; the installer already holds `ExampleSetLock`, but a web caller gets no clear answer when it is busy.

## What changes

- `ExampleSetAdminServiceInterface` (`lib/Service/ExampleSet`): `sets()` lists the sets with their apps and whether each is loaded; `start()` queues one run (`check`, `install` or `remove`) of one set and refuses a second run of a set that is queued or running; `status()` reports the last run of a set; `runQueued()` performs a queued run. Other apps fetch it from the server container by interface name, duck-typed, as they do with other OpenRegister services.
- `ExampleSetRunJob` (a queued background job) performs the run. It runs with no signed-in user, inside `ExampleSetBackgroundRun`, so the installer may act as cast accounts and its store reads as the system, never as Anonymous.
- `ExampleSetController` serves `GET /api/example-sets`, `GET /api/example-sets/{set}/run`, `POST /api/example-sets/{set}/check`, `POST /api/example-sets/{set}/install` (optional `adopt` list and `refresh`) and `DELETE /api/example-sets/{set}`. Every route is admin only (`AuthorizedAdminSetting`). A second run of a set gets 409.
- New account passwords are kept encrypted with `ICrypto` until the status is read once, then deleted.

## Out of scope for this change

- The occ commands becoming thin wrappers over the service (follow-up task 4).
- OpenRegister's own wizard example-set step (follow-up task 5).

## Decisions

- One run record per set in app config (`example_set_run_<set>`), not a table: a set has at most one run at a time, and the record is small.
- A check is a run too. It may import a missing required register, so it must not run in the admin's request.
