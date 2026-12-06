# Tasks: file-hits-open-in-their-app

<!-- HYDRA CAP: max 20 unindented `- [ ]` lines. This file uses 4. -->

## 1. Registry

- [x] 1.1 `DeepLinkRegistration::withFileUrlTemplate()`, `::fileUrlTemplate()` and `::resolveFileUrl()` (a wither, so no constructor grows past gate-122); `DeepLinkRegistryService::resolveFileUrl()` on `AppDeepLinksInterface`, the route kept through `withEffectiveIcon()`. Verify: `DeepLinkRegistrationTest` (placeholders encoded; none, blank and fileless resolve to null).
- [x] 1.2 `GenericDeepLinkRegistrationListener` adds each manifest entry to the registry with its `fileUrlTemplate`; blank or non-text is none. Verify: `GenericDeepLinkRegistrationListenerBehaviourTest::testAManifestFileRouteReachesTheRegistryAndABlankOneDoesNot`.

## 2. Search

- [x] 2.1 `ObjectSearchResultFormatter(Interface)::fileUrl()` resolves the owning app's file route (null for no route, an unfilled placeholder, a failing registry or unknown ids); `ObjectsProvider::fileLink()` uses it, else the object's link. Verify: `ObjectSearchResultFormatterTest::testFileUrl*` and `ContentSearchFileHitsTest::testAFileHitOpensTheRouteTheOwningAppRegisteredForItsFiles`.

## 3. Close

- [x] 3.1 Live: on a dev instance with filinq registering its file route, a top-bar hit on a word inside a filinq document opens `/apps/filinq/my-documents?file=<id>` (filinq `work-content-search` 2.4).
  > 5 Dec 2026 (or-x5): live on NC 34.0.6 + PostgreSQL 16 + OpenRegister main + filinq development. A dossier with a .docx; top-bar search for a word inside it. The hit first linked to the OpenRegister object: filinq never registered OpenRegister's deep link listener, so its manifest routes never reached the registry. Fixed in filinq#2676; after it the file hit is `/apps/filinq/my-documents?file=106` and the dossier hit `/apps/filinq/dossiers/<uuid>`, and the route opens My Documents. Its viewer cannot open that file (it lives in OpenRegister's account folder), queued for filinq.
