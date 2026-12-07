# example-sets

## MODIFIED Requirements

### Requirement: A cast person may carry a function, a role, an absence and a status

A cast person's `function` SHALL be written as the profile headline of the account the set created for them, and an
optional `roles` as its profile role. An optional `absence` (`fromDay` and `untilDay` counted from the install day)
SHALL be written as the account's out of office, and an optional `status` as its user status with its message. The
status SHALL be stamped at the start of the day after tomorrow in the set's time zone, so Nextcloud does not take a
declared `online` for stale presence before the next install or daily refresh stamps it again. The
install SHALL write these at every run on accounts the set created only, and SHALL name a part it could not write
without refusing the set.

#### Scenario: A colleague away until next week

- **GIVEN** a cast person with `absence` `{"fromDay": -2, "untilDay": 7}`
- **WHEN** the set is installed
- **THEN** their account is out of office from two days before the install day until seven days after it

#### Scenario: An adopted account

- **GIVEN** a cast person whose account the administrator adopted
- **WHEN** the set is installed
- **THEN** their profile, absence and status are not written

#### Scenario: A colleague at work all day

- **GIVEN** a cast person with `status` `{"status": "online", "message": "Aanwezig"}`, installed at 07:00 on 2 December
- **WHEN** a colleague reads their status at 16:00 that day, without the person having signed in
- **THEN** the status is `online` with the message "Aanwezig", not `offline`
