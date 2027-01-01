# Tasks: register-files-in-the-files-app

- [x] 1.1 Spec delta: file-actions requirement "A register's files can be shared into Files without widening access" (#4473).
- [x] 2.1 `RegisterFilesSharePolicy`: read `configuration.filesShare`, widening check per schema (read, and update for edit), multitenancy refusal (pure, unit-tested in `RegisterFilesSharePolicyTest`).
- [x] 2.1b `RegisterFilesShare::reconcile()`: loads the register's schemas and the multitenancy setting, asks the policy, then creates, keeps or removes the share.
- [x] 2.2 Group share of the register folder as the `openregister` account (in `RegisterFilesShare`, via the share manager); only group shares that account made on the folder are changed or removed.
- [x] 2.3 occ `openregister:register:files-share` with `--group`, `--edit`, `--off`, `--check`.
- [x] 2.4 Daily reconcile job (`RegisterFilesShareJob`): re-check every register with the setting; remove a share the rules no longer cover, log why.
- [x] 2.5 Unit tests (`RegisterFilesSharePolicyTest`, `RegisterFilesShareTest`): allowed (empty block, public, authenticated, plain group), refused (match condition, other group only, organisation scope, update missing for edit), switch off removes only our share.
- [x] 3.1 Register settings in the UI show and switch the setting: `RegisterFilesShareFields` in the register edit dialog writes `configuration.filesShare` (empty group removes it); strings in all 37 bundles.
- [x] 4.1 Live on NC 34 + PG 16: a group member sees the register folder in Files, read only; after narrowing the schema rule the reconcile removes it.
  Live 9 Dec 2026 (NC 34.0.6 + PostgreSQL 16, OR main 7e6b98a1): schema read `["team"]`, `occ openregister:register:files-share 28 --group team` -> shared; member jan's PROPFIND lists `Zaken Register/` with permissions SGDNV (no W/C/K), a PUT into it 403. Schema read narrowed to `["other"]`, RegisterFilesShareJob executed -> folder gone from jan's Files, group shares 1 -> 0, `--check` says refused: schema zaak does not grant read to team without a condition (logged). `--off` after re-sharing: 1 -> 0.
