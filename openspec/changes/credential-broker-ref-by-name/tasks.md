# Tasks

- [x] 1. `CredentialNames::uuidOf()`: a uuid as given; a name to the one admitted credential with that name; none keeps the reference; more than one refuses.
- [x] 2. `CredentialBrokerService` resolves the reference at every entry point (request, injectable resolve/rewrite/field update/field read, verifyHmac) before the guards run.
- [x] 3. Tests: a name resolves per acting identity, a uuid still works, an ambiguous or unknown name and a name of a credential for another app are refused, the secret is never logged.
