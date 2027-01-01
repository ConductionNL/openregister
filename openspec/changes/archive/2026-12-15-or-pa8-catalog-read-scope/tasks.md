# Tasks

- [x] 1.1 Amend OR-PA-8 in `openspec/specs/avg-verwerkingsregister/spec.md`: writes, log inquiry and per-subject export admin/FG; catalog read tenant-scoped per `verwerkingsregister-api`.
- [x] 1.2 Check the shipped behaviour against the amended text: `VerwerkingsactiviteitenController` index/show/accountability scope through `ProcessingActivityVisibility`, writes answer 403 to a non-admin, `ProcessingLogController` has no `NoAdminRequired` and delegates to the FG group.
