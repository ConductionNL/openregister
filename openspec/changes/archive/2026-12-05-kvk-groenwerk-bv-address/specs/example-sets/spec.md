## ADDED Requirements

### Requirement: The KvK cast places Groenwerk Van Dijk B.V. in Amersfoort

The `groenwerkbv` organisation of the `kvk` cast MUST have Veenbloemweg 5, 3812ZX Amersfoort as its address and as the
address of its main establishment, and Amersfoort as its statutory seat. The vof it continues MUST keep its own address.

#### Scenario: the mock KVK branch of the bv

- GIVEN the `kvk` example set is installed
- WHEN the KVK register is searched for vestigingsnummer 990000733101
- THEN its bezoekadres is Veenbloemweg 5, 3812ZX Amersfoort

#### Scenario: the vof keeps its address

- GIVEN the `kvk` example set is installed
- WHEN dossiq's company record for KVK number 90587214 is read
- THEN its address is Polderweg 5, 8021PD Zwolle
