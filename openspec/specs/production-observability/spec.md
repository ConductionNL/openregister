---
status: implemented
---

# Production Observability

## Purpose

Provide production-grade observability for OpenRegister deployments through Prometheus metrics, structured logging, health/readiness endpoints, and audit-compliant monitoring. This capability enables operations teams to monitor application health, track SLA compliance, detect anomalies in real-time, and satisfy BIO (Baseline Informatiebeveiliging Overheid) audit logging requirements for Dutch government deployments.

## Requirements

### Requirement: Prometheus Metrics Endpoint
The system SHALL expose a dedicated metrics endpoint that returns all application metrics in Prometheus text exposition format (version 0.0.4). The endpoint MUST be served at `GET /index.php/apps/openregister/api/metrics` and MUST return the `Content-Type: text/plain; version=0.0.4; charset=utf-8` header. The `MetricsController` (`lib/Controller/MetricsController.php`) already implements this endpoint with basic gauge metrics; this requirement extends it with counters, histograms, and richer labels.

#### Scenario: Prometheus scrapes metrics endpoint
@e2e exclude an HTTP contract (200 text/plain; version=0.0.4 exposition on GET /api/metrics) with no screen of its own; asserted by Newman
- **GIVEN** Prometheus is configured to scrape `/index.php/apps/openregister/api/metrics` every 15 seconds
- **WHEN** Prometheus sends a GET request to the metrics endpoint
- **THEN** the response MUST return HTTP 200 with `Content-Type: text/plain; version=0.0.4; charset=utf-8`
- **AND** the response body MUST contain valid Prometheus exposition format with `# HELP`, `# TYPE`, and metric lines

#### Scenario: Metrics endpoint requires admin authentication by default
@e2e exclude an HTTP contract (403 for a non-admin on GET /api/metrics) with no screen of its own; asserted by Newman
- **GIVEN** a non-admin user requests the metrics endpoint
- **WHEN** the request is processed by the Nextcloud controller framework
- **THEN** the response MUST return HTTP 401 or HTTP 403
- **AND** no metric data SHALL be exposed to unauthorized users

#### Scenario: Metrics endpoint supports token-based authentication for scrapers
@e2e exclude an HTTP contract (bearer-token scraper access to GET /api/metrics) with no screen of its own; asserted by Newman
- **GIVEN** an admin has configured a metrics API token in app settings (`metrics_api_token`)
- **WHEN** a request includes the header `Authorization: Bearer <token>`
- **THEN** the metrics endpoint MUST return metrics without requiring a Nextcloud session
- **AND** requests with invalid tokens MUST receive HTTP 403

#### Scenario: IP-restricted unauthenticated access
@e2e exclude a security property (IP-range unauthenticated access to GET /api/metrics) not observable in a page; asserted by Newman
- **GIVEN** an admin has configured `metrics_allowed_ips` to `10.0.0.0/8,172.16.0.0/12`
- **WHEN** a request from IP `10.0.1.50` reaches the metrics endpoint without authentication
- **THEN** the endpoint MUST return metrics (using `@PublicPage` annotation)
- **AND** requests from IP `203.0.113.5` without authentication MUST receive HTTP 403

### Requirement: Standard Application Metrics
Every OpenRegister deployment MUST expose a baseline set of metrics that are consistent across all Conduction apps (`opencatalogi`, `pipelinq`, `procest`). These metrics use the `openregister_` prefix and follow the naming conventions defined in the shared Prometheus metrics spec pattern.

#### Scenario: Application info gauge
@e2e exclude an HTTP contract (Prometheus exposition of the openregister_info gauge on GET /api/metrics) with no screen of its own; asserted by Newman
- **GIVEN** OpenRegister version 1.5.0 is running on PHP 8.2.15 with Nextcloud 29.0.1
- **WHEN** the metrics endpoint is scraped
- **THEN** the response MUST include:
  - `openregister_info{version="1.5.0",php_version="8.2.15",nextcloud_version="29.0.1"} 1`

#### Scenario: Application health gauge reflects degraded state
@e2e exclude an HTTP contract (Prometheus exposition of openregister_up 0 when degraded on GET /api/metrics) with no screen of its own; asserted by Newman
- **GIVEN** the search backend (Solr/Elasticsearch) is unreachable but the database is healthy
- **WHEN** the metrics endpoint is scraped
- **THEN** `openregister_up` MUST be `0` (not `1`)
- **AND** the health check detail MUST be queryable via the `/api/health` endpoint

#### Scenario: HTTP request counter with labels
@e2e exclude an HTTP contract (Prometheus exposition of the HTTP request counter labels on GET /api/metrics) with no screen of its own; asserted by Newman
- **GIVEN** 50 GET requests to `/api/objects` returned HTTP 200 and 3 POST requests returned HTTP 422
- **WHEN** the metrics endpoint is scraped
- **THEN** the response MUST include:
  - `openregister_requests_total{method="GET",endpoint="/api/objects",status="200"} 50`
  - `openregister_requests_total{method="POST",endpoint="/api/objects",status="422"} 3`

#### Scenario: Request duration histogram with standard buckets
@e2e exclude an HTTP contract (Prometheus exposition of the request duration histogram buckets on GET /api/metrics) with no screen of its own; asserted by Newman
- **GIVEN** API requests have been processed with varying latencies
- **WHEN** the metrics endpoint is scraped
- **THEN** the response MUST include histogram buckets at: 0.01, 0.05, 0.1, 0.25, 0.5, 1.0, 2.5, 5.0, 10.0 seconds
- **AND** each bucket MUST carry `method` and `endpoint` labels
  - e.g., `openregister_request_duration_seconds_bucket{method="GET",endpoint="/api/objects",le="0.1"} 42`

#### Scenario: Error counter by type
@e2e exclude an HTTP contract (Prometheus exposition of the error counter by type on GET /api/metrics) with no screen of its own; asserted by Newman
- **GIVEN** 2 database errors and 5 validation errors have occurred
- **WHEN** the metrics endpoint is scraped
- **THEN** `openregister_errors_total{type="database"} 2` and `openregister_errors_total{type="validation"} 5`

### Requirement: Register, Schema, and Object Count Metrics
The system MUST expose gauge metrics for the total number of registers, schemas, and objects. Object counts MUST be labeled by register and schema to enable per-domain monitoring. The existing `MetricsController.getObjectCountsByRegisterAndSchema()` provides the foundation for this; the requirement formalizes the metric names and label structure.

#### Scenario: Register and schema totals
@e2e exclude an HTTP contract (Prometheus exposition of register and schema totals on GET /api/metrics) with no screen of its own; asserted by Newman
- **GIVEN** the deployment contains 3 registers and 12 schemas
- **WHEN** the metrics endpoint is scraped
- **THEN** `openregister_registers_total 3` and `openregister_schemas_total 12`

