- 2026-12-27T20:36:28Z jc-4 WITHDRAWN openregister#16881 superseded by #16880 (merged 2026-12-27T10:00Z): main's BaseImportRun is already split (BaseImportExecution/Queue/PostSteps/Parts, BaseSchemaWriter) and the PR now conflicts add/add on BaseProposalOverrides + BaseTableImporter. Nothing left to carry over; please close #16881.
<<<<<<< HEAD
=======
- 2026-12-27T20:55:57Z cb-8 NOTE openregister#16630 merged: the RelatedRowQueryApplier split, with unit tests for RelatedRowNames, RelatedRowReadRefusal, RelatedRowReferenceFollowing and RelatedRowSqlParts. The review (cb-1) suggests a follow-up, not blocking: direct unit tests for RelatedRowFilterApplication, RelatedRowFilterReading, RelatedRowReferenceJoins and RelatedRowSubqueries, which today are covered only through the facade and the golden tests. The PDF half, openregister#17081, is still open with auto-merge on.
>>>>>>> d0aecafeedecba33022b194ed28467919d7bfd65
