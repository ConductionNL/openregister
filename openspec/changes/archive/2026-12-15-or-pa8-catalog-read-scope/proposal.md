# OR-PA-8: the activity catalog read is tenant-scoped, not admin-only

## Why

Two requirements contradicted each other. `avg-verwerkingsregister` OR-PA-8
said every register endpoint MUST reject a user in neither `admin` nor the
privacy-officer group. `verwerkingsregister-api` (the CRUD surface over the
verwerkingsactiviteiten catalog, and the Art 30 §4 accountability report)
says list, show and the report MUST be answered to any authenticated user
within their active organisation (#1825), and the code does exactly that:
`VerwerkingsactiviteitenController::index`, `show` and `accountability`
answer a non-admin their active organisation's activities, while create,
update and destroy answer 403. A live coverage run found the drift
(non-admin register read answers 200, tenant-scoped, no data disclosed).

The catalog describes processing (purpose, legal basis, categories,
retention); it holds no data of a data subject. Apps read it to name the
grondslag of a query (REQ-ATS-005). Closing the read would break those
readers for no privacy gain, so the spec follows the shipped, more specific
requirement.

## What changes

- OR-PA-8 keeps admin-by-default with FG delegation for register writes,
  the processing-log inquiry and the per-subject export, and names the
  activity catalog read as the tenant-scoped exception defined by
  `verwerkingsregister-api`.
- The "Non-privileged user is denied" scenario names the surfaces it
  covers; a new scenario states the catalog read of a non-privileged user.

No code changes: the behaviour described is the shipped one.
