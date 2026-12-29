## Tasks

- [x] `POST /api/flows/redeclare` with `{"flows": [uuid, ...]}`, route in `appinfo/routes.php`
- [x] Reuse the check of `FlowTriggerValidator::validateDelegation()` for the caller
- [x] Write the trigger config in place, without a new version; audit entry per flow
- [x] Unit tests for the four scenarios
