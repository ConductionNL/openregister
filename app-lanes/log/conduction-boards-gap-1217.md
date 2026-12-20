
## 2026-12-20T03:00:41Z cx-4
- portaliq#4763 (feature/fix-portal-session-shared-host @a74d3cea, non-draft, to main): server half of the portal session binding. A bound session is refused when the host resolves no portal and the request names another one (header or ?portal=); fetchSession names the page portal. Client already refused another portal's bearer (authApi tabToken).
- Next: make every bearer-carrying site call send X-Portaliq-Portal (src/shared/bearerHeaders.js, App.vue:3189, journey/*, cosign.js, residentActions.js, contributionApi.js, contentApi.js, publicNews.js, publicCatalogue.js, signedInPublication.js, waysIn.js), then admits() can refuse a bound session that names no portal when several portals are published and none matches the host.
