# Spec drift: file download, action registry, settings facade

## Why

Three specs describe behaviour the code no longer has, so their scenarios cannot be linked to a test and they mislead a reader (found while linking scenarios for #17037):

- `api-authorization` says a download of a file whose parent object the caller may not read is a 403. The code answers 404 on purpose, so the answer does not reveal that the file exists, and a unit test pins that.
- `action-registry` specifies the `Action` entity, its `/api/actions` routes, listener, events and log. All of it was removed when OpenRegister kept one flow engine (ADR-065); `Version1Date20260903150000` drops the `oc_openregister_actions` table.
- `settings-management` illustrates the facade with `updateSolrSettingsOnly()`, which no longer exists.

## What changes

- MODIFIED `api-authorization`: the download scenario states the 404, linked to its unit test.
- MODIFIED `settings-management`: the facade scenario uses `getLLMSettingsOnly()`, linked to its unit test.
- REMOVED `action-registry`: all thirteen requirements, each with the reason and a pointer to `single-flow-engine`.

No code changes.

## Impact

Specs only. Tracking story: ConductionNL/openregister#17864.
