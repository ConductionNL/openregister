## 1. Registration label
- [x] 1.1 `DeepLinkRegistration::label()`: display name, else app id
- [x] 1.2 `AppDeepLinksInterface::resolve()`

## 2. Callers
- [x] 2.1 `CommentsCollectionCatalog::accepts()` reads `resolve()?->appId`
- [x] 2.2 `ObjectSearchResultFormatter` reads `resolve()?->label()`
- [x] 2.3 `resolveAppId()` and `resolveDisplayName()` removed from the registry and its interfaces

## 3. Tests
- [x] 3.1 Registry and search tests read the label from the resolved registration
