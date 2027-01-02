# Report reader conditions

A condition can compare a field with the person who reads the report. Write the reader as `ME`, beside `TODAY` and `NOW`.

Count the participants that belong to the reader:

```json
{ "key": "mine", "type": "metric", "title": "My participations", "condition": "user = ME" }
```

`ME` is the Nextcloud user id of whoever renders the report. Each reader of a dashboard card sees the count of their own objects.

- A report rendered without a signed-in user, such as a scheduled export, has no reader. A comparison with `ME` then matches nothing, and the render still works.
- The objects are read with the rights of the reader, as for every condition.

## Count what the reader has not done yet

`NOT EXISTS <schema>(<link> = id AND <terms>)` is true for an object that no related object points at. Count the open voting rounds the reader has not voted in yet:

```json
{
  "key": "pendingVotes",
  "type": "metric",
  "title": "Votes waiting for me",
  "condition": "status = 'open' AND NOT EXISTS vote(round = id AND participant.user = ME)"
}
```

- `vote` is the schema of the related objects, read in the register of the section. `round = id` says that the `round` of a vote holds the id of the counted object. Write it exactly once.
- The terms after `AND` are an ordinary condition over the vote. They may use `ME`, `TODAY` and relation paths such as `participant.user`, which follows the vote's `participant` to read its `user`.
- A reader with no participant, or a render without a signed-in user, has voted in no round, so every open round counts.
- The votes are read once for the whole section, with the rights of the reader. A vote the reader may not read does not count as a vote; a schema the reader may not read at all refuses the render, as for every other section.
- Brackets and `OR` inside the test are not supported. `NOT EXISTS` works in the condition of a `metric` or `grouped` section, not in classifier rules or `rows` conditions.
