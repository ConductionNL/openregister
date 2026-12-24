# The claiming app's id and label come from the registration

## Why
`DeepLinkRegistryService` carried twelve public methods, above phpmd's limit of ten
(TooManyPublicMethods). Two of them were one-line reads of the registration that
`resolve()` already returns: `resolveAppId()` returned `resolve()?->appId` and
`resolveDisplayName()` returned the display name, else the app id. Ruben's rule for
the inherited phpmd findings is to refactor, never to hide them.

## What changes
- `DeepLinkRegistration::label()` (new) returns the display name, else the app id.
- `AppDeepLinksInterface` gains `resolve()`, which the registry already implemented.
- `resolveAppId()` and `resolveDisplayName()` leave the registry and both of its
  interfaces. The two callers read the registration instead:
  `CommentsCollectionCatalog::accepts()` compares `resolve()?->appId`, and
  `ObjectSearchResultFormatter` labels a hit with `resolve()?->label()`.
- No behaviour change: the same label, the same null for an unclaimed pair.

## Impact
- Spec `deep-link-registry`: the display-name requirement names `label()` on the
  resolved registration instead of a service method.
- Only OpenRegister's own code called the two methods (both interfaces are internal
  to this app; no fleet app implements or calls them).
