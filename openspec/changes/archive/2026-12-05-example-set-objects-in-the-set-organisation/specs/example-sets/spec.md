## ADDED Requirements

### Requirement: A set's objects belong to the organisation named after the set

When the instance has an OpenRegister organisation whose slug is the set's id, an install MUST write every object
it creates for that organisation, so the object carries it. When the instance has no such organisation, the install
MUST write the object as before. Objects the install keeps or changes MUST keep their organisation.

#### Scenario: Sanne's case belongs to Gemeente Zuiddrecht
- GIVEN the set `zuiddrecht`, whose cast declares the organisation with slug `zuiddrecht`
- WHEN an administrator installs the set with occ
- THEN the case "Verlichting fietspad Lindelaan" carries the organisation `zuiddrecht`
- AND the Zuiddrecht portal lists it under Sanne's Mijn zaken

#### Scenario: No organisation named after the set
- GIVEN an instance without an organisation whose slug is the set's id
- WHEN the set is installed
- THEN each object is written as before
