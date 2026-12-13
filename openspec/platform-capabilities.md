# OpenRegister Platform Capabilities

**Read this before designing or building anything.** Every capability listed here is provided by OpenRegister or one of its in-flight changes; the consuming app does NOT reinvent it. This is the canonical answer to "is the platform already doing this?"

The file is the single source of truth read by:

- **Specter's `specter-prepare-context`** — when generating a context brief for a spec, the relevant rows are surfaced so the spec writer references the existing capability instead of prescribing bespoke code.
- **Hydra's builder + reviewer skills** (`team-backend`, `team-frontend`, `team-architect`) — when implementing or reviewing a spec, the builder reads this catalog to pick the right consumption mechanism.
- **Hydra's spec linter** (`scripts/lib/lint-spec-for-redundant-crud.py` — *planned, not yet shipped*) — when implemented, the linter will treat a spec's reference to a capability listed here as a positive signal (the spec is using the platform path) and will not flag it as a redundant wrapper. Until the linter ships, catalog maintenance is enforced manually by PR reviewers.

When OpenRegister adds a new capability, the implementer updates this file in the same PR. A capability that doesn't appear here is not yet platform-provided.

---

## How to use this catalog

When you're scoping a feature, walk top-down through the buckets below:

1. **Schema annotations** — declarative capabilities you turn on by adding a key to the schema JSON. No PHP, no Vue.
2. **NC-app integration providers** — surface OpenRegister objects in Nextcloud Activity / Calendar / Contacts / Mail / Files / etc. without per-app glue.
3. **Object interactions** — notes, tasks, files, tags, audit, versioning. Free with every OpenRegister object.
4. **Infrastructure** — events, webhooks, RBAC, multi-tenancy. Apps consume; they don't write.

If a feature fits one of these buckets, the spec output is configuration (annotation, manifest, integration registration), not a controller / service / view.

---

## 1. Schema annotations

Each annotation lives at the schema's top level. Validation runs at schema-save time and rejects malformed annotations with HTTP 422.

| Annotation | Status | Spec | What it provides |
|---|---|---|---|
| `x-openregister` | implemented | (object metadata) | Register + schema reference on every object |
| `x-openregister-relations` | implemented | `nextcloud-entity-relations` | Typed relations between objects (one-to-many, many-to-many, with cardinality) |
| `x-openregister-seeds` | implemented | (seed data spec) | Sample objects on install for demos / testing |
| `x-openregister-archival` | implemented | `archival-destruction-workflow` | Retention classification + archival metadata (Archiefwet) |
| `x-openregister-lifecycle` | implemented (pilot, decidesk Meeting) | `lifecycle-annotation` change | Declarative state machines: `field`, `initial`, `transitions{action: {from, to, requires?}}`. Pre-save validation rejects invalid transitions; sugar `POST /api/objects/{id}/transition` endpoint; `ObjectTransitionedEvent` joins the existing event family. Stored under `configuration['x-openregister-lifecycle']`. |
| `x-openregister-aggregations` | implemented + Postgres/MySQL/SQLite native + 60s cache (pilot, decidesk ActionItem) | `aggregations-annotation`, `aggregations-backend-native` (in progress), `add-time-bucket-aggregation`, `add-aggregation-enhancements` | Declarative `count`/`sum`/`avg`/`min`/`max`/`count_distinct` queries with optional groupBy. `GET /api/objects/aggregations/{register}/{schema}/{name}`. Native fast path covers equality + operator filters (`in`/`gt`/`gte`/`lt`/`lte`/`ne`) on Postgres (full vocab), MySQL (time-bucket only via `DATE_FORMAT`), and SQLite (time-bucket only via `strftime`); falls back to PHP runner over MagicMapper for unsupported shapes. Results 60s-cached per (register, schema, name, filter, RBAC scope) and evicted on object-write events; response carries `backend: "postgres" \| "mysql" \| "sqlite" \| "php-fallback"` for attribution. Solr facets / ES aggs paths are deferred. Stored under `configuration['x-openregister-aggregations']`. **Companion ad-hoc primitive** (added by `add-time-bucket-aggregation`, enhanced by `add-aggregation-enhancements`): `GET /api/objects/aggregations/{register}/{schema}/timeseries?field&interval&from&to` + GraphQL `groupBy: GroupByInput` arg on every auto-generated list query. Client-controlled bucketing on every supported engine; same row-level RBAC + multi-tenant predicate as the named path. Ad-hoc results are cached for up to 60 s with read-through semantics; cache is invalidated on every object lifecycle event on the affected `(register, schema)` pair via the shared `AggregationCacheInvalidationListener`. See `docs/technical/aggregation-api.md`. |
| `x-openregister-calculations` | implemented (pilot, decidesk ActionItem) | `calculations-annotation` change | Computed fields. JSON-shaped expression AST (concat, if, arithmetic, comparison, date diff, placeholders, dotted prop paths incl. `@self.created` / `@self.updated`). `materialise: true` evaluates at save and persists. `materialise: false` evaluates at render when `_extend=calculations`. Both shapes available; `occ openregister:rematerialise-calculations <register> <schema> [--dry-run]` reprocesses materialised calcs. |
| `x-openregister-notifications` | implemented v2 (pilot, decidesk Meeting) | `notifications-annotation`, `notifications-v2` (in progress) | Declarative notifications via `INotificationManager`. v2 trigger types: `created`/`updated`/`transition` (with optional action filter), `scheduled` (`intervalSec >= 60`, fires through 60s `ScheduledNotificationJob`), `threshold` (referenced aggregation + `op` + `value`, fires once per below→above transition via `AggregationThresholdListener`). Recipient kinds: `users`, `field`, `groups`, `relation`, `object-acl` (resolves ACL holders for `read`/`manage` permission), `expression` (DI-tagged `RecipientResolverInterface`). Channels: `nc-notification`, `email`, `activity`, `webhook` (with `webhook.persistent: true` auto-creating a `Webhook` entity via `NotificationsAnnotationInstaller` so delivery flows through the standard retry/HMAC/dead-letter pipeline), `talk` (chat post via Spreed REST). Subject template supports `{{prop}}` interpolation. Stored under `configuration['x-openregister-notifications']`. |

