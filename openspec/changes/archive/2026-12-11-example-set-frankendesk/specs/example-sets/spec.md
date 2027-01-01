## ADDED Requirements

### Requirement: OpenRegister ships the frankendesk cast

OpenRegister MUST ship the example set `frankendesk` with a cast, so that apps can add their fragments of it. Its
account ids MUST NOT clash with any other shipped set, every e-mail address MUST end in `.example`, and it MUST NOT
declare a BSN, KVK number or required register.

#### Scenario: the frankendesk cast gathers

- GIVEN OpenRegister is enabled
- WHEN the set `frankendesk` is gathered
- THEN its cast holds the organisation `stadtfreiburg` with identifier `ORG-2026-0087`
- AND its contact `mathilde` has no account

#### Scenario: the set shares an instance with kvk and zuiddrecht

- GIVEN the casts of `kvk` and `zuiddrecht`
- WHEN the account ids of `frankendesk` are compared with them
- THEN no id is shared

### Requirement: The frankendesk cast carries the case handlers of the case list

The cast MUST hold, next to Inês Carvalho, the colleagues who handle the other cases of the case list (board
DqCases): Piotr Rutkowski, Nadia Amrani and Anneli Koskinen, each with an account, so that a fragment can make them
the handler of a case and the list shows their name.

#### Scenario: the case handlers have accounts

- GIVEN the set `frankendesk` is gathered
- WHEN its people with an account are listed
- THEN they are `ines`, `jonas`, `sofia`, `piotr`, `nadia` and `anneli`
