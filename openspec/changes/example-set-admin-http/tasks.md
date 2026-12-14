# Tasks: example-set-admin-http

- [x] 1. ExampleSetAdminServiceInterface and ExampleSetAdminService: sets, start, status, runQueued; one run per set; passwords shown once.
- [x] 2. ExampleSetRunJob: performs a queued run inside ExampleSetBackgroundRun, with no signed-in user.
- [x] 3. ExampleSetController and routes, admin only, 409 on a second run; unit tests for every changed method.
- [ ] 4. The occ install, remove and list commands call the same service.
- [ ] 5. OpenRegister's own setup wizard offers its example sets (conduction, zuiddrecht, zuidwaard, kvk, frankendesk, voorbeeldzaken) through the ADR-042 contract, like decidiq.
