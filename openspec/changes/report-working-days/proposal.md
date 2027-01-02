# Report DATEDIFF in working days

## Why
Statutory deadlines are counted in working days, so a throughput time in calendar days misreports them. OpenRegister already keeps working calendars (weekdays and holidays, managed by an administrator) for business timers; the report engine could not use them. Engine extension E11, second half, of the report inventory (story 17177).

## What changes
- A calculated metric accepts `DATEDIFF_WORKDAYS(later, earlier [, 'calendar'])`: the average, over the source's objects, of the working days after the earlier date up to and including the later one. Friday to the next Tuesday with Monday a holiday is 1.
- The calendar is the instance's default working calendar, or the one whose slug is the quoted third argument. It is resolved at every render, so a holiday an administrator adds counts from the next report on. No new setting is added: the existing working calendars are the per-instance calendar.
- A Kernel contract, `ReportWorkdaysInterface`, is the port: reporting asks it and the business-timer area answers it (`WorkdayCount`), so neither area depends on the other.

## Out of scope
DATEDIFF_WORKDAYS inside a COUNT condition (`COUNT(DATEDIFF_WORKDAYS(a, b) <= 8)`): COUNT conditions are field filters run by the aggregation engine, and a per-object working-day condition needs its own row-reading path. Split into its own story, #17322. A calendar per organisation for reports.