#### Scenario: Object counts by register and schema
@e2e exclude an HTTP contract (Prometheus exposition of object counts by register and schema on GET /api/metrics) with no screen of its own; asserted by Newman
- **GIVEN** register "zaken" contains 500 "meldingen" and 200 "vergunningen" objects
- **WHEN** the metrics endpoint is scraped
- **THEN** the response MUST include:
  - `openregister_objects_total{register="zaken",schema="meldingen"} 500`
  - `openregister_objects_total{register="zaken",schema="vergunningen"} 200`

#### Scenario: Object counts update after CRUD operations
@e2e exclude an HTTP contract (Prometheus exposition of object counts after CRUD on GET /api/metrics) with no screen of its own; asserted by Newman
- **GIVEN** `openregister_objects_total{register="zaken",schema="meldingen"}` is 500
- **WHEN** 10 objects are created, 2 are deleted, and the metrics endpoint is scraped
- **THEN** the gauge MUST report 508

### Requirement: CRUD Operation Counters
The system MUST maintain monotonic counters for create, update, and delete operations on objects. These counters SHALL be labeled with `register` and `schema` to enable per-domain throughput analysis. Counters MUST persist across PHP request boundaries using the `openregister_metrics` database table (already used by `MetricsService`).

**Recording (implemented 2026-07-14, `revive-or-dead-capabilities` / openregister#393):**
`ObjectMetricsListener` writes a metric row per object create/update/delete, listening on the
`ObjectCreatedEvent` / `ObjectUpdatedEvent` / `ObjectDeletedEvent` that `MagicMapper` — the
canonical write path every Conduction app inherits — already dispatches. Until then
`MetricsService::recordMetric()` had **zero callers anywhere in `lib/`**: the
`openregister_metrics` table was created by a migration and never written to, so this
requirement had no implementation path at all despite being marked done.

**Exposition — STILL A GAP.** The scrape-side scenarios below (`openregister_objects_*_total`
in the Prometheus exposition) are **not yet implemented**: the `/api/metrics` endpoint is served
by `AppHost\Controller\GenericMetrics`, which does not read `openregister_metrics`. The rows now
exist; projecting them into the Prometheus exposition format is tracked as a follow-up on
openregister#393. Do not read the scenarios below as satisfied.

#### Scenario: Object creation writes a metric row
@e2e exclude a background event listener (ObjectMetricsListener writes an openregister_metrics row on create) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object is created in schema "meldingen" of register "zaken"
- **WHEN** the write completes
- **THEN** a row MUST be inserted into `openregister_metrics` with `metric_type = 'object_created'`
- **AND** `entity_type = 'object'` and `entity_id` = the object's uuid
- **AND** the `metadata` MUST carry `register` and `schema`, from which the `{register=…,schema=…}` labels are derived
- **AND** `user_id` MUST record the acting user when there is a session

#### Scenario: Object update and delete write metric rows
@e2e exclude a background event listener (ObjectMetricsListener writes object_updated/object_deleted rows) with no screen of its own; asserted by PHPUnit
- **WHEN** an object is updated, **THEN** a row with `metric_type = 'object_updated'` MUST be written
- **WHEN** an object is deleted, **THEN** a row with `metric_type = 'object_deleted'` MUST be written

#### Scenario: Metrics recording never breaks the write it observes
@e2e exclude a server-side rule (a failed metrics insert is logged and swallowed) that needs a forced database failure the e2e rig cannot arrange; asserted by PHPUnit
- **GIVEN** the metrics insert fails (e.g. the database is unavailable)
- **WHEN** an object is created
- **THEN** the failure MUST be logged and swallowed
- **AND** the object create/update/delete that triggered it MUST still succeed

#### Scenario: Object creation counter increments
@e2e exclude an HTTP contract (Prometheus exposition of openregister_objects_created_total on GET /api/metrics) with no screen of its own; asserted by Newman
- **GIVEN** 10 objects have been created in schema "meldingen" of register "zaken"
- **WHEN** the metrics endpoint is scraped
- **THEN** `openregister_objects_created_total{register="zaken",schema="meldingen"} 10`

#### Scenario: Object update and delete counters
@e2e exclude an HTTP contract (Prometheus exposition of openregister_objects_updated_total and _deleted_total on GET /api/metrics) with no screen of its own; asserted by Newman
- **GIVEN** 5 objects were updated and 2 deleted in schema "meldingen"
- **WHEN** the metrics endpoint is scraped
- **THEN** `openregister_objects_updated_total{register="zaken",schema="meldingen"} 5`
- **AND** `openregister_objects_deleted_total{register="zaken",schema="meldingen"} 2`

#### Scenario: Counter survives PHP process restarts
@e2e exclude a timing property (counters survive an Apache restart) not observable in a page; asserted by PHPUnit
- **GIVEN** the counter was at 100 before Apache was restarted
- **WHEN** Apache restarts and the metrics endpoint is scraped
- **THEN** the counter MUST still report at least 100 (counters stored in database, not APCu)

### Requirement: Search Performance Metrics
The system MUST expose metrics for search operations across all three search modes: keyword, semantic, and hybrid. The existing `MetricsService.getSearchLatencyStats()` already tracks per-type latency in the `openregister_metrics` table; this requirement extends it to Prometheus exposition format with histogram buckets.

#### Scenario: Search request counter by type
@e2e exclude an HTTP contract (Prometheus exposition of openregister_search_requests_total by type on GET /api/metrics) with no screen of its own; asserted by Newman
- **GIVEN** 100 keyword searches, 30 semantic searches, and 20 hybrid searches have been performed
- **WHEN** the metrics endpoint is scraped
- **THEN** the response MUST include:
  - `openregister_search_requests_total{type="keyword"} 100`
  - `openregister_search_requests_total{type="semantic"} 30`
  - `openregister_search_requests_total{type="hybrid"} 20`

#### Scenario: Search latency histogram
@e2e exclude an HTTP contract (Prometheus exposition of the openregister_search_duration_seconds histogram on GET /api/metrics) with no screen of its own; asserted by Newman
- **GIVEN** semantic searches have latencies ranging from 50ms to 2000ms
- **WHEN** the metrics endpoint is scraped
- **THEN** `openregister_search_duration_seconds` histogram MUST be present with `type` label
- **AND** bucket boundaries at 0.05, 0.1, 0.25, 0.5, 1.0, 2.5, 5.0 seconds

#### Scenario: Embedding generation metrics
@e2e exclude an HTTP contract (Prometheus exposition of openregister_embeddings_generated_total by status on GET /api/metrics) with no screen of its own; asserted by Newman
- **GIVEN** the `MetricsService` has recorded 500 successful and 12 failed embedding generations
- **WHEN** the metrics endpoint is scraped
- **THEN** `openregister_embeddings_generated_total{status="success"} 500`
- **AND** `openregister_embeddings_generated_total{status="failure"} 12`

### Requirement: Webhook Delivery Monitoring
The system MUST expose metrics for webhook delivery status, success rates, and retry counts. The `WebhookLog` entity (`lib/Db/WebhookLog.php`) and `WebhookDeliveryJob` (`lib/BackgroundJob/WebhookDeliveryJob.php`) already track delivery attempts; these MUST be surfaced as Prometheus metrics.

#### Scenario: Webhook delivery counters
@e2e exclude an HTTP contract (Prometheus exposition of openregister_webhook_deliveries_total by status on GET /api/metrics) with no screen of its own; asserted by Newman
- **GIVEN** webhook "zaak-created" has delivered 95 successful and 5 failed notifications
- **WHEN** the metrics endpoint is scraped
- **THEN** `openregister_webhook_deliveries_total{webhook="zaak-created",status="success"} 95`
- **AND** `openregister_webhook_deliveries_total{webhook="zaak-created",status="failure"} 5`

#### Scenario: Webhook retry queue depth
@e2e exclude an HTTP contract (Prometheus exposition of openregister_webhook_retry_queue_depth on GET /api/metrics) with no screen of its own; asserted by Newman
- **GIVEN** 3 webhook deliveries are pending retry via `WebhookRetryJob`
- **WHEN** the metrics endpoint is scraped
- **THEN** `openregister_webhook_retry_queue_depth 3`

#### Scenario: Webhook delivery latency
@e2e exclude an HTTP contract (Prometheus exposition of the openregister_webhook_delivery_duration_seconds histogram on GET /api/metrics) with no screen of its own; asserted by Newman
- **GIVEN** webhook deliveries have varying response times
- **WHEN** the metrics endpoint is scraped
- **THEN** `openregister_webhook_delivery_duration_seconds` histogram MUST be present
- **AND** bucket boundaries at 0.1, 0.25, 0.5, 1.0, 2.5, 5.0, 10.0, 30.0 seconds

### Requirement: Health Check Endpoint
The system MUST expose a JSON health check endpoint at `GET /index.php/apps/openregister/api/health` that reports the status of all critical subsystems. The existing `HealthController` (`lib/Controller/HealthController.php`) checks database and filesystem; this requirement extends it with search backend, webhook connectivity, and migration status checks.

#### Scenario: All checks pass
@e2e exclude an HTTP contract (200 with all checks ok on GET /api/health) with no screen of its own; asserted by Newman
- **GIVEN** the database is accessible, filesystem is writable, and the search backend is reachable
- **WHEN** `GET /api/health` is requested
- **THEN** HTTP 200 with `{"status": "ok", "version": "1.5.0", "checks": {"database": "ok", "filesystem": "ok", "search_backend": "ok", "webhooks": "ok"}}`

#### Scenario: Database failure produces error status
@e2e exclude an HTTP contract (503 with database failed on GET /api/health, needing a lost database connection) with no screen of its own; asserted by Newman
- **GIVEN** the database connection has been lost
- **WHEN** `GET /api/health` is requested
- **THEN** HTTP 503 with `{"status": "error", "checks": {"database": "failed: Connection refused"}}`

#### Scenario: Search backend unreachable produces degraded status
@e2e exclude an HTTP contract (200 degraded on GET /api/health with the search backend unreachable) with no screen of its own; asserted by Newman
- **GIVEN** the Solr/Elasticsearch backend is unreachable but the database is healthy
- **WHEN** `GET /api/health` is requested
- **THEN** HTTP 200 with `{"status": "degraded", "checks": {"database": "ok", "search_backend": "unreachable"}}`
- **AND** `openregister_up` gauge MUST be set to 0

#### Scenario: Health check is usable by container orchestrators
@e2e exclude an external system (an orchestrator liveness probe against GET /api/health) with no screen of its own
- **GIVEN** a Kubernetes or Docker deployment with liveness probes configured
- **WHEN** the orchestrator sends `GET /api/health` at regular intervals
- **THEN** HTTP 200 indicates the container is healthy; HTTP 503 triggers a restart

### Requirement: Readiness Endpoint
The system MUST expose a readiness endpoint at `GET /index.php/apps/openregister/api/ready` that indicates whether the application is fully initialized and ready to serve traffic. This is distinct from the health endpoint: readiness checks whether migrations have completed and all required services are initialized.

#### Scenario: Application not yet ready during startup
@e2e exclude an HTTP contract (503 migrations_pending on GET /api/ready during startup) with no screen of its own; asserted by Newman
- **GIVEN** the application is starting and database migrations are still running
- **WHEN** `GET /api/ready` is requested
- **THEN** HTTP 503 with `{"ready": false, "reason": "migrations_pending"}`

#### Scenario: Application becomes ready after initialization
@e2e exclude an HTTP contract (200 ready true on GET /api/ready) with no screen of its own; asserted by Newman
- **GIVEN** all migrations have completed and services are initialized
- **WHEN** `GET /api/ready` is requested
- **THEN** HTTP 200 with `{"ready": true}`

#### Scenario: Readiness used as Kubernetes readiness probe
@e2e exclude an external system (a Kubernetes readiness probe against GET /api/ready) with no screen of its own
- **GIVEN** Kubernetes is configured with `readinessProbe` pointing to `/api/ready`
- **WHEN** the pod starts and migrations are still running
- **THEN** the pod SHALL NOT receive traffic until `/api/ready` returns HTTP 200

### Requirement: Structured Logging
All log entries for API operations and errors MUST be structured with consistent fields to enable integration with log aggregation systems (ELK Stack, Loki, Graylog). The existing `LoggerInterface` usage throughout the codebase (via `Psr\Log\LoggerInterface`) provides the foundation; this requirement specifies the required context fields.

#### Scenario: Structured log for API request
@e2e exclude a server-side rule (structured context fields on the API request log entry) with no screen of its own; asserted by PHPUnit
- **GIVEN** an authenticated user sends a POST request to create an object
- **WHEN** the request is processed
- **THEN** the log entry MUST include context fields: `request_id` (unique per request), `user`, `method`, `path`, `status_code`, `duration_ms`, `register`, `schema`

#### Scenario: Structured log for error with stack trace
@e2e exclude a server-side rule (error log entry carries exception class, message and stack trace) with no screen of its own; asserted by PHPUnit
- **GIVEN** a database connection failure occurs during object creation
- **WHEN** the error is logged
- **THEN** the log entry MUST include: `level: error`, `error_type` (exception class), `error_message`, `stack_trace`, `context` (register, schema, action)

#### Scenario: Request correlation across log entries
@e2e exclude a server-side rule (one request_id shared across all log entries of a request) with no screen of its own; asserted by PHPUnit
- **GIVEN** a single API request triggers multiple internal operations (validation, save, audit, webhook)
- **WHEN** each operation logs a message
- **THEN** all log entries MUST share the same `request_id` for correlation

#### Scenario: Sensitive data exclusion from logs
@e2e exclude a security property (PII such as BSN redacted from log entries) not observable in a page; asserted by PHPUnit
- **GIVEN** an object contains BSN (Burger Service Nummer) or other PII fields
- **WHEN** the object is logged for debugging
- **THEN** PII fields MUST be redacted or excluded from the log entry
- **AND** only the object UUID, register, and schema SHALL be logged

### Requirement: BIO2 Audit Logging Compliance
The system MUST satisfy BIO (Baseline Informatiebeveiliging Overheid) audit logging requirements for Dutch government deployments. The existing `AuditTrail` entity (`lib/Db/AuditTrail.php`) and `AuditHandler` (`lib/Service/Object/AuditHandler.php`) track object-level changes; this requirement ensures completeness for BIO2 compliance.

#### Scenario: Every data mutation is audit-logged
- **GIVEN** a user creates, updates, or deletes an object
- **WHEN** the operation completes
- **THEN** an `AuditTrail` record MUST be created with: `user`, `userName`, `action`, `object`, `register`, `schema`, `changed` (diff), `ipAddress`, `session`, `created` timestamp
- @e2e exclude covered by `tests/Unit/Db/AuditTrailMapperObjectChangeEntryTest.php::testEveryMutationRowCarriesTheActorTheOriginAndTheObject` (phpunit); a create, an update and a delete each write a row with user, user name, action, object, register, schema, diff, IP address, request and moment; the session column is written but holds a digest only when PHP has a session, which a unit test does not

#### Scenario: Audit trail is immutable
@e2e exclude an HTTP contract (403 on modifying an audit trail entry via the API; the UI offers no edit) with no screen of its own; asserted by Newman
- **GIVEN** an audit trail entry exists for a previous operation
- **WHEN** any user (including admin) attempts to modify the entry via API
- **THEN** the modification MUST be rejected with HTTP 403
- **AND** audit trail entries SHALL only be deletable through the explicit `LogService.deleteLog()` method with admin authorization

#### Scenario: Audit trail export for compliance review
- **GIVEN** a compliance officer needs to review all operations on register "zaken" for the past quarter
- **WHEN** the officer requests an export via `LogService.exportLogs()` with date and register filters
- **THEN** the system MUST return a complete export in CSV, JSON, or XML format containing all required BIO2 fields
- @e2e exclude covered by tests/Unit/Service/LogServiceAccessGoldenTest.php::testExportLogsQueriesWithFiltersAndSearch (phpunit; exportLogs reads every matching row, unbounded and newest first, under the given filters), tests/Unit/Service/LogServiceAccessGoldenTest.php::testExportRowsRendersEveryFormatExactly (phpunit; csv, json, xml and txt) and tests/Unit/Service/LogServiceAccessGoldenTest.php::testExportMasksChangesOfAnUnreadableSchema (phpunit; the exported row carries id, uuid, action, object, register, schema, user, userName, created, size, hash, previousHash, changes)

#### Scenario: Audit log retention policy
@e2e exclude a background job (MetricsService.cleanOldMetrics leaves audit trail rows untouched) with no screen of its own; asserted by PHPUnit
- **GIVEN** `MetricsService.cleanOldMetrics()` implements a 90-day default retention
- **WHEN** the retention cleanup runs
- **THEN** operational metrics older than the retention period MUST be deleted
- **AND** audit trail entries MUST NOT be deleted by the metrics cleanup (separate retention per BIO requirements)

### Requirement: Database Connection Monitoring
The system MUST expose metrics about database connection health, query performance, and connection pool utilization. Since OpenRegister relies on Nextcloud's `IDBConnection` abstraction, these metrics SHALL be derived from query timing within the application layer.

#### Scenario: Database query duration tracking
@e2e exclude an HTTP contract (Prometheus exposition of the openregister_db_query_duration_seconds histogram on GET /api/metrics) with no screen of its own; asserted by Newman
- **GIVEN** the system executes database queries for object retrieval
- **WHEN** the metrics endpoint is scraped
- **THEN** `openregister_db_query_duration_seconds` histogram MUST be present with `operation` label (select, insert, update, delete)

#### Scenario: Database connection health
@e2e exclude an HTTP contract (Prometheus exposition of openregister_db_connection_healthy 0 on a slow or failed check, needing a database failure on GET /api/metrics) with no screen of its own; asserted by Newman
- **GIVEN** the `HealthController.checkDatabase()` runs a simple query to verify connectivity
- **WHEN** the query takes longer than 5 seconds or fails
- **THEN** `openregister_db_connection_healthy` gauge MUST be set to 0
- **AND** the health endpoint MUST report database status as "degraded" or "failed"

#### Scenario: Slow query detection
@e2e exclude an HTTP contract (Prometheus exposition of openregister_db_slow_queries_total and the WARNING log on a slow query on GET /api/metrics) with no screen of its own; asserted by Newman
- **GIVEN** a database query exceeds the configured slow query threshold (default: 1 second)
- **WHEN** the query completes
- **THEN** `openregister_db_slow_queries_total` counter MUST increment
- **AND** the query details MUST be logged at WARNING level with `duration_ms`, `query_type`, and `table`

### Requirement: Alerting Threshold Configuration
The system MUST support configurable alerting thresholds that can be used by external monitoring systems (Prometheus Alertmanager, Grafana). The thresholds SHALL be exposed as Prometheus recording rules or as metadata alongside the metrics endpoint.

#### Scenario: Error rate threshold
@e2e exclude a background evaluation (5xx rate over 5 minutes raises a Nextcloud notification and openregister_error_rate_exceeded) the e2e rig cannot drive
- **GIVEN** the admin has configured an error rate threshold of 5% over 5 minutes
- **WHEN** the error rate exceeds 5% (e.g., 6 out of 100 requests return 5xx)
- **THEN** a Nextcloud notification MUST be sent to admin users
- **AND** the condition MUST be queryable as `openregister_error_rate_exceeded 1`

#### Scenario: Response time threshold
@e2e exclude a background evaluation (p95 response time over 3 seconds raises a Nextcloud notification) the e2e rig cannot drive
- **GIVEN** the admin has configured a p95 response time threshold of 3 seconds
- **WHEN** the 95th percentile response time exceeds 3 seconds over the last 5 minutes
- **THEN** a Nextcloud notification MUST be sent to admin users

#### Scenario: Storage growth threshold
@e2e exclude a background evaluation (daily vector growth over 1GB logs a WARNING and sets openregister_storage_growth_exceeded) with no screen of its own; asserted by PHPUnit
- **GIVEN** the admin has configured a daily storage growth alert at 1GB
- **WHEN** the `MetricsService.getStorageGrowth()` detects that daily vector additions exceed the threshold
- **THEN** the system MUST log a WARNING and expose `openregister_storage_growth_exceeded 1`

### Requirement: Metrics Storage Strategy
Since PHP is a request-scoped runtime without persistent in-memory state, the system MUST use a durable storage mechanism for counters and histograms. The `openregister_metrics` database table (used by `MetricsService.recordMetric()`) SHALL serve as the primary storage, with optional APCu caching for high-frequency counter increments.

#### Scenario: Counter persistence across requests
@e2e exclude a timing property (counter query under 500ms over millions of openregister_metrics rows) not observable in a page; asserted by PHPUnit
- **GIVEN** a counter has been incremented 1000 times across multiple PHP requests
- **WHEN** the metrics endpoint formats the counter value
- **THEN** it MUST query the `openregister_metrics` table to produce an accurate count
- **AND** the query MUST complete within 500ms even with millions of rows (using indexed `metric_type` + `created_at`)

#### Scenario: APCu cache for high-frequency metrics
@e2e exclude a background job (APCu counter increments flushed to the database every 60 seconds) with no screen of its own
- **GIVEN** the deployment handles 100+ requests per second
- **WHEN** each request increments `openregister_requests_total`
- **THEN** the increment SHOULD use APCu atomic increment (`apcu_inc`) for performance
- **AND** a periodic flush job MUST persist APCu counters to the database every 60 seconds

#### Scenario: Metrics retention cleanup
@e2e exclude a background job (LogCleanUpTask deletes openregister_metrics rows past retention) with no screen of its own; asserted by PHPUnit
- **GIVEN** the `openregister_metrics` table has grown beyond the configured retention period (default: 90 days)
- **WHEN** `MetricsService.cleanOldMetrics()` runs via the `LogCleanUpTask` cron
- **THEN** rows older than the retention period MUST be deleted
- **AND** the deletion count MUST be logged at INFO level

### Requirement: Performance Baseline Metrics
The system MUST expose metrics from the `PerformanceOptimizationHandler` to track internal optimization effectiveness. These metrics enable capacity planning and regression detection.

#### Scenario: Cache hit ratio
@e2e exclude an HTTP contract (Prometheus exposition of openregister_cache_hits_total and _misses_total on GET /api/metrics) with no screen of its own; asserted by Newman
- **GIVEN** the `CacheHandler` serves cached objects for repeated lookups
- **WHEN** the metrics endpoint is scraped
- **THEN** `openregister_cache_hits_total` and `openregister_cache_misses_total` counters MUST be present
- **AND** the hit ratio SHOULD be calculable as `hits / (hits + misses)`

#### Scenario: Import job progress tracking
@e2e exclude an HTTP contract (Prometheus exposition of per-job import progress and duration on GET /api/metrics) with no screen of its own; asserted by Newman
- **GIVEN** a bulk import job is processing 10,000 objects via `ObjectTextExtractionJob` or data import
- **WHEN** the metrics endpoint is scraped during the import
- **THEN** `openregister_import_objects_processed_total{job_id="abc123"}` MUST reflect the current progress
- **AND** `openregister_import_duration_seconds{job_id="abc123"}` MUST track elapsed time

### Requirement: Nextcloud Dashboard Integration
The system SHALL register an `OCP\Dashboard\IWidget` that displays key OpenRegister metrics on the Nextcloud dashboard home screen. The existing `DashboardService` (`lib/Service/DashboardService.php`) provides register/schema aggregation; this requirement extends it with real-time operational widgets.

#### Scenario: Dashboard widget shows key metrics
- **GIVEN** an admin user views the Nextcloud dashboard
- **WHEN** the OpenRegister widget is enabled
- **THEN** the widget MUST display: total objects, total registers, total schemas, recent error count, and average response time
- @e2e exclude {a Nextcloud dashboard widget's items; asserted by phpunit:Dashboard\OperationsDashboardWidgetTest::testAnAdministratorSeesObjectsRegistersSchemasErrorsAndResponseTime (an administrator's widget lists objects, registers, schemas, recent server errors and average response time)}

