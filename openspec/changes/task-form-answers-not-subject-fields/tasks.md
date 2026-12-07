# Tasks: task-form-answers-not-subject-fields

- [x] 1. `TaskFormReader` keeps the `answer: true` mark; `TaskFormResolver` passes it on the rendered field
- [x] 2. `TaskFormSubjectWriter` writes only non-answer values to the subject and returns the accepted answers
- [x] 3. `TaskFormCompletion` stores the answers as the task's responses
- [x] 4. Unit tests: `TaskFormReaderTest`, `TaskFormSubjectWriterTest`, `TaskFormCompletionTest`
- [ ] 5. decidiq consumes it (approval-routes-on-flow-user-tasks: return form `answer: true`, no subject write). Built in decidiq once this is on main.
