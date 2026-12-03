# my-notes-virtual-schema Delta: my-notes-virtual-schema

**Status**: proposed
**Scope**: openregister
**OpenSpec changes**:

- [my-notes-virtual-schema](../../)

## Purpose

A reader can list their own notes on OpenRegister objects as objects of the virtual schema `nc-note`.

## ADDED Requirements

### Requirement: A reader lists their own notes on objects

OpenRegister SHALL seed a read-only virtual schema `nc-note` on a register `notes`, gated on the `comments` app, served by
an object source that lists the acting user's own notes on OpenRegister objects (comments with objectType
`openregister` written by that user), newest first. Each object SHALL carry `id`, `message`, `objectUuid`,
`objectTitle`, `register`, `schema`, `objectUrl` and `created`. The source SHALL read each note's object with RBAC and
multitenancy on and SHALL leave out a note whose object the reader cannot read, so that note is indistinguishable from
one that does not exist. `objectUrl` SHALL be the owning app's deep link when one is registered, else OpenRegister's own
object page. `_search` SHALL match the message or the object title, case-insensitively. Without an acting user the list
SHALL be empty. The source SHALL NOT write.

#### Scenario: Wouter's note on a Kamervragen case

- **GIVEN** Wouter wrote "Bel Daan over de beantwoording" on the case Kamervragen Wdto
- **WHEN** Wouter lists `notes/nc-note`
- **THEN** he gets that note with objectTitle "Kamervragen Wdto" and a link to the case page

#### Scenario: A note on an object the reader lost

- **GIVEN** Wouter wrote a note on an object he can no longer read
- **WHEN** Wouter lists `notes/nc-note`
- **THEN** that note is absent, and reading it by id answers not found
