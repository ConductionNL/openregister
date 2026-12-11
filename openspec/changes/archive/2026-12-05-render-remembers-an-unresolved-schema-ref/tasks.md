# Tasks: render-remembers-an-unresolved-schema-ref

- [x] 1.1 `RenderObject::getSchema()` remembers a miss until `clearCache()`.
- [x] 2.1 PHPUnit: a missing reference asked for 20 rows is looked up once; `clearCache()` forgets a remembered miss; a single-entity render with an unknown schema looks it up once (was eight).
- [x] 3.1 Before/after timing of an extended list read on the sandbox reference stack, in the PR body.
