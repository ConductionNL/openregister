# Tasks

- [x] Detect a JSON content type whose body does not decode, for create, update and patch, and answer 400 before the body reaches the save path
- [ ] Find why a required property missing from the body reached the insert instead of the validator, and fix it
- [ ] Map database exceptions on the write path to a generic error with the detail logged
- [ ] Unit tests and the Newman case
- [x] OpenSpec change `malformed-json-body-refused`
