# Tasks: task-form-answers-not-subject-fields

- [x] 1. `TaskFormReader` keeps the `answer: true` mark; `TaskFormResolver` passes it on the rendered field
- [x] 2. `TaskFormSubjectWriter` writes only non-answer values to the subject and returns the accepted answers
- [x] 3. `TaskFormCompletion` stores the answers as the task's responses
- [x] 4. Unit tests: `TaskFormReaderTest`, `TaskFormSubjectWriterTest`, `TaskFormCompletionTest`
- [x] 5. decidiq consumes it (approval-routes-on-flow-user-tasks: return form `answer: true`, no subject write). Built in decidiq once this is on main.
  - Done in decidiq#2775 (e5dd086 on development): `ApprovalRouteFlowCompiler` compiles the return form's `returnToStep` with `answer: true`, so it stays on the task where the step's exits read `answers.returnToStep`, and the approver needs no update right on the decision.
