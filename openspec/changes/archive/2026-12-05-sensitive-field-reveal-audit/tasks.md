# Tasks: sensitive-field-reveal-audit

## 1. Declaration and collection

- [x] 1.1 `audit: true` in the property authorization validator with the no-read-rule refusal.
- [x] 1.2a The reveal COLLECTOR, and its collection point in
      `PropertyRbacHandler::filterReadableProperties()` — recorded where the
      value survives the filter, not where the check runs (D-1), so a stripped
      property writes nothing. Deduplicated on (user, object, property,
      request): a list of forty reveals forty times, and that count is the
      finding. `recordProcess()` carries D-3's one-entry-per-run.
- [x] 1.2b The FLUSH: `RevealFlusher` hands what the collector took to
      `AuditTrailMapper::insertAuditTrails()`, called once per request by
      `RevealAuditMiddleware` on `afterController` **and on
      `afterException`** — a request that threw halfway has still shown the
      rows it rendered, and recording only the happy path would make a failed
      request the way to read a BSN untraceably.
      The earlier caution about this "touching the chain" was conservative: the
      mapper inserts and seals each chunk itself, so the flush adds no second
      implementation of the hashing. A failed write is logged and swallowed,
      because the reads have already happened and a recording problem must not
      become an availability one.
      Chain integrity is proven against a FIXTURE chain
      (`RevealChainIntegrityTest`, 10 cases including edit, deletion and
      reorder tamper), not by seeding the live trail: rows written to an
      append-only chain to prove a test cannot be removed afterwards without
      breaking everything after them. What the live instance can answer was
      asked read-only — 2000 consecutive real rows link with zero breaks, and
      its first sealed row carries the v2 genesis.

## 2. Reading

- [x] 2.1 `reveal` kind filter on the audit leaf; the processing-activity log
      reads the rows as read events. The read-event half: `ReadEventVisibility`
      treats the reveal action (`property.revealed`) as a read of personal data,
      so a reveal row is gated to the read-event groups and the
      processing-activity log reads it as a read. The filter half: the audit
      trail sidebar's action filter offers "Reveal" (`property.revealed`), which
      the list endpoint already matches exactly, and the action column shows a
      reveal with the read badge and icon.

## 3. Tests

- [x] 3.1 `tests/e2e/ci/reveal-audit.spec.ts`: a schema whose `bsn` one group may
      read with `audit: true`; a colleague outside the group reads the person without
      the field and leaves no reveal; a handler in the group reads it and the trail holds
      one `property.revealed` row naming the handler and `bsn`; the audit page's Actions
      filter "Reveal" lists it. Green on Nextcloud 34 + PostgreSQL 16 (5 Dec, 1 passed).
      The run also found that the audit list's `object` filter compared a UUID with the
      integer `object` column (a 500 on PostgreSQL); it now reads `object_uuid` for a
      UUID (`AuditTrailObjectFilterTest`).
- [x] 3.2 Unit tests for the validator, the batch, the stripped case and the process entry.
