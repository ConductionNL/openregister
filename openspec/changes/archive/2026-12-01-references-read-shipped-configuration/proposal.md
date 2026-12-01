---
kind: code
depends_on: []
---

# References read shipped configuration

## Why

Live on OR main 0afdea71 + dossiq development (live-portaliq-1, 30 Nov 2026): a case created in
organisation `dev-org` (or by a resident through portaliq in Gemeente Zuiddrecht) with the shipped
Woo case type answers 422 `lifecycle-invalid-initial`. dossiq's case schema takes its initial status
from `x-openregister-lifecycle` `initial: {from: caseType, field: initialStatus}`. The case type is
found, but `ReferenceTenantGuard` refuses it as another organisation's row: `app:enable` imported it
while the Default Organisation was active, so it carries that organisation. `initialStatus` reads as
null and the stamped status is refused. Every calculation reference to shipped configuration from a
case outside the Default Organisation reads null the same way.

Decision (FINISH-ORDER DECISIONS, 30 Nov 2026 07:41Z, option a): rows owned by the Default
Organisation are app-shipped configuration, not tenant data, and are readable by relatedObject and
lookup reference reads from any organisation, as openregister#11297 did for register slugs. The
guard stays absolute for every other organisation's rows.

## What changes

- `ReferenceTenantGuard` admits a referenced object whose organisation is the configured Default
  Organisation (`OrganisationMapperInterface::getDefaultOrganisationFromConfig()`), from any saving
  organisation and from an org-less saver.
- No configured Default Organisation, or a configuration that cannot be read (logged as a warning),
  admits nothing extra.

## Out of scope

- Reads through `ObjectService::find()/findAll()` with `_multitenancy: true` (the MagicMapper tenant
  filter), e.g. dossiq's `CaseTypeStore::findAsReader`: a separate question in COORDINATOR-QUEUE
  (live-launchpad-1, 30 Nov 08:11Z), not decided.

## Impact

- `lib/Service/Calculation/ReferenceTenantGuard.php` (rule 5); serves `ReferenceResolver`
  relatedObject and lookup reads, so calculations and lifecycle dynamic initial states.
