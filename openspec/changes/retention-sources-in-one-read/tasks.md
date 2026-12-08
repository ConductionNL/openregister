# Tasks

- [x] 1.1 RetentionRowScanner loads the schemas of every register with one preloadFiltered() before resolving the pairs
- [x] 1.2 A failing bulk read falls back to one find() per schema (debug log)
- [x] 1.3 Unit tests: one preload with every numeric id before any find; the fallback
- [x] 2.1 Live: before/after timing and identical answers on the reference stack (PR body)
