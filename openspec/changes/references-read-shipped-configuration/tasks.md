# Tasks: references-read-shipped-configuration

- [x] 1.1 `ReferenceTenantGuard::admits()` admits a row owned by the configured Default Organisation from any saving organisation and from an org-less saver; nothing extra when none is configured or the configuration is unreadable (unit: `ReferenceTenantGuardDefaultOrganisationTest`; golden `ReferenceTenantGuardGoldenTest` unchanged)
- [ ] 1.2 Live: a dossiq case of the shipped Woo case type created in another organisation gets its initial status (no 422 `lifecycle-invalid-initial`)
