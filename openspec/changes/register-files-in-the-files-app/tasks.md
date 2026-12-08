# Tasks: register-files-in-the-files-app

- [x] 1.1 Spec delta: file-actions requirement "A register's files can be shared into Files without widening access" (#4473).
- [x] 2.1 `RegisterFilesSharePolicy`: read `configuration.filesShare`, widening check per schema (read, and update for edit), multitenancy refusal (pure, unit-tested in `RegisterFilesSharePolicyTest`).
- [ ] 2.1b `RegisterFilesShare` service: load the register's schemas and the multitenancy setting, ask the policy, then create or remove the share (2.2).
- [ ] 2.2 `FileSharingHandler`: group share of a folder as the `openregister` account; find and remove only the shares OpenRegister made (marked by sharer `openregister` and share type group on the register folder).
- [ ] 2.3 occ `openregister:register:files-share` with `--group`, `--edit`, `--off`, `--check`.
- [ ] 2.4 Daily reconcile job: re-check every register with the setting; remove a share the rules no longer cover, log why.
- [ ] 2.5 Unit tests: allowed (empty block, public, authenticated, plain group), refused (match condition, other group only, organisation scope, update missing for edit), switch off removes only our share.
- [ ] 3.1 Register settings in the UI show and switch the setting (nextcloud-vue register settings or the app's register edit dialog).
- [ ] 4.1 Live on NC 34 + PG 16: a group member sees the register folder in Files, read only; after narrowing the schema rule the reconcile removes it.
