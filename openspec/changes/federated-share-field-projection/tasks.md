# Tasks

- [x] Write the OpenSpec change `federated-share-field-projection` against `federation-scope-enforcement`
- [x] Add a nullable `fields` list to `FederatedShare`, with a migration
- [x] Validate it in `FederationShareService` (read-only shares only, every field exists on the schema)
- [x] Project the served objects in `FederationController` on the single and the collection path
- [x] Unit tests for every scenario
- [x] Document the option in the federation docs
