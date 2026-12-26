# Tasks: object-read reads one page per repeat pass

## 1. Engine
- [x] 1.1 `paged` config key, form field and boolean validation on `openregister.object-read`.
- [x] 1.2 Offset = `iteration.index * limit` on a paged read; 0 otherwise. `ObjectReadQuery` carries it to `findAll`.

## 2. Tests
- [x] 2.1 A paged read starts at its pass; an unpaged read ignores the pass; a non-boolean flag is refused.
- [x] 2.2 Fifty thousand synthetic objects are read one page of 100 at a time (501 calls, at most 100 items per call).

## 3. Consumers
- [x] 3.1 integriq `atlassian-jira-tempo`: `jira-reconcile` and `tempo-reconcile` page the stored objects (lane iafc-reconcile-chunked).
  Merged in integriq 17de5a26 (both reconcile flows set `paged: true`; test `JiraReconcilePagedTest`).
