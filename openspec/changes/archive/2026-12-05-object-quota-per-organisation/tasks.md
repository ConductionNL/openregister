# Tasks: object-quota-per-organisation

## 1. Declaration

- [x] 1.1 `x-openregister-quota` in `Schema::ANNOTATION_VOCABULARY`, so the annotation survives `setConfiguration()` (D-1).

## 2. Service

- [x] 2.1 `ObjectQuotaService::limitFor()`, `count()` and `status()` (D-1, D-2).

## 3. Enforcement

- [x] 3.1 `ObjectQuotaListener` on `ObjectCreatingEvent`, registered in `Application`; refuses with `object-quota-exceeded`, count and limit; updates and objects without an organisation are not counted; a count that cannot be made REFUSES the create with `object-quota-unchecked` and logs an error (changed 5 Oct after live pass O10: the fail-soft rule hid a count that never worked).

## 4. Follow-ups

- [x] 4.1 Enforce the cap on bulk creates (`saveObjects`), which do not dispatch `ObjectCreatingEvent` per object. `BulkObjectQuota` counts each register, schema and organisation once and admits the batch's creates in order up to the cap; the rest are refused with `object-quota-exceeded` (a failed count: `object-quota-unchecked`). Updates are known from the safeguard screen and never counted. `BulkObjectQuotaTest`, `SaveObjectsBulkQuotaTest`.
- [x] 4.2 hermiq moves its schedule quota onto the annotation and `status()` (hermiq lane, after this lands).
      Done in hermiq development (seen 5 Dec 2026, or-x4): hermiq register v0.86.2 declares `x-openregister-quota: {perOrganisation: 100}` on the Schedule schema, so OpenRegister refuses a schedule create past the cap, and `OCA\Hermiq\Service\ScheduleQuota::status()` reads `limitFor()` and `count()` from `ObjectQuotaServiceInterface` for the quota card (`ScheduleQuotaTest`). Live on Nextcloud 34 + PostgreSQL 16 with OpenRegister main: the server container resolves `ObjectQuotaServiceInterface` (the id hermiq asks for) to `ObjectQuotaService`, and `limitFor()` reads 100 from that annotation.

## 5. Tests

- [x] 5.1 `ObjectQuotaListenerTest` through the real listener and service: refused at the cap, allowed below, the count query is unrestricted and scoped to register, schema and organisation, no count without a quota, invalid limits are no quota, no organisation and updates are not counted, a failing count refuses with `object-quota-unchecked`, `status()` with and without a cap, the annotation survives the schema allow-list, the listener is registered.
- [x] 5.2 `openspec validate object-quota-per-organisation --strict`.
- [x] 5.3 Live pass O10 (5 Oct): the count went through `MagicMapper::searchObjects()`, whose one-register-one-schema path turns the integer count into `[]`, so every count failed and every create was allowed. The count now runs through `MagicMapper::countObjectsOrFail()` (the same count as `countObjectsInRegisterSchemaTable()`, but a failed or non-numeric count throws instead of answering 0); `ObjectQuotaThroughMagicMapperTest` runs the REAL MagicMapper, quota service and listener (only the SQL layer is a double that answers a count with an integer): the create past the cap is refused, below it allowed, a failing count refuses.
