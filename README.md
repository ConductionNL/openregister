<p align="center">
  <img src="img/app-store.svg" alt="OpenRegister logo" width="80" height="80">
</p>

<h1 align="center">OpenRegister</h1>

<p align="center">
  <strong>Flexible object storage for Nextcloud — schema-driven registers with REST APIs, multi-tenancy, and audit trails</strong>
</p>

<p align="center">
  <a href="https://github.com/ConductionNL/openregister/releases"><img src="https://img.shields.io/github/v/release/ConductionNL/openregister" alt="Latest release"></a>
  <a href="https://github.com/ConductionNL/openregister/blob/main/LICENSE"><img src="https://img.shields.io/badge/license-EUPL--1.2-blue" alt="License"></a>
  <a href="https://github.com/ConductionNL/openregister/actions"><img src="https://img.shields.io/github/actions/workflow/status/ConductionNL/openregister/ci.yml?label=quality" alt="CI"></a>
  <a href="https://openregister.conduction.nl"><img src="https://img.shields.io/badge/docs-openregister.conduction.nl-green" alt="Documentation"></a>
</p>

---

Mirror: https://codeberg.org/Conduction/openregister (read-only; work and issues on GitHub)

OpenRegister provides a way to quickly build and deploy standardized data registers in Nextcloud. Define your data models with JSON Schema, store objects in high-performance registers, and expose them through REST APIs that follow NLGov API Design Rules and Common Ground principles.

