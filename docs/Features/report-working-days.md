# Report durations in working days

A deadline counted in working days needs a report that counts the same way. `DATEDIFF_WORKDAYS` in a calculated metric counts working days on the instance's working calendar: the same calendars, with their weekdays and holidays, that business timers use.

```json
{
  "key": "throughput",
  "type": "metric",
  "title": "Average throughput (working days)",
  "expression": "DATEDIFF_WORKDAYS(closedAt, startedAt)",
  "decimals": 1
}
```

- The count is the working days after the earlier date up to and including the later one. A start on Friday and an end on the next Tuesday, with Monday a holiday, is 1 working day. The same day is 0.
- Without a third argument the instance's default working calendar applies. `DATEDIFF_WORKDAYS(closedAt, startedAt, 'be')` uses the calendar with slug `be`.
- The calendar is read at every render, so a holiday an administrator adds counts from the next report on.
- The value is the average over the objects; an object missing either date is left out.
