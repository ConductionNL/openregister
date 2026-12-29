# Tasks

- [x] 1.1 `RegisterAuditRetention` reads `auditRetention` from a register's configuration (at least `P10Y`) and applies it as a floor to a resolved expiry
- [x] 1.2 `AuditRetentionResolver::resolve()` applies the register's floor after the object and schema branches
- [x] 1.3 Unit tests: `tests/Unit/Service/Audit/RegisterAuditRetentionTest.php`
- [x] 1.4 Spec: the scenario "Configure retention period" names the setting and links its test
