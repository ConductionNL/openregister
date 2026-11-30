# Tasks: extend-renders-once-per-page

- [x] 1.1 `RenderObject::renderExtendedObject` keeps the first rendering of an extended object with no further extend, per page render, keyed on uuid, depth and whether it closes a cycle (`pageExtendedRenderKey`).
- [x] 1.2 The page-render flag (PERF-8) reads the page's extended-render store (`pageRenderActive()`), set and cleared where the flag was.
- [x] 2.1 Unit tests: `RenderObjectExtendRenderedOnceTest` (once per page, the same rendering a single read gives, per row for a further extend, again on the next page and for single reads); the white-box `RenderObjectTest` cases read the renamed state.
- [x] 2.2 Compare the answers with main, and measure, on the sandbox reference stack.
