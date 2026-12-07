## ADDED Requirements

### Requirement: The KVK set carries the BAG addresses of its registration story

The `kvk` set SHALL require the `bag` register as a mock register. It SHALL hold a
BAG nummeraanduiding, verblijfsobject and pand for Broodmarkt 12, 3811KX
Amersfoort; Zuidersingel 41, 3812KR Amersfoort; Kerkpad 7, 3814BC Amersfoort and
Korenmolenstraat 8, 3812PL Amersfoort. It SHALL hold at least two other
businesses with a branch whose bezoekadres is Broodmarkt 12, 3811KX.

#### Scenario: The bakery's address exists in the BAG
- **GIVEN** the `kvk` set is installed
- **WHEN** the BAG is searched for postcode 3811KX and huisnummer 12
- **THEN** exactly one nummeraanduiding SHALL be found, on Broodmarkt in Amersfoort

#### Scenario: Other businesses are registered at the bakery's address
- **GIVEN** the `kvk` set is installed
- **WHEN** the KVK branches are searched for an address with postcode 3811KX and huisnummer 12
- **THEN** at least two branches SHALL be found, none of them Bakkerij De Gouden Korst