#### Scenario: Dashboard widget links to detailed metrics
- **GIVEN** the admin sees a high error count on the dashboard widget
- **WHEN** the admin clicks the error count
- **THEN** the system MUST navigate to the OpenRegister admin panel with the monitoring tab active (`/settings/admin/openregister#monitoring`)

#### Scenario: The monitoring tab shows health, the last request window and how metrics are reached
- **GIVEN** an admin opens the Monitoring tab of the OpenRegister admin page (board `openregister/OrAdminMonitoring`)
- **WHEN** the tab loads
- **THEN** it MUST show the `/api/health` checks with their outcome, also when health answers 503
- **AND** it MUST show the last judged request window (requests, server errors, average response time) with each alert threshold and whether the window crossed it, or say that nothing was measured yet
- **AND** it MUST show the object, register and schema totals
- **AND** it MUST show the metrics endpoint address, whether a metrics token is set and how many address ranges are allowed, never the token itself
- **AND** the figures MUST come from an admin-only endpoint (`GET /api/monitoring`); a non-admin is refused

Dropped (Ruben, 10 Dec 2026): the scenario that added OpenRegister's health to serverinfo's OCS response. serverinfo's `ApiController::info()` returns a fixed array and dispatches no event an app can extend, so outside monitors read `/api/health`, `/api/ready` and `/api/metrics` directly.

