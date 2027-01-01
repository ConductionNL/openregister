# OpenRegister Feature Documentation

OpenRegister is the core data registration platform for Nextcloud — a structured data engine that turns any Nextcloud installation into a domain-specific or organisational data register. It provides schema-driven object storage, flexible querying, rich access control, government-compliant archiving, workflow automation, and AI-ready APIs.

## GEMMA Reference Components

OpenRegister implements or supports the following GEMMA (Gemeentelijke Model Architectuur) reference components:

| Component | Category | GEMMA URL |
|-----------|----------|-----------|
| Gegevensmagazijncomponent | Objectregistratie | [GEMMA](https://gemmaonline.nl/index.php/GEMMA/id-06321658-50d1-4153-b007-6630ffabcd80) |
| Gegevensdistributiecomponent | Objectregistratie | [GEMMA](https://gemmaonline.nl/index.php/GEMMA/id-6c681cd8-9401-4103-82fc-51c0492d67e7) |
| Serviceregistercomponent | Objectregistratie | [GEMMA](https://gemmaonline.nl/index.php/GEMMA/id-c39c9b8f-efb0-47b5-a288-fb7a8f57393e) |
| Bedrijven- en instellingen-registratiecomponent | Objectregistratie | [GEMMA](https://gemmaonline.nl/index.php/GEMMA/id-cd0ddeb9-42dc-4385-9a78-0cca5e835e5e) |
| Terugmeldingen-registratiecomponent | Objectregistratie | [GEMMA](https://gemmaonline.nl/index.php/GEMMA/id-f284907e-1ac9-4742-a5a7-1e583838afc4) |
| Documentregistratiecomponent | DMS | [GEMMA](https://gemmaonline.nl/index.php/GEMMA/id-0e99ec6c-283a-4ec9-8efa-e11468e6b878) |
| Documentbeheercomponent | DMS | [GEMMA](https://gemmaonline.nl/index.php/GEMMA/id-25ee9ea7-be66-4bdd-b40c-191777a88b35) |
| Archiefregistratiecomponent | Archivering | [GEMMA](https://gemmaonline.nl/index.php/GEMMA/id-215355e8-af2a-4274-bd42-b57c214166fe) |
| Archiefbeheercomponent | Archivering | [GEMMA](https://gemmaonline.nl/index.php/GEMMA/id-b209fee8-d39a-4699-b0b4-02273c35c8c1) |
| Archiefportaalcomponent | Archivering | [GEMMA](https://gemmaonline.nl/index.php/GEMMA/id-6244d235-9319-48dd-b7b8-8701e0bde21d) |

## Standards Compliance

| Standard | Scope | Status |
|----------|-------|--------|
| Archiefwet 1995 | Archival retention, destruction, e-Depot transfer | Implemented |
| MDTO (Metagegevens Duurzaam Toegankelijke Overheidsinformatie) | Archival metadata XML, SIP packages | Implemented |
| NEN 15489 | Records management, destruction workflows | Implemented |
| AVG / GDPR Article 30 | Processing activity register (verwerkingsregister) | Spec defined |
| BIO (Baseline Informatiebeveiliging Overheid) | Audit logging, access control | Implemented |
| NL API Design Rules | REST API, versioning, Dutch government API interoperability | Implemented |
| ZGW APIs (Zaakgericht Werken) | Cases, documents, authorisations; mapped via Procest app | Via Procest |
| CloudEvents v1.0 | Webhook payload format, event bus | Implemented |
| VNG Notificaties API | Dutch government notification delivery format | Implemented |
| JSON Schema (Draft 7 / 2020-12) | Object validation | Implemented |
| OpenAPI 3.1.0 | API documentation, OAS generation per register | Implemented |
| GraphQL | Query and subscription API, auto-generated from schemas | Implemented |
| MCP (Model Context Protocol) | AI agent tool and resource access, JSON-RPC 2.0 | Implemented |
| OAuth2 / RBAC Scopes | Group-based scopes in OAS security definitions | Implemented |
| iCalendar RFC 5545 | Tasks/TODOs on objects via CalDAV | Implemented |
| Schema.org | Schema import from Schema.org vocabulary | Implemented |
| GGM (Gemeentelijk Gegevensmodel) | Schema import from Dutch municipal data model | Implemented |

## Feature Index

| Feature | Doc | Category | Status | Key Standards |
|---------|-----|----------|--------|---------------|
| Registers & Schemas | [registers-and-schemas.md](registers-and-schemas.md) | Core | Implemented | JSON Schema, Schema.org, GGM |
| Custom Validation Messages | [validation-messages.md](validation-messages.md) | Core | Implemented (backend) | `x-error-messages` per property and rule, per language |
| External Databases as Virtual Registers | [dbal-virtual-registers.md](dbal-virtual-registers.md) | Core | Implemented | Doctrine DBAL, JSON Schema, Common Ground (data at the source) |
| Nextcloud Tables as Virtual Registers | [tables-virtual-register.md](tables-virtual-register.md) | Core | Implemented | Nextcloud Tables, JSON Schema, Common Ground (data at the source) |
| Object Storage & Lifecycle | [object-storage.md](object-storage.md) | Core | Implemented | UUID, soft delete, versioning |
| Search, Filtering & Faceting | [search-and-faceting.md](search-and-faceting.md) | Core | Implemented | NL API Design Rules, PostgreSQL, Solr, Elasticsearch |
| Access Control (RBAC) | [access-control.md](../Features/access-control.md) | Security | Implemented | OAuth2 scopes, ZGW Autorisaties, BIO |
| Content Versioning & Audit Trail | [versioning-and-audit.md](versioning-and-audit.md) | Compliance | Implemented | Archiefwet, BIO, AVG |
| Draft Versions | [draft-versions.md](draft-versions.md) | Core | Implemented | Named drafts beside the published record, promotion with conflict check, expiring site preview |
| Breaking Schema Change Notice | [schema-change-notice.md](schema-change-notice.md) | Core | Implemented | Nextcloud notifications, HTTP Link header |
| Data Import & Export | [data-import-export.md](data-import-export.md) | Integration | Implemented | CSV, Excel, JSON, XML, OpenAPI |
| Event-Driven Architecture | [event-driven-architecture.md](event-driven-architecture.md) | Integration | Implemented | CloudEvents v1.0, PSR-14 |
| Webhooks & Notifications | [webhooks-and-notifications.md](webhooks-and-notifications.md) | Integration | Implemented | CloudEvents, HMAC, VNG Notificaties |
| Object Read State | [object-read-state.md](object-read-state.md) | Collaboration | Implemented | Per-user unread, tab badges, bell cleared by the work |
| Favourites & Recently Opened | [favourites-and-recent.md](favourites-and-recent.md) | Collaboration | Implemented | Per-user star, view history, two index lenses |
| Follow and Catch Up on Records | [follow-and-catch-up.md](follow-and-catch-up.md) | Collaboration | Implemented | Follow toggle, unread tab badges and the Following, Recent and Unread filters on OpenRegister's own screens |
| BAG Address Lookup | [bag-address-lookup.md](bag-address-lookup.md) | Integration | Implemented | National BAG load, postcode + number lookup, public throttled endpoint |
| Access Links | [access-links.md](access-links.md) | Collaboration | Implemented | Scoped, expiring link that opens one record without an account |
| Expired Object Sweep | [expired-object-sweep.md](expired-object-sweep.md) | Data Modelling | Implemented | A schema opts in to `x-openregister.expiry`; a daily job deletes or anonymises expired objects, `occ openregister:expiry:sweep --dry-run` |
| Collections Across Apps | [collaboration-resources.md](collaboration-resources.md) | Collaboration | Implemented | A record joins a Nextcloud collection beside its folder, conversation and board |
| Generated Identifiers | [generated-identifier.md](generated-identifier.md) | Data Modelling | Implemented | Case numbers from a named sequence and a format, frozen after issue |
| Object Slugs | [object-slugs.md](object-slugs.md) | Data Modelling | Implemented | Slug per object from a configured field, unique per register and schema, frozen once set, `occ openregister:backfill-slugs` |
| Forms into their destination | [form-destination.md](form-destination.md) | Data Modelling | Implemented | A form is checked against its destination schema and submits into that object in one request |
| Record Templates | [record-templates.md](record-templates.md) | Data Modelling | Implemented | Named, shareable starting values for new records |
| Flows (Workflow Automation) | [flows.md](flows.md) | Automation | Implemented | The built-in flow engine: triggers, steps, approvals, run history. External tools: see [workflow-automation.md](workflow-automation.md) |
| Workflow Automation (external tools) | [workflow-automation.md](workflow-automation.md) | Integration | Implemented | Integration with external automation tools (n8n, Windmill), schema hooks. Built-in automation: see [flows.md](flows.md) |
| Object Actions | [object-actions.md](object-actions.md) | Automation | Implemented | Declared verbs per schema: list, run, audit |
| Archiving & Records Management | [archiving.md](archiving.md) | Compliance | Implemented | Archiefwet, MDTO, NEN 15489, e-Depot |
| OpenAPI & GraphQL APIs | [api-generation.md](api-generation.md) | Integration | Implemented | OpenAPI 3.1.0, GraphQL, NL API Design Rules |
| AI & MCP Integration | [ai-and-mcp.md](ai-and-mcp.md) | AI | Implemented | MCP, JSON-RPC 2.0, SSE |
| Object Interactions | [object-interactions.md](object-interactions.md) | Collaboration | Implemented | CalDAV, RFC 5545, Nextcloud Comments |
| Real-Time Updates | [realtime-updates.md](realtime-updates.md) | Integration | Implemented | SSE, WebSocket, notify_push |
| Multi-Tenancy & SaaS | [multi-tenancy.md](../Features/multi-tenancy.md) | Platform | Implemented | Organisation scoping, quota management |
| Deep Link Registry | [deep-link-registry.md](deep-link-registry.md) | Integration | Implemented | Nextcloud app interoperability |
| Schema-Scoped Reference Providers | [schema-scoped-reference-providers.md](schema-scoped-reference-providers.md) | Platform | Implemented | Nextcloud Smart Picker, unified search |
| Computed Fields | [computed-fields.md](computed-fields.md) | Core | Implemented | Twig expressions, server-side evaluation |
| Geo Metadata & Map Visualization | [geo-metadata.md](geo-metadata.md) | Core | Planned | GeoJSON, PDOK, RD/WGS84 |

## Feature Categories

### Core Data Management
The foundational layer for defining, storing, and querying structured data.

- [Registers & Schemas](registers-and-schemas.md) — JSON Schema-based data model definition, import from Schema.org and GGM
- [Custom Validation Messages](validation-messages.md) — A property's own message per failed rule, in the request language, with plain-text placeholders
- [Object Storage & Lifecycle](object-storage.md) — CRUD, soft delete, relations, file attachments, locking
- [Search, Filtering & Faceting](search-and-faceting.md) — Full-text search, field filtering, faceted drill-down, multi-backend
- [Computed Fields](computed-fields.md) — Server-side Twig expressions for derived properties

### Security & Access Control
Fine-grained authorization at every level of the data hierarchy.

- [Access Control (RBAC)](../Features/access-control.md) — Register, schema, row, and property level permissions; OAuth2 scopes

### Compliance & Audit
Meeting Dutch government regulatory requirements.

- [Content Versioning & Audit Trail](versioning-and-audit.md) — Immutable hash-chained audit log, semantic versioning, rollback
- [Draft Versions](draft-versions.md) — Named drafts of a record, promotion with per-field conflict detection, and a preview link for the public website
- [Breaking Schema Change Notice](schema-change-notice.md) — Who a breaking schema change affects, the notice they get, following a schema, the change header
- [Archiving & Records Management](archiving.md) — Retention schedules, destruction workflows, MDTO XML, e-Depot transfer (SIP)
- [DSAR Deadline Escalation & DPIA Detection](dsar-escalation-and-dpia.md) — Temporal deadline-reminder/escalation/breach sweep + GDPR art-35 DPIA pattern detection, policy-pack-driven (ADR-047)

### Integration
Connecting OpenRegister to external systems and workflows.

- [Data Import & Export](data-import-export.md) — CSV, Excel, JSON, XML, OpenAPI configuration portability
- [Event-Driven Architecture](event-driven-architecture.md) — Typed PHP events, pre/post mutation hooks, StoppableEventInterface
- [Webhooks & Notifications](webhooks-and-notifications.md) — CloudEvents delivery, HMAC signing, VNG Notificaties, retry
- [Object Read State](object-read-state.md) — Per-user unread state, the unread filter, tab badges, snooze and archive
- [Favourites & Recently Opened](favourites-and-recent.md) — Per-user star, view history, the `_favourite` and `_recent` lenses
- [Follow and Catch Up on Records](follow-and-catch-up.md) — Follow, Mark as unread and tab badges on the record page; the Following, Recent and Unread filters on the Tables page
- [BAG Address Lookup](bag-address-lookup.md): load the national BAG address set and find an address by postcode and house number
- [Access Links](access-links.md): share one record with somebody who has no account, revocably and on the audit trail
- [Expired Object Sweep](expired-object-sweep.md): delete or anonymise objects whose expiry has passed, skipping legal holds, with a dry run
- [Collections Across Apps](collaboration-resources.md): put a record in a Nextcloud collection beside the folder and the conversation that belong to it
- [Generated Identifiers](generated-identifier.md) — `x-openregister-generated`, a named counter, a format, and a value that cannot be edited
- [Record Templates](record-templates.md) — Named starting values per schema, shared like saved views, offered only to users who may create there
- [Flows (Workflow Automation)](flows.md) — The built-in flow engine: canvas, triggers, steps, approvals, runs, kill switch, shipping flows
- [Workflow Automation (external tools)](workflow-automation.md) — Schema hooks and integration with external tools (n8n, Windmill); for built-in automation see [Flows](flows.md)
- [Object Actions](object-actions.md) — Declared verbs that run a transition, a flow or inline steps, listed per object with rights and preconditions
- [OpenAPI & GraphQL APIs](api-generation.md) — Auto-generated specs and GraphQL schema per register
- [Real-Time Updates](realtime-updates.md) — SSE subscriptions, RBAC-filtered events, reconnection with replay
- [Semantic Object Handoff](semantic-object-handoff.md) — Cross-app object conversion via canonical kinds (ns#Case, ns#Quote, …), declarative dialect, queue-mode deferral, provenance both ways (ADR-051)

### AI & Agent Interfaces
Enabling AI systems and LLMs to access register data.

- [AI & MCP Integration](ai-and-mcp.md) — MCP standard protocol, tool discovery, tiered REST discovery catalog

### Collaboration
Human-to-human and human-to-system interaction on objects.

- [Object Interactions](object-interactions.md) — Notes, tasks (CalDAV), file attachments, tags
- [Synced notes](synced-notes.md) — Comments from another system kept as notes, with their source, author and time

### Platform
Infrastructure for multi-tenancy and app interoperability.

- [Instance Hardening](instance-hardening.md): one page of security controls with the floor beside each one, and a refusal for a change that crosses it

- [Multi-Tenancy & SaaS](../Features/multi-tenancy.md) — Organisation isolation, quota enforcement, tenant lifecycle
- [Deep Link Registry](deep-link-registry.md) — Boot-time URL routing from consuming Nextcloud apps
- [Schema-Scoped Reference Providers](schema-scoped-reference-providers.md) — Reusable base classes letting a consuming app expose one schema as its own Smart Picker entry
- [Workflow progress](flow-progress.md): how the work in one workflow is going, per step
- [Decision tables in DMN](decision-tables-dmn.md): export a decision table as a DMN 1.3 file and import one
- [Delegating a task, and a stand-in during an absence](task-delegation-and-substitution.md): the mandate check and the audit
