# Tasks: file-hits-open-in-their-app

<!-- HYDRA CAP: max 20 unindented `- [ ]` lines. This file uses 4. -->

## 1. Registry

- [x] 1.1 `DeepLinkRegistration::$fileUrlTemplate` and `::resolveFileUrl()`; `DeepLinkRegistrationEvent::register(fileUrlTemplate:)`; `DeepLinkRegistryService(Interface)::resolveFileUrl()`, kept through `withEffectiveIcon()`. Verify: `DeepLinkRegistrationTest` (placeholders encoded; none, blank and fileless resolve to null).
- [x] 1.2 `GenericDeepLinkRegistrationListener` passes a manifest entry's `fileUrlTemplate`; blank or non-text is none. Verify: `GenericDeepLinkRegistrationListenerBehaviourTest::testAManifestFileRouteReachesTheRegistryAndABlankOneDoesNot`.

## 2. Search

- [x] 2.1 `ObjectsProvider::fileLink()`: a file hit opens the owning app's file route, else its object; `ObjectsProviderOutput` carries the registry. Verify: `ContentSearchFileHitsTest` (registered route; no route, unfilled placeholder and a failing registry fall back to the object).

## 3. Close

- [ ] 3.1 Live: on a dev instance with filinq registering its file route, a top-bar hit on a word inside a filinq document opens `/apps/filinq/my-documents?file=<id>` (filinq `work-content-search` 2.4).