### Requirement: Per-Entity Statistics and Endpoint Delivery-Log API

The system MUST expose per-entity statistics read endpoints and a
custom-endpoint delivery-log API for operational observability.

`RegistersController::stats` (`GET /api/registers/{id}/stats`) and
`SchemasController::stats` (`GET /api/schemas/{id}/stats`) MUST return an
aggregate statistics envelope for the entity, including object counts (total,
invalid, deleted, locked, and storage size) and audit-log statistics, scoped
to the entity. An unknown id MUST return `404` with an `{error}` body.

`EndpointsController` MUST expose the delivery-log API:

- `logs` (`GET /api/endpoints/{id}/logs`) — the delivery/call log entries for a
  single endpoint;
- `logStats` (`GET /api/endpoints/{id}/logs/stats`) — aggregate statistics over
  that endpoint's delivery log; and
- `allLogs` (`GET /api/endpoints/logs`) — the delivery log across all
  endpoints.

The statistics and log endpoints MUST respect the same RBAC + multi-tenancy
filters as the underlying mappers so they cannot enumerate counts or log
entries across tenants.

#### Scenario: Register statistics envelope
@e2e exclude an HTTP contract (GET /api/registers/{id}/stats envelope and 404; the register page reads its dashboard entry, not this endpoint) with no screen of its own; asserted by Newman
- **GIVEN** a register with a known id containing objects across its schemas
- **WHEN** `GET /api/registers/{id}/stats` is called
- **THEN** the response MUST include object counts (total, invalid, deleted, locked, size) and audit-log statistics scoped to the register
- **AND** an unknown id MUST return HTTP 404 with an `{error}` body

