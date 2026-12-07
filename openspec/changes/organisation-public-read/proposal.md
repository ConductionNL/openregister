# An organisation an app has published is readable by anyone

## Why

`nc-organisation` is meant to replace the leaf-app `organization` schemas. stackiq
cannot move its readers onto it (stackiq-uses-the-shared-organisation 4.3): its
public catalogue shows organisations to visitors who are not signed in, and the
projection answers an anonymous caller with nothing. A signed-in user who is not
a member sees nothing either (REQ-ORP-103). The decision of 5 Dec 2026
(DECISION (stackiq) 08:55Z) left 4.3 waiting for exactly this: an OpenRegister
capability that lets the projection answer a public read for an organisation an
app has published.

## What changes

- New event `OCA\OpenRegister\Event\OrganisationPublicationRequestedEvent`. The
  projection asks it before refusing a read. A listener says which organisations
  its app publishes; it can only publish, never hide.
- One detail read asks about that uuid only; an answer outside the candidates is
  ignored, so a listener cannot widen a detail read.
- A listing asks "everything you publish": an anonymous caller lists the
  published organisations (search, limit and offset apply), a signed-in
  non-administrator lists their own plus the published ones, each once.
- A published organisation shows the identity facet only (REQ-ORP-102), with
  `@self.can` update and manage false for a non-administrator.
- Fails closed: no listener, a listener that throws, or a mapper that cannot read
  the published rows publishes nothing, so the projection answers as before.
- `OrganisationPublication` holds the question, so the provider's complexity does
  not grow.

## Not in this change

- stackiq's listener (its profiles' publication dates decide) and the repoint of
  its readers: stackiq-uses-the-shared-organisation 4.3.
- Whether the HTTP object API lets an anonymous caller reach a sourced schema:
  unchanged. An app's own `#[PublicPage]` controller reads through `ObjectService`.
