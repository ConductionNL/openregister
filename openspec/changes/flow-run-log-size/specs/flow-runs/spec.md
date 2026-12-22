## ADDED Requirements

### Requirement: A finished run keeps a bounded sample of its place items

When a run reaches a terminal status (completed, stopped, dead letter, failed), the system MUST store at most five items per place in its `placeItems`, the first ones, in the same `place => items` shape. A run that is not terminal MUST keep every item, because it resumes from them. A run whose places already hold five items or fewer MUST NOT be rewritten.

#### Scenario: A large finished run is cut to the sample
- GIVEN a run with 10,000 items on each of two places
- WHEN it is persisted with status `completed`
- THEN each place holds its first five items
- AND the place names are unchanged

#### Scenario: A suspended run keeps every item
- GIVEN a run with 20 items on a place
- WHEN it is persisted with status `suspended`
- THEN the place still holds all 20 items

#### Scenario: An old row still reads
- GIVEN a finished run stored before this change, with a keyed list or a scalar on a place
- WHEN it is persisted again
- THEN it is sampled without an error

### Requirement: A run read serves its items as a count and a bounded sample

`GET /api/flow-runs/{uuid}` MUST serve the run's `items` as its first five items, with `itemCount` holding the exact number and `itemsTruncated` true when items were left out, and each place in `placeItems` cut to its first five. `?items=full` MUST serve every item. The stored run MUST NOT change.

#### Scenario: A large run is read
- GIVEN a run with 10,000 items
- WHEN it is read without `items=full`
- THEN `items` holds the first five, `itemCount` is 10,000 and `itemsTruncated` is true

#### Scenario: A full read on demand
- GIVEN the same run
- WHEN it is read with `items=full`
- THEN `items` holds all 10,000

### Requirement: The run page shows a run's items as a count and a paged sample

The run page MUST show a run's items from the sampled read: the exact `itemCount`, the sample a page of ten at a time, and the sample of each place that holds items. It MUST NOT ask for `items=full`, so a run of thousands of items opens as fast as a small one. A run read that carries no `itemCount` (an older server) MUST be counted by its items.

#### Scenario: A large run on the run page
- GIVEN a run read with 12 sampled items, `itemCount` 10,000 and `itemsTruncated` true
- WHEN the items tab is opened
- THEN it says 12 of 10,000 items are shown, lists the first ten, and the next page lists the other two

#### Scenario: A run that kept no items
- GIVEN a run read with no items and no place holding items
- WHEN the items tab is opened
- THEN it says the run kept no items

### Requirement: A debug run keeps more items, up to its own cap

A run whose context sets `debugItems` to a whole number above five MUST keep that many items per place when it reaches a terminal status, and never more than 1,000. A run without it, or with any other value, MUST keep the five-item sample. Nothing sets `debugItems` by default.

#### Scenario: A debug run keeps what it asked for
- GIVEN a run with context `debugItems: 50` and 10,000 items on a place
- WHEN it is persisted with status `completed`
- THEN the place holds its first 50 items

#### Scenario: A debug request is capped
- GIVEN a run with context `debugItems: 100000` and 2,000 items on a place
- WHEN it is persisted with status `completed`
- THEN the place holds its first 1,000 items

#### Scenario: A malformed request falls back to the sample
- GIVEN a run with context `debugItems: "all"`
- WHEN it is persisted with status `completed`
- THEN each place holds its first five items

#### Scenario: A debug run is read with its larger sample
- GIVEN a run with context `debugItems: 50` and 200 items
- WHEN it is read through `GET /api/flow-runs/{uuid}`
- THEN `items` and each place in `placeItems` hold the first 50 items
- AND `itemCount` is 200 and `itemsTruncated` is true

#### Scenario: A flow asks for debug items for every run
- GIVEN a flow whose `limits` set `debugItems: 50`
- WHEN a run of it is queued without its own `debugItems`
- THEN the run's context holds `debugItems: 50`
- AND a run queued with `debugItems: 7` keeps 7

### Requirement: A step report keeps the reason of every failed write

A run log keeps only a sample of a step's items, so the reason a failed write carries under `_write` can be
cut from it. An object-write step's report SHALL therefore hold, under `failures`, one entry per failed
write: the item's position, the object's uuid when known, and the reason, cut to 500 characters. No failure
SHALL be dropped, whatever the step's item count or `itemOutcomes`. A step without failures carries no
`failures` key.

#### Scenario: Every failed write keeps its reason
- GIVEN an object-write step under `onError: continue` whose second and third items are refused
- WHEN the step runs
- THEN its report's `failures` holds two entries, at items 1 and 2, each with the refusal's message
- AND a message longer than 500 characters is cut to 500 and marked as cut
- @e2e exclude engine-internal report; PHPUnit ObjectWriteNodeSyncTest::testTheReportKeepsTheReasonOfEveryFailedWrite

### Requirement: A step trace keeps each sampled item under a byte cap

A step's trace entry (`input` and `output` in the run's `log`) samples at most five items. Each sampled item MUST also be bounded in bytes: an item whose JSON is larger than 16,384 bytes MUST be replaced in the trace by `{json: {_logTruncated: true, bytes: <its size>, preview: <its first 1,024 bytes, cut on a character boundary>}}`. An item at or under the cap MUST be kept exactly. The sample's `count` and `truncated` MUST stay exact, and the run MUST hand the whole item on to the next step: only the trace is bounded.

#### Scenario: A fetched page is traced as a marker
- GIVEN a step whose input and output are one item holding a page of 1,000 records of about 1 KB each
- WHEN the step's trace entry is written
- THEN `input.items[0]` and `output.items[0]` are markers with `_logTruncated: true` and the item's byte size
- AND `input.count` and `output.count` are 1
- AND the entry takes less than 32 KB

#### Scenario: A normal item is traced whole
- GIVEN a step whose items are each under 16 KB
- WHEN its trace entry is written
- THEN the sampled items are the first five items, unchanged
