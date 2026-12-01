# Tasks: quota-measures-the-rendered-body

- [x] 1 `TenantQuotaMiddleware`: `afterController()` notes the organisation of a JSON answer; `beforeOutput()` counts `strlen()` of the rendered body; the second `json_encode` is gone. Unit tests for the counted size, a non-JSON answer and an answer without organisation.
- [x] 2 Measure the register list with stats on the sandbox reference stack before and after.