It is the shared data backbone for apps like [OpenCatalogi](https://github.com/ConductionNL/opencatalogi), [Procest](https://github.com/ConductionNL/procest), [Pipelinq](https://github.com/ConductionNL/pipelinq), and [Software Catalogus](https://github.com/ConductionNL/softwarecatalog).

## Screenshots

<table>
  <tr>
    <td><img src="img/screenshot-dashboard.png" alt="Dashboard overview with register statistics" width="320"></td>
    <td><img src="img/screenshot-registers.png" alt="Register management view" width="320"></td>
    <td><img src="img/screenshot-objects.png" alt="Object list and detail view" width="320"></td>
  </tr>
  <tr>
    <td align="center"><em>Dashboard</em></td>
    <td align="center"><em>Registers</em></td>
    <td align="center"><em>Objects</em></td>
  </tr>
</table>

## Features

### Core

- **Schema-driven Registers** — Define data structures with JSON Schema and organize them into registers
- **Full CRUD API** — Create, read, update, and delete objects through a standards-compliant REST API
- **Multi-tenancy** — Complete organization-based data isolation with user management
- **Role-based Access Control** — Fine-grained permissions at register, schema, and object level
- **Audit Trails** — Full history of all object changes with user attribution
- **Time Travel** — View and restore previous object states at any point in time
- **Soft Deletes** — Safely remove objects with configurable retention and recovery
- **Object Relations** — Create and manage typed connections between objects across registers
- **File Attachments** — Manage files with text extraction, OCR, and version control
- **Schema Validation** — Validate objects against JSON Schema with enhanced error messages
- **Object Locking** — Prevent concurrent modifications for data integrity
- **Bulk Operations** — Perform batch create, update, and delete operations
- **Events and Webhooks** — React to data changes with events for integrations and automation
- **Data Filtering** — Select specific properties to return for data minimization and GDPR compliance

### Search and AI

- **Full-text Search** — Search across registers with PostgreSQL pg_trgm, no external engine required
- **Automatic Faceting** — Dynamic filtering based on object properties with UUID resolution
- **Semantic Search** — AI-powered search using PostgreSQL pgvector for meaning-based discovery
- **Vector Embeddings** — Automatic vectorization of objects and files stored natively in PostgreSQL
- **File Vectorization** — Chunk and vectorize documents (PDF, DOCX, images with OCR) for semantic search
- **Content Generation** — AI-powered text generation, summarization, translation, and classification
- **LLM Providers** — Supports OpenAI, Ollama (local), Fireworks AI, and Azure OpenAI

### Integrations

- **Pluggable integration registry** — Object surfaces (sidebar tabs, dashboard widgets, detail pages, reference properties) are driven by a registry of `IntegrationProvider`s. Five built-ins ship out of the box (Files, Notes, Tags, Tasks, Audit Trail); apps add their own — including OpenConnector-backed external integrations like xWiki — without touching OpenRegister core. See [docs/Integrations/pluggable-integration-registry.md](docs/Integrations/pluggable-integration-registry.md) for the "how to add an integration" walkthrough.
- **SOLR Integration** — Optional Apache Solr for advanced search scenarios
- **Source Synchronization** — Keep registers in sync with external data sources
- **Schema Import** — Import schemas from external sources: schema providers (an Objecttypen API instance today, more kinds in progress) fetched live through one guarded fetcher with a reference plan for linked schemas, plus Schema.org types and GGM (Gemeentelijk Gegevensmodel) objecttypes from bundled, versioned snapshots. Datatype mapping, Dutch metadata preserved, pre-filled JSON-LD vocabulary, import provenance, a nightly source check and a guarded update from source with keep-local per conflict. The upload path also detects (or is told) its dialect (`json-schema` / `openapi` / `schema.org` / `ggm`) and rejects unidentifiable input with HTTP 422. Import only: schemas, not object data. See [docs/Features/schema-import.md](docs/Features/schema-import.md).
- **CalDAV Tasks** — Attach Nextcloud tasks and comments directly to data objects
- **JSON-LD and Linked Data** — Opt-in read-side JSON-LD output via content negotiation (`Accept: application/ld+json`) on the object read endpoints, with `@id` set to the canonical object URI, a `@context` derived from the schema definition, and dereferenceable `/api/contexts/*` documents. Schema.org alignment is per-schema mapping (opt-in via the schema's `configuration.jsonld` block); zero-config schemas still emit valid JSON-LD with OpenRegister-local terms. Read-side only — no JSON-LD ingest. See [docs/Features/json-ld.md](docs/Features/json-ld.md).

## Architecture

```mermaid
graph TD
    A[Vue 2 Frontend] -->|REST API| B[PHP Controllers]
    B --> C[ObjectService / SchemaService]
    C --> D[MagicMapper — typed columns]
    C --> E[ObjectEntityMapper — blob storage]
    D --> F[(PostgreSQL + pgvector)]
    E --> F
    C --> G[Solr — optional]
    B --> H[RBAC + Multi-tenancy]
    B --> I[Event System + Webhooks]
    C --> J[AI / LLM Provider]
```

### Data Model

| Entity | Description |
|--------|-------------|
| Register | Collection of schemas with shared configuration and access rules |
| Schema | JSON Schema definition that validates and types objects |
| Object | Data record validated against a schema, stored in a register |
| AuditTrail | Immutable change log entry for an object |
| ObjectRelation | Typed link between two objects (within or across registers) |
| File | Attachment with text extraction, chunking, and vector embeddings |

### Directory Structure

```
openregister/
├── appinfo/           # Nextcloud app manifest, routes, navigation
├── lib/               # PHP backend — controllers, services, mappers, events
│   ├── Controller/    # API and page controllers
│   ├── Service/       # Business logic (ObjectService, SchemaService, SearchService…)
│   ├── Db/            # Database entities and mappers (MagicMapper, ObjectEntityMapper)
│   └── Handlers/      # RBAC, faceting, search, multi-tenancy handlers
├── src/               # Vue 2 frontend — components, Pinia stores, views
│   ├── components/    # Reusable UI components
│   ├── store/         # Pinia stores per entity
│   └── views/         # Route-level views
├── img/               # App icons and screenshots
├── l10n/              # Translations (en, nl)
├── tests/             # Integration tests (Newman/Postman)
└── docs/              # Documentation site (openregister.conduction.nl)
```

## Requirements

| Dependency | Version |
|-----------|---------|
| Nextcloud | 28 – 33 |
| PHP | 8.1+ |
| PostgreSQL | 12+ (recommended, with pgvector and pg_trgm) |
| MySQL | 8.0+ (alternative, no vector search) |

## Installation

### From the Nextcloud App Store

1. Go to **Apps** in your Nextcloud instance
2. Search for **OpenRegister**
3. Click **Download and enable**

### From Source

```bash
cd /var/www/html/custom_apps
git clone https://github.com/ConductionNL/openregister.git
cd openregister
composer install --no-dev
npm install
npm run build
php occ app:enable openregister
```

### Try it with Docker

The repository builds a demo image: the official Nextcloud image with openregister and OpenRegister installed and enabled. The image, the compose stack and the Helm chart below are for demos and local development only. Production installs use the official Nextcloud images or the hosting party's Nextcloud chart, with OpenRegister installed from the Nextcloud App Store as an app.

```bash
export NEXTCLOUD_ADMIN_PASSWORD=<admin password> POSTGRES_PASSWORD=<db password>
docker compose -f docker/docker-compose.yml up -d --build
```

Open http://localhost:8080/apps/openregister/ and sign in as `admin` with the password you chose. The stack has no default passwords and will not start without both. The first start takes a minute or two. Set `APP_PORT` to change the port; `docker/docker-compose.yml` lists every setting. `docker compose -f docker/docker-compose.yml down -v` removes the stack and its data.

Released versions are published as `ghcr.io/conductionnl/openregister`, so leaving out `--build` uses the published image.

### Run it on Kubernetes

`charts/openregister` wraps the official [Nextcloud Helm chart](https://github.com/nextcloud/helm) and runs the same image with PostgreSQL, for demos only. It ships no passwords and refuses to install until you set both, and it deploys a fixed image digest rather than a moving tag:

```bash
helm dependency build charts/openregister
helm install openregister charts/openregister \
  --set nextcloud.nextcloud.host=openregister.example.org \
  --set nextcloud.nextcloud.password=<admin password> \
  --set nextcloud.postgresql.global.postgresql.auth.password=<db password>
```

## Development

### Start the environment

```bash
docker compose -f openregister/docker-compose.yml up -d
# Nextcloud available at http://localhost:8080 (admin/admin)
```

### Frontend development

```bash
cd openregister
npm install
npm run dev        # Watch mode
npm run build      # Production build
```

### Code quality

```bash
# Authoritative gate (same as CI) — must pass before pushing
composer check:strict   # phpcs + phpmd + phpstan + psalm + all tests

# Individual tools
composer phpcs          # Check coding standards (0 errors required)
composer cs:fix         # Auto-fix coding-standard issues
composer phpmd          # Mess detection (52 violations tracked in openspec/changes/openregister-legacy-quality-cleanup/)
composer phpstan        # Static analysis (no general baseline; only the nc34/nc35 OCP-version files)
composer phpmetrics     # HTML metrics report

# Frontend
npm run lint            # ESLint
npm run stylelint       # CSS linting
```

### Test coverage

<!-- coverage:start -->
Measured test coverage: 83.4% of statements (PHP 84.0% of 211,192 statements, JavaScript 76.1% of 16,315 statements), at commit `fd738bfa2f` on 2026-11-12. The figures come from [`coverage-summary.json`](coverage-summary.json); refresh them with `composer coverage:publish`.
<!-- coverage:end -->

## Tech Stack

| Layer | Technology |
|-------|-----------|
| Frontend | Vue 2.7, Pinia, @nextcloud/vue |
| Build | Webpack 5, @nextcloud/webpack-vue-config |
| Backend | PHP 8.1+, Nextcloud App Framework |
| Database | PostgreSQL 16 with pgvector + pg_trgm |
| Search | Magic tables (SQL), Solr (optional) |
| AI | Ollama, OpenAI, Fireworks AI, Azure OpenAI |
| UX | @conduction/nextcloud-vue |
| Quality | PHPCS, PHPMD, phpmetrics, Psalm, ESLint, Stylelint |

## Documentation

Full documentation is available at **[openregister.conduction.nl](https://openregister.conduction.nl)**

| Page | Description |
|------|-------------|
| [Installation](https://openregister.conduction.nl/docs/installation) | Complete installation and configuration guide |
| [Features](docs/Features/) | Feature documentation (objects, schemas, registers, search, AI) |
| [Developer Guide](docs/development/) | Development setup, Docker profiles, PostgreSQL search |
| [API Reference](docs/api/) | REST API endpoints and bulk operations |
| [Testing](tests/integration/README.md) | Integration test suite (Newman/Postman) |

## Standards & Compliance

- **Data standard:** JSON Schema; JSON-LD read-side output (opt-in via content negotiation); schemas imported from Schema.org and GGM, with Turtle and JSON-LD vocabulary import in progress; Schema.org alignment per-schema mapping (opt-in) — see [docs/Features/json-ld.md](docs/Features/json-ld.md)
- **API standard:** NLGov REST API Design Rules (Logius)
- **Dutch interoperability:** Common Ground principles, VNG standards
- **Accessibility:** WCAG AA (Dutch government requirement)
- **Authorization:** RBAC with organization-level multi-tenancy
- **Audit trail:** Full immutable change history on all objects
- **Localization:** English and Dutch

## Related Apps

- **[OpenCatalogi](https://github.com/ConductionNL/opencatalogi)** — Publication and catalog management (uses OpenRegister as data layer)
- **[Procest](https://github.com/ConductionNL/procest)** — Case and process management (uses OpenRegister as data layer)
- **[Pipelinq](https://github.com/ConductionNL/pipelinq)** — CRM with lead pipelines (uses OpenRegister as data layer)
- **[Software Catalogus](https://github.com/ConductionNL/softwarecatalog)** — GEMMA software catalog (uses OpenRegister as data layer)
- **[NL Design](https://github.com/ConductionNL/nldesign)** — Design token theming for government standards
- **[DocuDesk](https://github.com/ConductionNL/docudesk)** — Document generation

## License

EUPL-1.2 — see [LICENSE](LICENSE) for details.

## Authors

Built by [Conduction](https://conduction.nl) — open-source software for Dutch government and public sector organizations.
