# Workflow progress

How the work in one workflow is going, per step. Open a flow and choose **Workflow progress**, or go to `/apps/openregister/flows/{id}/progress`.

![The progress of a flow with two steps: one open and overdue task at the first step, two open tasks at the second](flow-progress.png)

## What the page shows

- **Runs**: how many runs started in the period, by status (completed, waiting, failed).
- **Average duration**: how long a finished run took, on average.
- **Steps**: per step, the open tasks, the overdue tasks (past their due date), the completed tasks, how long the step took on average, how often it ran and how often it failed.

The period is the last 90 days unless you ask for another window (at most a year).

## From a number to the tasks

The open, overdue and completed numbers are links. They open the task inbox with the flow, the step and the filter in the address (`/apps/openregister/flow-tasks?flow=…&node=…&overdue=true`).

## Through the API

- `GET /api/flows/{id}/progress` for one flow, `GET /api/flows/progress` for all flows you may read. Both take `from` and `to`.
- Each step row carries `tasksHref`, `openTasksHref` and `doneTasksHref`: the `GET /api/flow-tasks` query that lists those tasks. The overdue count equals what `GET /api/flow-tasks?scope=all&flow=…&node=…&overdue=true` returns to an administrator.
- Access is the same as reading the flow: members of the flow's organisation, and administrators.

## Who sees which tasks

A task a flow creates belongs to the run's organisation. The counts only include the tasks of your organisation.
