# Tasks: credential-field-update

- [x] 1. `CredentialFieldChanges` (set, unset, expected version; applies changes to a JSON object, keeps the rest byte for byte) and `CredentialSlot`. Test: `tests/Unit/Service/Credential/CredentialBrokerFieldUpdateTest.php`.
- [x] 2. `InjectableSecretWriter::updateFields()`: read and write under the credential lock, wait once, version check, `CredentialFieldConflictException`. Test: the same file, including a second writer that runs between the first writer's read and write and is refused, then retries without losing either field.
- [x] 3. `CredentialBrokerService::updateInjectableFields()`: guards, refusals and the audit line without values. Test: the same file.
- [x] 4. integriq: `AppRegistrationCredentials` and `BrokerWebhookSecrets` (integriq #4989, #4985) call `updateInjectableFields` when it exists instead of reading and rewriting the document. Follows once both are merged.
  Done on integriq main: `AppRegistrationCredentials::addField()` calls `updateInjectableFields`. `BrokerWebhookSecrets::write()` stores one plain secret through `rewriteInjectable` with no prior read, so it has no read-and-rewrite race to close.