**Anti-pattern:** writing a `*Service::transition()` method, `*AnalyticsService::get*()` method, or `*NotificationService::notify*()` method against an OpenRegister object. The annotations above replace each of those classes wholesale.

---

## 2. NC-app integration providers

Each provider integrates OpenRegister objects with a Nextcloud app's native UI. Apps register implementations via DI tags; each provider follows the same `register / activate / deactivate` lifecycle.

| Provider | Status | Spec | Integrates with | Surface |
|---|---|---|---|---|
| Activity provider | implemented | `activity-provider` change | NC Activity app | Object create/update/delete events appear in the standard activity stream + dashboard widget + email digest. No per-app integration. Verified: object events flow live. |
| Calendar provider | implemented | `calendar-provider` change | NC Calendar | Object date fields surface as read-only calendar events. Schemas declare `calendarProvider` block in `configuration` (`enabled`, `dtstart`, `dtend`, `titleTemplate`, `color`). Provider bypasses multi-tenancy when listing schemas (per-object ACLs gate event content). |
| Contacts actions | partial (API only) | `contacts-actions` change | NC Contacts | `GET /api/contacts/match?email=&name=&organization=` endpoint live. `ContactMatchingService` fast-paths to empty when no schema declares `linkedTypes:["contact"]`. Provider registration deferred (registering at `IRegistrationContext` triggered eager evaluation in dev container). |
| Mail sidebar | partial (routes only) | `mail-sidebar` change | NC Mail | Routes `/api/emails/search`, `/api/emails/by-sender`, plus object-scoped CRUD live. `EmailLinkMapper` gracefully falls back when the dropped `openregister_email_links` table is missing. Full reverse-lookup via `_mail` JSON column needs a separate `EmailService` rewrite. |
| Mail Smart Picker | implemented | `mail-smart-picker` change | Mail / Talk / Text / Collectives | `ObjectReferenceProvider` registered. Verified: `/ocs/v2.php/references/providers` lists `openregister-ref-objects "Register Objects"`; URL extraction returns rich preview. |
| File actions | partial (skeleton) | `file-actions` change | NC Files | Rename/copy/move/version routes wired. 38 follow-up tasks (audit-trail wiring, lock semantics, FileMapper column additions, unit tests) deferred. |
| Profile actions | removed | `profile-actions` change | NC user profile | Password, avatar, notification settings, personal data export and deactivation are Nextcloud's own personal settings; the `/api/user/me`, `/api/user/me/*`, `/api/user/login` and `/api/user/logout` routes are removed. |