#### Scenario: Schema statistics envelope
- **GIVEN** a schema with a known id
- **WHEN** `GET /api/schemas/{id}/stats` is called
- **THEN** the response MUST include object counts and audit-log statistics scoped to the schema
- @e2e exclude covered by tests/Unit/Controller/SchemasControllerTest.php::testStatsReturnsSchemaStatistics (phpunit; object counts plus log totals read with an AuditStatisticsScope on the schema id)

#### Scenario: Endpoint delivery logs
@e2e exclude no screen exists yet for endpoint delivery logs (GET /api/endpoints/{id}/logs, /logs/stats and /api/endpoints/logs); asserted by Newman
- **GIVEN** a custom endpoint with delivery-log entries
- **WHEN** `GET /api/endpoints/{id}/logs` is called
- **THEN** the response MUST return that endpoint's delivery-log entries
- **AND** `GET /api/endpoints/logs` MUST return entries across all endpoints
- **AND** `GET /api/endpoints/{id}/logs/stats` MUST return aggregate statistics over the endpoint's log

### Requirement: Aggregate Settings Administration API
The system SHALL expose an admin-gated REST surface for reading and writing the
aggregate OpenRegister settings document, its publishing options, and the
object-management dials. `SettingsController` provides `GET /api/settings` (read all),
`POST /api/settings` (update all), a `load` alias that re-reads settings, and
`updatePublishingOptions`; `ConfigurationSettingsController` provides
`getObjectSettings`/`updateObjectSettings`/`patchObjectSettings`. All endpoints delegate
to `SettingsService` and return service errors as HTTP 500 with an `error` field.

