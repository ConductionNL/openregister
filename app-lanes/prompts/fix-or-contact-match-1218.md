# Lane fix-or-contact-match-1218 (coordinator, 18 Dec 2026): contact matching finds nothing

Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md (branch feature/fix-contact-match from openregister main, one non-draft PR to main when green; no AI trailers, no [skip ci]).

Defect (cov-pw-openregister-3, rc-4, 21:58Z, details in app-lanes/log/cov-pw-openregister-3.md): `GET /api/contacts/match?email=<e>` answers `{"matches":[],"total":0}` and the Nextcloud Contacts menu shows no OpenRegister actions, although a schema whose `configuration.linkedTypes` contains `contacts` holds an object with that exact email. `ObjectService::searchObjects(['_search' => <email>])` returns 0 rows without register/schema in the query and 1 row with `@self` register+schema; `ContactMatchingService::searchResults` passes only `_search`.

Work:
1. Read ContactMatchingService, ContactsMenuProvider and the object search path; confirm the cause with a unit test that fails first (tests/Unit, phpunit-unit-local.xml runs in the sandbox).
2. Fix it the generic way: the matcher searches every register/schema pair whose schema declares `linkedTypes` contacts (query each pair, or give searchObjects a cross-schema search the matcher can use). Keep RBAC and multitenancy as they are; never widen what a user may see.
3. psalm/phpstan/phpcs on the changed files, the touched unit tests, then the PR to main (ADRs in the body). Write `READY openregister#<n>` in COORDINATOR-QUEUE.md.
Finished when the PR is open and non-draft; say finished.
