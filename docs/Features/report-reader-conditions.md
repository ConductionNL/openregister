# Report reader conditions

A condition can compare a field with the person who reads the report. Write the reader as `ME`, beside `TODAY` and `NOW`.

Count the participants that belong to the reader:

```json
{ "key": "mine", "type": "metric", "title": "My participations", "condition": "user = ME" }
```

`ME` is the Nextcloud user id of whoever renders the report. Each reader of a dashboard card sees the count of their own objects.

- A report rendered without a signed-in user, such as a scheduled export, has no reader. A comparison with `ME` then matches nothing, and the render still works.
- The objects are read with the rights of the reader, as for every condition.