#### Scenario: Read aggregate settings
@e2e exclude an HTTP contract (GET /api/settings returns SettingsService::getSettings()) with no screen of its own; asserted by Newman
- **GIVEN** an admin requests `GET /api/settings`
- **WHEN** `SettingsController::index` runs
- **THEN** it MUST return the full settings document from `SettingsService::getSettings()`

#### Scenario: Update aggregate settings
@e2e exclude an HTTP contract (POST /api/settings passes params to SettingsService::updateSettings()) with no screen of its own; asserted by Newman
- **GIVEN** an admin posts a settings payload to `POST /api/settings`
- **WHEN** `SettingsController::update` runs
- **THEN** it MUST pass the request params to `SettingsService::updateSettings()` and return the result

#### Scenario: Object-management settings round-trip
@e2e exclude an HTTP contract (object settings success/error envelope and provider reduced to its id) with no screen of its own; asserted by Newman
- **GIVEN** an admin reads object settings then writes them back
- **WHEN** `getObjectSettings` then `updateObjectSettings` run
- **THEN** each MUST return `{success: true, data: ...}` on success and `{success: false, error: ...}` with HTTP 500 on failure
- **AND** a `provider` object payload MUST be reduced to its `id` before being persisted

### Requirement: Settings Dashboard Statistics Endpoint
The system SHALL expose a statistics endpoint for the settings dashboard that reports
warning counts for objects/logs needing attention plus totals for objects, audit trails,
and search trails. `SettingsController::stats` delegates to `SettingsService::getStats()`
and `getStatistics` is an alias of `stats`. Service failures MUST surface as HTTP 422.

#### Scenario: Retrieve dashboard statistics
- **GIVEN** an admin requests the settings statistics
- **WHEN** `SettingsController::stats` runs
- **THEN** it MUST return the aggregated statistics from `SettingsService::getStats()`
- **AND** a service exception MUST produce HTTP 422 with an `error` field
- @e2e exclude an HTTP route with no screen of its own; asserted by phpunit:Controller\SettingsControllerTest::testStatisticsReturnsValidStructure (the answer is SettingsService::getStats()), Controller\SettingsControllerTest::testStatsReturns422StatusOnException (422 on a service exception) and Controller\SettingsControllerTest::testStatsHandlesServiceExceptions (with an `error` field)

#### Scenario: getStatistics aliases stats
@e2e exclude a PHP alias (SettingsController::getStatistics returns exactly stats) with no screen of its own; asserted by PHPUnit
- **WHEN** `SettingsController::getStatistics` is invoked
- **THEN** it MUST return exactly what `stats` returns

### Requirement: Database Capability Introspection Endpoint
The system SHALL expose an endpoint that introspects the active database platform,
version, and native vector-search capability, caching the result in app config and
allowing a forced refresh. `SettingsController::getDatabaseInfo` detects MySQL/MariaDB,
PostgreSQL (including installed extensions and `pgvector` presence), and SQLite, and
records a `vectorSupport` flag and a performance note. `refreshDatabaseInfo` clears the
cache and re-queries.

#### Scenario: Cached database info returned without refresh
@e2e exclude an HTTP contract (cached database info with fromCache true; the flag is not shown on the LLM configuration card) with no screen of its own; asserted by Newman
- **GIVEN** database info was previously cached in app config
- **WHEN** `getDatabaseInfo` is called without `?refresh=true`
- **THEN** it MUST return the cached payload with `fromCache: true`

#### Scenario: PostgreSQL with pgvector reports vector support
@e2e exclude an environment property (PostgreSQL with pgvector installed) the e2e rig cannot arrange; asserted by PHPUnit
- **GIVEN** the active database is PostgreSQL with the `vector` extension installed
- **WHEN** `getDatabaseInfo` runs with refresh
- **THEN** the response MUST report `type: "PostgreSQL"`, `vectorSupport: true`, and list installed extensions

#### Scenario: Forced refresh re-queries the database
@e2e exclude an HTTP contract (refreshDatabaseInfo deletes the databaseInfo app-config key and answers fromCache false) with no screen of its own; asserted by Newman
- **WHEN** `refreshDatabaseInfo` is called
- **THEN** it MUST delete the `databaseInfo` app-config key and return freshly queried info with `fromCache: false`

