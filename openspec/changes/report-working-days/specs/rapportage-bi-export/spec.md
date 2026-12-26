## ADDED Requirements

### Requirement: Calculated metrics MUST count working days on the instance's working calendar
A calculated metric MUST accept `DATEDIFF_WORKDAYS(later, earlier [, calendar])`, the average over the source's objects of the working days after the earlier date up to and including the later one, on the instance's default working calendar or on the calendar whose slug is given. Weekends and the calendar's holidays MUST NOT count. The calendar MUST be resolved at every render. An object missing either date MUST NOT count.

#### Scenario: Working days
- GIVEN a start on a Friday and an end on the next Tuesday with Monday a holiday
- WHEN DATEDIFF in working days is computed
- THEN the result is 1
- @e2e exclude a report computation, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\Timer\WorkdayCountTest::testFridayToTheNextTuesdayWithMondayAHolidayIsOne

#### Scenario: Calendar per instance
- GIVEN an administrator who adds a holiday to the instance's working calendar
- WHEN a report renders afterwards
- THEN the holiday is skipped
- @e2e exclude a report computation, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\Timer\WorkdayCountTest::testTheCalendarIsResolvedForEveryCounterSoANewHolidayCountsFromTheNextReport and phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportDateDifferenceTest::testTheAverageInWorkingDaysUsesTheCalendarCounter
