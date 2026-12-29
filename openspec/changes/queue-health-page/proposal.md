# Queue health page as a shared page

Story: ConductionNL/openregister#21764.

The queue health page joins the webhook list with one `logStats` call per webhook in the browser. A shared page reads its rows from one endpoint, so this change adds `GET /api/webhooks/health`: one read that answers every webhook's delivered, failed and pending-retry counts.

Part 1 (this branch): the endpoint, its test and its spec scenario. Part 2: declare the page over the endpoint and `webhooks#allLogs`, and delete `QueueHealthIndex`; it waits for the shared page type of #21664.
