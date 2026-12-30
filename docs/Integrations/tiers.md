---
title: Where the integration tests run
sidebar_position: 99
description: Which integration tests run against mocks on every pull request, and which run daily against a Nextcloud with the backing app installed.
keywords:
  - Open Register
  - Integrations
  - Tests
  - CI
---

# Where the integration tests run

The link services that connect Open Register objects to other Nextcloud apps keep their unit tests in `tests/Unit/Service`. Each test class carries a `@group requires-app-<name>` tag naming the app it needs. Those tests run in two places.

| Where | When | What it proves |
| --- | --- | --- |
| Code Quality, PHPUnit job | every pull request and push to `main` | The services behave correctly against mocks, including when the backing app is missing. Blocking. |
| `requires-app PHPUnit groups` workflow (`.github/workflows/requires-app-suites.yml`) | daily at 03:41 UTC, and on dispatch | The same groups run on a real Nextcloud with each backing app installed. Not blocking. |

## The groups

| Group | Backing app | Link service tests |
| --- | --- | --- |
| `requires-app-cospend` | cospend | `CospendLinkServiceTest` |
| `requires-app-analytics` | analytics | `AnalyticsLinkServiceTest` |
| `requires-app-timemanager` | timemanager | `TimeTrackerLinkServiceTest` |
| `requires-app-photos` | photos | `PhotoLinkServiceTest` |
| `requires-app-bookmarks` | bookmarks | none yet: `BookmarkLinkServiceTest` names the group but no test carries the tag |
| `requires-app-spreed` | spreed (Talk) | `TalkLinkServiceTest` |
| `requires-app-maps` | maps | `MapLinkServiceTest` |
| `requires-app-collectives` | collectives | `CollectiveLinkServiceTest` |
| `requires-app-workflowengine` | workflowengine, shipped with the server | `FlowLinkServiceTest` |
| `requires-app-internal-api` | deck | `DeckCardServiceTest`, `TalkProviderTest` |

The tags sit on single test methods, so a group holds a few tests of its class, not the whole class. The `spreed` and `workflowengine` groups each hold one end-to-end placeholder that skips itself until the live round trips exist.

The daily job's summary shows one row per group with the number of tests that ran, passed, failed and were skipped. A group whose app cannot be installed on that Nextcloud is listed as **NOT RUN**, and the other groups still run.

## Adding a group

Tag the test class with `@group requires-app-<name>`, then add a line `requires-app-<name> <app>` to `APP_GROUPS` in the workflow. A tag that has no line there fails the daily job, so a new group is never silently skipped.

Today these tests only exercise the mocked paths and the "app unavailable" paths. The live round trips (create in the backing app, link, unlink) are tracked in ConductionNL/openregister#17673. Once those tests exist, this daily job is where they run.
