## Why

A step of an action's flow that refuses with reasons a consuming app can list (for example learniq's course sharing gate: which lessons and materials block sharing, by code, id and name) can only hand OpenRegister one sentence today. The action run answers 422 with that sentence alone, so the consuming app's page cannot show the reasons per blocker in the user's language, and has to keep its own route next to the action (learniq `publish-and-sign-as-object-actions` 5.2: the export page's publish stays on `POST /api/store/publish` for exactly this).

## What Changes

- A flow node may refuse with `OCA\OpenRegister\Exception\FlowStepRefusedException`: a message plus a JSON-safe `details` map.
- The failed step's run-log entry keeps those `details` beside its `error`.
- A synchronous action run that ends on such a step answers 422 with `details` beside `error`, `run`, `outcome`, `action` and `links`. Without details the answer is unchanged.

## Impact

- Code: `lib/Exception/FlowStepRefusedException.php` (new), `lib/Service/Flow/FlowHop.php` (failed entry), `lib/Service/ObjectAction/ObjectActionFlowStart.php` (ended body).
- API: one optional field on the action run's 422 body; no field removed or renamed.
- Consumers: learniq's `publish` node can then throw the sharing gate's blockers as `details`, and the export page can move onto the course's `publish` action.