**Anti-pattern:** hand-coding `<App>ContactsMenu.vue`, `<App>CalendarSync.vue`, `<App>MailSidebar.vue`. Use the providers; they ship the integration uniformly.

---

## 3. Object interactions (free with every object)

OpenRegister wraps Nextcloud's native subsystems behind a unified API. Every object gets these without per-app code.

| Interaction | NC subsystem | Spec |
|---|---|---|
| Notes | `OCP\Comments\ICommentsManager` | `object-interactions` |
| Tasks | CalDAV via NC Calendar | `object-interactions` |
| Files | `OCP\Files\IRootFolder` | `object-interactions` |
| Tags | NC system tag manager | `object-interactions` |
| Audit trail (immutable, hash-chained) | OR's own table + `audit-hash-chain` spec | `audit-trail-immutable` |
| Versioning (snapshot/restore) | OR's own table | `content-versioning` |
| Deep links (cross-app navigation) | `deep-link-registry` spec | `deep-link-registry` |

**Anti-pattern:** writing `<App>NotesService`, `<App>TasksService`, `<App>FilesService`. Use the unified API; the integration with NC's native subsystems is already wired.

---

## 4. Infrastructure (apps consume; never write)

| Capability | Status | Spec | What apps get |
|---|---|---|---|
| Event-driven architecture | implemented | `event-driven-architecture` | 39+ typed event classes (`ObjectCreatingEvent`, `ObjectUpdatedEvent`, `ObjectDeletedEvent`, etc.). `IEventDispatcher` registration. `StoppableEventInterface` for pre-mutation hooks. |
| Webhooks with payload mapping | implemented | `webhook-payload-mapping` | `WebhookService`, `WebhookDeliveryJob`, `CloudEventFormatter`. Twig template payload mapping. HMAC, retry/backoff, dead-letter queue, multi-tenancy. |
| Notification delivery | implemented (extending) | `notificatie-engine` | `Notifier`, `NotificationService`, INotificationManager integration, channel adapters, user preferences. |
| RBAC (per-object ACLs) | implemented | `rbac-scopes` (active spec); `authorization-rbac-enhancement` (archived 2026-03-22) | Per-object permissions, scoped roles, RBAC-aware queries. |
| Multi-tenancy | implemented | `tenant-isolation-audit` + `tenant-lifecycle` + `tenant-quotas` (active specs); `saas-multi-tenant` (archived 2026-05-01) | Organisation scoping on every entity (`MultiTenancyTrait`). |
| Search + filter + facet | implemented | `zoeken-filteren` | `findObjects` with full-text search, faceted drill-down, multi-field sort, cursor + offset pagination. Backend-agnostic (Postgres / Solr / Elasticsearch). |
| Mappings (cross-system transformation) | implemented | (mappings spec) | Twig-based payload transformation between source + target schemas. |
| Geospatial metadata + map view | proposed | `geo-metadata-kaart` change | Lat/long extraction, map sidebar, geo-search. (Spec is in `openspec/changes/`; status reverts to `implemented` when it graduates to `openspec/specs/`.) |
| MCP discovery (AI agents) | implemented | `mcp-discovery` | AI-agent discovery endpoint exposing every OR-backed capability. |
| Tool-registry facade (cross-app tool-loop consumption) | implemented | `ai-mcp` (`or-tool-registry-facade` change) | `OCA\OpenRegister\Service\Mcp\ToolRegistryFacade` — a small, additive, public `listTools()`/`invokeTool()` surface over the chat-side `ToolRegistry`/`McpProviderBridge` wiring, for another app's own engine (e.g. Hermiq's ported `ToolLoop`) to call instead of depending on OR's internal registry classes directly. No impersonation; auth flows through the ambient NC session. |
| Chat/agents API deprecation + optional hermiq proxy | implemented | `chat-ai` (`or-chat-proxy-deprecation` change) | `ChatCompatMiddleware` + `Service\Chat\ChatProxyHandler`. Every `Chat*`/`Conversation`/`Agents` API response carries `Deprecation`/`Sunset`/`Link: rel="successor-version"` headers now that hermiq owns its own copy of the engine (`hermiq#12`/`#13`, merged). Optional, off-by-default `openregister.chat.proxyTo=hermiq` appconfig forwards JSON calls server-side and 308-redirects the SSE stream endpoint to hermiq's mirrored routes; falls back to local serving on any failure. OR's own engine/tables/routes are NOT deleted — that is a separate future change. |
| GraphQL API + SSE | implemented | `graphql-api` + `realtime-updates` | GraphQL surface over registers; subscriptions via Server-Sent Events. |
| OAS / OpenAPI generation | implemented | `openapi-generation` + `oas-validation` | Per-register OpenAPI 3 spec auto-generated from schemas. |
| Data import / export | implemented | `data-import-export` | Bulk import (CSV/JSON), bulk export (CSV/JSON/Excel/PDF). |
| Computed fields (basic) | proposed | `aggregations-and-calculations` | Declarative computed fields via `x-openregister-calculations`. |

