# A trigger filter narrows updated and transition rules too

## Why
A `created` rule can carry a field `filter` (`type == "callbackRequest"`), but an `updated` or
`transition` rule cannot: the matcher read the filter for `created` only and ignored it on the
other two. So a schema that holds several kinds of object (pipelinq's `crmTask` holds callback
requests, follow-up tasks and information requests) cannot declare "mail the citizen when a
callback request is completed" without also mailing on every follow-up task that completes.
pipelinq's change `callback-citizen-notifications` needs this.

## What
- `NotificationTriggerMatcher` applies a trigger's `filter` on `updated` and `transition`
  triggers as well, read against the object's data after the change, with the same grammar
  and type-aware comparison as `created`.
- A rule without a `filter` behaves as before.

## Impact
A rule that already declared a `filter` on an `updated` or `transition` trigger now fires only
when the filter holds, which is what its author wrote. No app in the fleet declares one today
(checked 24 Dec 2026: 500 declared rules across the register files of 20 fleet apps, none carries a filter on an updated or transition trigger).
