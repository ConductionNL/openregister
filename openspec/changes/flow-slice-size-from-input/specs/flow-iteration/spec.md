# Delta: flow-iteration

## ADDED Requirements

### Requirement: A repeat step can read its slice size from its input
A sliced repeat step's `passesPerRun` and `maxSecondsPerRun` MAY each be one whole `{{ dotted.path }}` placeholder instead of a positive whole number. The step SHALL resolve it on the record of the first item that enters the step. A placeholder that resolves to anything but a positive whole number (or a string of digits) SHALL fail the step with a message naming the field. A save SHALL refuse any other text in these fields.

#### Scenario: The slice size is read from the step's input
- GIVEN a repeat step with `passesPerRun: "{{ settings.pagesPerSlice }}"`
- AND the item that enters it carries `settings.pagesPerSlice: 3`
- WHEN the step runs
- THEN it suspends the run after 3 passes
- @e2e exclude {engine behaviour with no screen of its own; PHPUnit IterateNodeSlicesTest::testTheSliceSizeIsReadFromTheStepsInput}

#### Scenario: A placeholder that resolves to nothing usable fails the step
- GIVEN a repeat step whose `passesPerRun` placeholder resolves to nothing, zero or text
- WHEN the step runs
- THEN the step fails with a message naming `passesPerRun`, instead of running unsliced
- @e2e exclude {PHPUnit IterateNodeSlicesTest::testAnUnusableSliceSizeFailsTheStep}

#### Scenario: Only a whole placeholder is accepted
- GIVEN `passesPerRun: "5 pages"` or `passesPerRun: "{{ a }}{{ b }}"`
- WHEN the flow is saved
- THEN it is refused
- @e2e exclude {PHPUnit IterateNodeSlicesTest::testOnlyAWholePlaceholderIsAcceptedAsASliceSize}