**Anti-pattern:** writing `<App>EventListener` whose only job is to forward to an in-app handler (use existing event listeners directly), `<App>WebhookService` (use the platform's), `<App>RbacService` (use OR's RBAC), `<App>SearchService` (use `findObjects` with filter), per-app `Mapper` classes wrapping `ObjectService` (use the service directly).

---

## 5. Frontend abstractions (`@conduction/nextcloud-vue`)

The companion frontend library; same anti-duplicate principle.

| Capability | What it provides |
|---|---|
| `useObjectStore` | Canonical Pinia store consuming `findObjects` + CRUD endpoints. |
| Manifest renderer (`CnAppRoot`, `CnPageRenderer`, `CnAppNav`) | Declarative app shell from `src/manifest.json`. Tier 4 = full manifest-driven app. |
| `appSettings.fields[]` (proposed) | Manifest-declared settings form. `CnAppSettingsForm` reads/writes IAppConfig. |
| `dashboard.layout[]` (proposed) | Manifest-declared dashboard. KPI grid + list + tile + chart + custom widget bailout. |
| `pages[].config.actions[]` (proposed) | Manifest-declared detail-page action buttons. `kind: transition / endpoint / external / route`. |
| `objectStore.transition(type, id, action)` (proposed) | Companion to `x-openregister-lifecycle`. |
| `objectStore.aggregate(type, name, params?)` (proposed) | Companion to `x-openregister-aggregations`. |
| `CnIndexPage`, `CnDetailPage`, `CnDashboardPage` | Schema-driven pages: list / detail / dashboard. |
| `CnDataTable`, `CnFilterBar`, `CnFacetSidebar`, `CnPagination` | List-view building blocks. |
| `CnFormDialog`, `CnAdvancedFormDialog`, `CnSchemaFormDialog` | Schema-driven create/edit forms. |
| `CnObjectDataWidget`, `CnObjectMetadataWidget` | Object detail widgets. |

---

## When to write app-side code

After walking the catalog top-down, code is justified only for genuinely-bespoke domain logic:

- **LLM / orchestration / template generation** that isn't covered by `notificatie-engine` rendering (decidesk's minutes draft generation; pipelinq's email autocomposition).
- **External system clients / bidirectional sync** beyond what the existing integration providers cover (custom SMS provider; ICP scoring against a third-party API).
- **Bespoke UI** that the manifest layout vocabulary can't express (drag-to-customize dashboards; visual form builders; real-time DAG editors).
- **Workflow orchestration** with parallel branches, joins, conditional cascades — beyond a single state-machine table (pipelinq's automation engine).

Every other feature fits one of buckets 1–5 above.

---

## Catalog maintenance

This file is updated as part of every change that adds, modifies, or removes a platform capability. The change's `tasks.md` MUST include a step to update the catalog. *(Planned: a CI check for spec PRs that touch capability-providing specs without updating this file. Until that lands, enforcement is manual via PR reviewers — see review comment [#3200795013](https://github.com/ConductionNL/openregister/pull/1353#discussion_r3200795013).)*

**Spec column resolution rule.** Every value in the `Spec` column MUST resolve to either (a) a directory under `openspec/specs/`, (b) a directory under `openspec/changes/` (with the row's `Status = proposed`), or (c) an explicit archive note `archived <date>` for slugs whose only artefact lives under `openspec/changes/archive/`. A row whose Spec column references nothing resolvable is a catalog bug — fix the reference rather than leaving it dangling.

When adding a row:

- **Status** = `implemented` once the spec moves from `changes/` to `specs/`; `proposed` while still in `changes/`.
- **Spec** = the spec slug (no path; the catalog is in the same tree as both `changes/` and `specs/`, so consumers can resolve relative paths).
- **What it provides** = one sentence; full detail lives in the linked spec.

The catalog is intentionally short. Detail belongs in the specs.
