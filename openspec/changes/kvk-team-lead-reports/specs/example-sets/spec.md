## ADDED Requirements

### Requirement: The KvK team lead is in the reporting audience

The `ruud` person of the `kvk` cast MUST be a member of the group `controllers`, which the `kvk` cast declares, so that
fleet-wide reports such as dossiq's lead time metrics answer him.

#### Scenario: the team lead reads lead time per case type

- GIVEN the `kvk` example set is installed
- WHEN ruud.hofstede requests dossiq's `/api/doorlooptijd/metrics?period=1m`
- THEN the answer is 200, not 403

#### Scenario: an existing controllers group survives removal of the set

- GIVEN an instance that already has a group `controllers`
- WHEN the `kvk` example set is installed and then removed
- THEN the group `controllers` still exists
