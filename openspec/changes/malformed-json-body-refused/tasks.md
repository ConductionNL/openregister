# Tasks

- [x] Detect a JSON content type whose body does not decode, for create, update and patch, and answer 400 before the body reaches the save path
- [x] Find why a required property missing from the body reached the insert instead of the validator, and fix it (only a schema with hard validation off lets it through; with it on, the existing error-matrix case already answers 400 naming the property)
- [x] Map database exceptions on the write path to a generic error with the detail logged
- [x] Unit tests and the Newman case
- [x] OpenSpec change `malformed-json-body-refused`