### Requirement: Application Version Reporting Endpoint
The system SHALL expose an endpoint returning OpenRegister version information.
`SettingsController::getVersionInfo` delegates to `SettingsService::getVersionInfoOnly()`
and returns HTTP 500 with an `error` field on failure.

#### Scenario: Retrieve version info
- **WHEN** `getVersionInfo` is called
- **THEN** it MUST return the version payload from `SettingsService::getVersionInfoOnly()`
- @e2e exclude an HTTP route with no screen of its own; asserted by phpunit:Controller\SettingsControllerGapTest::testGetVersionInfo (200 with exactly the SettingsService::getVersionInfoOnly() payload)

### Requirement: Connection Keep-Alive Heartbeat Endpoint
The system SHALL expose a lightweight heartbeat endpoint that keeps HTTP connections
alive during long-running operations (imports, exports, bulk operations) to prevent
gateway timeouts. `HeartbeatController::heartbeat` performs minimal processing and is
annotated `@NoAdminRequired` + `@NoCSRFRequired`.

#### Scenario: Heartbeat returns alive status
@e2e exclude an HTTP contract (200 alive with no admin role or CSRF token on GET /api/heartbeat) with no screen of its own; asserted by Newman
- **GIVEN** a long-running operation periodically calls the heartbeat endpoint
- **WHEN** `HeartbeatController::heartbeat` runs
- **THEN** it MUST return HTTP 200 with `{status: "alive", timestamp: <unix>, message: ...}`
- **AND** it MUST require no admin role and no CSRF token

### Requirement: Subsystem Administration Dials
The system SHALL expose admin-gated operational dials for cache and object validation. `CacheSettingsController` provides cache statistics, granular
cache clearing (`all`/`object`/`schema`/`facet`/`distributed`/`names`), names-cache
warmup, a configurable warmup interval (`0` to disable, otherwise `>= 300s`), and Nextcloud
app-store cache invalidation. `ValidationSettingsController` provides whole-corpus object
validation, mass re-save validation, and a memory-usage prediction. No endpoint clears
IP or user lockouts: the app keeps no login lockout of its own, so there is nothing to clear.

#### Scenario: Clear a specific cache type
- **GIVEN** an admin posts `{type: "facet"}` to the cache-clear endpoint
- **WHEN** `CacheSettingsController::clearCache` runs
- **THEN** it MUST delegate to `SettingsService::clearCache('facet')` and return the result
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Controller\Settings\CacheSettingsControllerTest::testClearCacheWithSpecificType

#### Scenario: Warmup interval validation
@e2e exclude an HTTP contract (422 on a warmup interval of 120; the warmup dropdown offers only 0 and 900 seconds or more) with no screen of its own; asserted by Newman
- **GIVEN** an admin posts `{interval: 120}` to set the warmup interval
- **WHEN** `setWarmupInterval` runs
- **THEN** it MUST reject with HTTP 422 because a non-zero interval below 300 seconds is invalid

#### Scenario: Mass validation re-saves objects
- **WHEN** `ValidationSettingsController::massValidateObjects` runs with `mode`/`batchSize`/`maxObjects`
- **THEN** it MUST delegate to `SettingsService::massValidateObjects()` and return per-batch save statistics
- **AND** invalid parameters MUST produce HTTP 400
- @e2e exclude an HTTP route with no screen of its own; asserted by phpunit:Controller\Settings\ValidationSettingsControllerTest::testMassValidateObjectsSuccess (the run is delegated once and its save statistics are the answer) and Controller\Settings\ValidationSettingsControllerTest::testMassValidateObjectsInvalidArgument (an invalid mode answers 400 with its error)

#### Scenario: No lockout reset endpoint exists
@e2e exclude an HTTP contract (no route answers POST /api/settings/security/unblock-ip, unblock-user or unblock) with no screen of its own; asserted by Newman
- **WHEN** an administrator posts to `/api/settings/security/unblock-ip`, `/api/settings/security/unblock-user` or `/api/settings/security/unblock`
- **THEN** no route MUST answer it, because no app-owned login lockout exists to clear

### Requirement: Integration Administration Endpoints
The system SHALL expose admin-gated endpoints for configuring external integration
credentials and connections. `N8nSettingsController` provides n8n connection settings
read/write, connection testing, project initialization, and workflow listing.
`ApiTokenSettingsController` provides GitHub/GitLab API token read/write and validation
testing.

#### Scenario: Test n8n connection
@e2e exclude no screen exists yet for testing the n8n connection; asserted by PHPUnit
- **WHEN** `N8nSettingsController::testN8nConnection` runs
- **THEN** it MUST attempt a connection against the configured n8n endpoint and return the outcome

#### Scenario: Validate a stored GitHub token
- **WHEN** `ApiTokenSettingsController::testGitHubToken` runs
- **THEN** it MUST validate the configured GitHub token and report whether it is accepted
- @e2e exclude covered by tests/Unit/Controller/Settings/ApiTokenSettingsControllerSavedTokenReportTest.php::testAWorkingSavedTokenIsReportedConfigured and tests/Unit/Controller/Settings/ApiTokenSettingsControllerSavedTokenReportTest.php::testARefusedSavedTokenIsReportedAsError (phpunit; an accepted token answers 200 naming the account, a refused one 400, each reported to the connection registry)

### Requirement: Metrics aggregation helpers MUST summarize operational metrics from the metrics table

`MetricsService` MUST aggregate rows from the `openregister_metrics` table into the per-type and summary shapes consumed by operational reporting, plus the supporting numeric helpers those aggregations rely on.

#### Scenario: Embedding statistics with success rate and cost
@e2e exclude a PHP service call (MetricsService::getEmbeddingStats success rate and cost) with no screen of its own; asserted by PHPUnit

- **GIVEN** embedding-generated metrics with a `status` of `success` or otherwise
- **WHEN** `getEmbeddingStats(days)` runs
- **THEN** it MUST return `{total, successful, failed, success_rate, estimated_cost_usd, period_days}`
- **AND** `failed` MUST be `total - successful`, `success_rate` MUST come from `calculateSuccessRate()`, and `estimated_cost_usd` MUST be derived from the successful count

#### Scenario: Search latency per search type
@e2e exclude a PHP service call (MetricsService::getSearchLatencyStats per search type) with no screen of its own; asserted by PHPUnit

- **GIVEN** keyword, semantic, and hybrid search metrics within the window
- **WHEN** `getSearchLatencyStats(days)` runs
- **THEN** it MUST return `[type => {count, avg_ms, min_ms, max_ms}]` computed per search type

#### Scenario: Storage growth
@e2e exclude a PHP service call (MetricsService::getStorageGrowth per-day vector additions) with no screen of its own; asserted by PHPUnit

