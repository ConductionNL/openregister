# Design: company-lookup-mock-register

## D1. When the mock register answers
`KvkProvider::answersFromMockRegister()` reads the source configuration once per call:
- configuration `mock: true` -> the register answers (a canned `mockResponse` is one fixed body and cannot answer a
  lookup by number);
- `ProviderUnavailableException` with cause `openconnector-down` or `openconnector-source-missing` -> the register answers;
- any other cause, a real configuration, or any other failure -> the connector path runs as before.
In both answering cases the register must exist with `type: mock` (`x-openregister.type` on import). A production
register named `kvk` that is not a mock register is never read as one.

## D2. Row shape
A row has the KvK search result keys: `kvkNummer`, `naam`, `type` (`rechtspersoon`), `actief` (`Ja`/`Nee`), plus the
mock company's `rechtsvorm`, `handelsnamen`, `totaalWerkzamePersonen`, `sbiActiviteiten`, `formeleRegistratiedatum`, and
`vestigingsnummer` and `adres.binnenlandsAdres` from the main branch (`vestiging` with `indHoofdvestiging: Ja`).

## D3. Reading
`ObjectService::findAll` with RBAC and multitenancy off, like `BrpMockRegister`: the mock register is reference data of
the instance, the lookup endpoints already require an authenticated user.
