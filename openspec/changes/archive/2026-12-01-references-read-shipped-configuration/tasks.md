# Tasks: references-read-shipped-configuration

- [x] 1.1 `ReferenceTenantGuard::admits()` admits a row owned by the configured Default Organisation from any saving organisation and from an org-less saver; nothing extra when none is configured or the configuration is unreadable (unit: `ReferenceTenantGuardDefaultOrganisationTest`; golden `ReferenceTenantGuardGoldenTest` unchanged)
- [x] 1.2 Live: a dossiq case of the shipped Woo case type created in another organisation gets its initial status (no 422 `lifecycle-invalid-initial`)
  Verified live 1 Dec 2026 (Nextcloud 34.0.6 + PostgreSQL 16, OpenRegister main c33b0ee6, dossiq development with
  woo-verzoek 1.2.1 installed under the Default Organisation): dossiq employee `orgtester` with new active organisation
  Gemeente Proefdorp POSTs a case of case type woo-verzoek → 201; the case carries Proefdorp's organisation, status
  `…b001` (the case type's initialStatus, public label "Ontvangen") and deadline 2026-12-29 (P28D from the case type).