- **GIVEN** recorded vector/storage metrics
- **WHEN** `getStorageGrowth(days)` runs
- **THEN** it MUST return per-day vector additions plus current storage and an average derived from `calculateAverageVectorsPerDay()`

#### Scenario: Numeric helper behavior
@e2e exclude a pure data rule (calculateSuccessRate, roundAverageMs and calculateAverageVectorsPerDay rounding) with no screen of its own; asserted by PHPUnit

- **GIVEN** the supporting helpers
- **WHEN** they are called
- **THEN** `calculateSuccessRate(total, successful)` MUST return `0.0` when total is zero, otherwise `(successful / total) * 100` rounded to two decimals
- **AND** `roundAverageMs(value)` MUST coerce a numeric (possibly string) value to a float rounded to two decimals, returning `0.0` for non-numeric input
- **AND** `calculateAverageVectorsPerDay(growthData)` MUST return `0.0` for empty data, otherwise the total divided by the number of days rounded to two decimals

### Requirement: Render and read paths log at debug level per request

The system SHALL emit log statements that fire on every render or read request — batch-preload
progress in the object renderer, per-request RBAC/flow tracing in the objects controller — at
`debug` level, never `info` or higher. `info` level on these paths is reserved for genuine business events
(e.g. a bulk operation skipping an object due to a RESTRICT constraint) and explicit administrative
batch operations; routine per-request progress MUST NOT appear in production logs at the default
log level.

#### Scenario: Extended list render emits no info logs
@e2e exclude a server-side rule (extended list render logs batch-preload progress at debug only) with no screen of its own; asserted by PHPUnit

- **WHEN** a list of objects is rendered with `_extend` set
- **THEN** the batch-preload progress messages are logged at `debug` level only

#### Scenario: Object PATCH emits no per-request info tracing
@e2e exclude a server-side rule (object PATCH logs request-flow tracing at debug only) with no screen of its own; asserted by PHPUnit

- **WHEN** an object is updated via PATCH
- **THEN** the request-flow tracing messages (settings dump, save-succeeded, preparing-response)
  are logged at `debug` level only

### Requirement: Delivery log lists count their totals without reading every log

The `total` of `GET /api/webhooks/logs` and `GET /api/endpoints/logs` SHALL be
counted by the database with the same filter as the listed page (all logs, one
webhook, or the endpoints the reader may see), without reading or hydrating every
log row. The total SHALL equal the number of rows the unbounded list returns.

#### Scenario: a long delivery log
- **GIVEN** 20,000 webhook delivery logs
- **WHEN** an administrator reads `GET /api/webhooks/logs?limit=50`
- **THEN** the answer SHALL hold 50 logs and `total` 20,000
- **AND** no more than the 50 listed rows SHALL be read from the database
- @e2e exclude {rows read have no screen; covered by LogListCountsTest and the live comparison}

## Current Implementation Status
- **Implemented -- Prometheus metrics endpoint**: `MetricsController` (`lib/Controller/MetricsController.php`) exposes `/api/metrics` with `openregister_info`, `openregister_up`, `openregister_registers_total`, `openregister_schemas_total`, `openregister_objects_total` (by register/schema), and `openregister_search_requests_total` gauges. Content-Type header is correctly set to Prometheus exposition format.
- **Implemented -- health check endpoint**: `HealthController` (`lib/Controller/HealthController.php`) exposes `/api/health` with database and filesystem checks, returning `ok`/`degraded`/`error` status with HTTP 200/503.
- **Implemented -- heartbeat endpoint**: `HeartbeatController` (`lib/Controller/HeartbeatController.php`) exposes `/api/heartbeat` for connection keep-alive during long operations.
- **Implemented -- metrics recording service**: `MetricsService` (`lib/Service/MetricsService.php`) records operational metrics to `openregister_metrics` table with support for file processing, embedding generation, search latency, and storage growth tracking. Includes 90-day retention cleanup.
- **Implemented -- audit trail**: `AuditTrail` entity, `AuditTrailMapper`, `AuditHandler`, `LogService`, and `AuditTrailController` provide complete object-level audit logging with export support (CSV, JSON, XML, TXT).
- **Implemented -- webhook logging**: `WebhookLog` entity and `WebhookLogMapper` track webhook delivery attempts, success/failure, retry counts, and response data.
- **Implemented -- performance tracking**: `PerformanceOptimizationHandler` tracks extend optimization and cache preloading.
- **Not implemented -- request duration histograms**: No middleware tracks per-request duration as histogram data with Prometheus bucket boundaries.
- **Not implemented -- CRUD operation counters**: No counters for create/update/delete operations in Prometheus format (MetricsService records metrics but MetricsController does not format them as counters with register/schema labels).
- **Not implemented -- readiness endpoint**: No `/api/ready` endpoint that checks migration status.
- **Not implemented -- structured JSON logging**: Application uses Nextcloud's `LoggerInterface` but does not enforce structured context fields (request_id, register, schema) consistently.
- **Not implemented -- IP-restricted metrics access**: No IP-based access control or token authentication for the metrics endpoint.
- **Not implemented -- alerting thresholds**: No configurable threshold system with Nextcloud notifications.
- **Not implemented -- APCu counter caching**: All metrics go directly to database; no APCu fast path for high-frequency counter increments.
- **Not implemented -- Nextcloud dashboard widget**: No `IWidget` registration for the Nextcloud dashboard.

## Standards & References
- Prometheus text exposition format: https://prometheus.io/docs/instrumenting/exposition_formats/
- OpenMetrics specification: https://openmetrics.io/
- Kubernetes health check conventions: `/health` (liveness), `/ready` (readiness)
- JSON structured logging: ECS (Elastic Common Schema)
- Nextcloud logging framework: `Psr\Log\LoggerInterface` via `OCP`
- Nextcloud dashboard widgets: `OCP\Dashboard\IWidget`, `OCP\Dashboard\IAPIWidget`
- Nextcloud server monitoring: `/ocs/v2.php/apps/serverinfo/api/v1/info`
- BIO (Baseline Informatiebeveiliging Overheid): Dutch government information security baseline
- Cross-reference: `api-test-coverage` spec (test coverage for metrics endpoints)
- Cross-reference: `event-driven-architecture` spec (events that trigger metric recording)
- Cross-reference: `audit-trail-immutable` spec (immutability requirements for audit entries)
- Cross-reference: `deletion-audit-trail` spec (audit logging for delete operations)
- Shared pattern: `opencatalogi`, `pipelinq`, `procest` prometheus-metrics specs follow the same `REQ-PROM-001` through `REQ-PROM-004` structure
