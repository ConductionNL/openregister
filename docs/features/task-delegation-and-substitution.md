# Delegating a task, and a stand-in during an absence

A task can say which right a person needs to do it. OpenRegister then checks that right when the task is delegated, and when it goes to a stand-in because the assignee is away.

## The mandate on a task

A person's task in a flow (or a task made through the API) can carry `requiredMandate`: a verb such as `update`. The verb must be one the catalogue knows; an unknown verb is refused with 400 and named.

## Delegating

`POST /api/flow-tasks/{uuid}/delegate` with the new assignee.

- The new assignee holds the mandate: the task moves, and the audit records the mandate and where it came from (the schema rule, a grant, a role).
- They do not hold it: nothing changes, and the answer is 422 naming the person and the verb.
- A delegation without a mandate on the task is refused with 400.

## A stand-in during an absence

When someone sets an absence in Nextcloud (Settings, Availability) and names a replacement, a new task for them goes to the replacement, on their behalf:

- the task's `onBehalfOf` names the absent person;
- the audit has a `substitute` entry with the absence period and the stand-in;
- when the stand-in does not hold the task's mandate, the task stays with the absent person and the audit says why (`substitute-refused`).

When the absence ends, tasks nobody touched go back to the person who was away.

## Reading the audit

`GET /api/flow-tasks/{uuid}/audit` lists every step of a task. A substituted task reads, for example:

```json
{
  "action": "substitute",
  "actor": "absence:1",
  "onBehalfOf": "j.devries",
  "mandateEvidence": { "verb": "update", "source": "schema", "rule": "bezwaarbehandelaars", "until": null },
  "reason": "'j.devries' is absent 2026-12-04 to 2026-12-08; 'p.bakker' stands in.",
  "authorized": true
}
```

The task page shows the same audit under its details:

![A task for Joke de Vries, who is away, handed to her stand-in Pieter Bakker: the audit trail lists the creation and a substitute entry with the absence period](task-delegation-audit.png)
