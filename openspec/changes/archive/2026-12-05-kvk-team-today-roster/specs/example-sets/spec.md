## ADDED Requirements

### Requirement: The kvk cast carries the team lines of board Team vandaag

The `kvk` example set SHALL give each staff member of team registratie the short line board kvk/LpTeamLead prints under
their name as `department`, and a display name without a title.

#### Scenario: Team vandaag lines
- **GIVEN** the gathered `kvk` set
- **THEN** Sanne Verhoeven reads "frontoffice · balie 2", Yusuf Demir "backoffice", Iris Brouwer "UBO-register",
  Petra Kwakman "handhaving", Lotte de Graaf "deponeringen", Noor El Idrissi "afscherming en privacy" and
  Thomas Akkerman "juridische zaken"
- **AND** no staff display name starts with "mr."
