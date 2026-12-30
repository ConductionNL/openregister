<?php

// Every unversioned API route is also served under /api/v1/, by the same route
// (/api{action}/...); see ApiPathAliases::withVersionedPaths(). Readers that list
// paths use ApiPathAliases::expanded() on this declaration.
return \OCA\OpenRegister\Middleware\Support\ApiPathAliases::withVersionedPaths([
    'resources' => [
        'Registers' => ['url' => 'api/registers'],
        'Schemas' => ['url' => 'api/schemas'],
        'Sources' => ['url' => 'api/sources'],
        'Configurations' => ['url' => 'api/configurations'],
        'Applications' => ['url' => 'api/applications'],
        'Agents' => ['url' => 'api/agents'],
        'Endpoints' => ['url' => 'api/endpoints'],
        'Mappings' => ['url' => 'api/mappings'],
        'Consumers' => ['url' => 'api/consumers'],
    ],
    'routes' => [
        // Federation (cross-instance OCM sharing) — token-scoped serving endpoints.
        // #[PublicPage]: the caller is a remote instance authenticated by the
        // bearer share token in the URL, not a local session.
        // First-time setup wizard (ADR-042) - the standard CnSetupWizard contract.
        ['name' => 'setup#status',    'url' => '/api/setup/status',            'verb' => 'GET'],
        ['name' => 'setup#runAction', 'url' => '/api/setup/action/{actionId}', 'verb' => 'POST', 'requirements' => ['actionId' => '[a-z0-9\\-]+']],
        ['name' => 'setup#saveConfig', 'url' => '/api/setup/config',           'verb' => 'POST'],
        // Example sets over HTTP (example-set-admin-http): admin only; a run is a background job, polled at /run.
        ['name' => 'exampleSet#index',   'url' => '/api/example-sets',             'verb' => 'GET'],
        ['name' => 'exampleSet#run',     'url' => '/api/example-sets/{set}/run',     'verb' => 'GET',    'requirements' => ['set' => '[a-z0-9\\-]+']],
        ['name' => 'exampleSet#check',   'url' => '/api/example-sets/{set}/check',   'verb' => 'POST',   'requirements' => ['set' => '[a-z0-9\\-]+']],
        ['name' => 'exampleSet#install', 'url' => '/api/example-sets/{set}/install', 'verb' => 'POST',   'requirements' => ['set' => '[a-z0-9\\-]+']],
        ['name' => 'exampleSet#remove',  'url' => '/api/example-sets/{set}',         'verb' => 'DELETE', 'requirements' => ['set' => '[a-z0-9\\-]+']],
        ['name' => 'federation#objects', 'url' => '/api/federation/{shareToken}/objects',      'verb' => 'GET', 'requirements' => ['shareToken' => '[^/]+']],
        ['name' => 'federation#object',  'url' => '/api/federation/{shareToken}/objects/{id}', 'verb' => 'GET', 'requirements' => ['shareToken' => '[^/]+', 'id' => '[^/]+']],
        ['name' => 'federation#meta',    'url' => '/api/federation/{shareToken}/meta',         'verb' => 'GET', 'requirements' => ['shareToken' => '[^/]+']],
        // Federation write-through (read-write shares only, token-scoped).
        ['name' => 'federation#createObject', 'url' => '/api/federation/{shareToken}/objects',      'verb' => 'POST',   'requirements' => ['shareToken' => '[^/]+']],
        ['name' => 'federation#updateObject', 'url' => '/api/federation/{shareToken}/objects/{id}', 'verb' => 'PUT',    'requirements' => ['shareToken' => '[^/]+', 'id' => '[^/]+']],
        ['name' => 'federation#deleteObject', 'url' => '/api/federation/{shareToken}/objects/{id}', 'verb' => 'DELETE', 'requirements' => ['shareToken' => '[^/]+', 'id' => '[^/]+']],
        // Federation share management (authenticated, organisation-scoped).
        ['name' => 'federation#shares',      'url' => '/api/federation/shares',      'verb' => 'GET'],
        ['name' => 'federation#createShare', 'url' => '/api/federation/shares',      'verb' => 'POST'],
        ['name' => 'federation#revokeShare', 'url' => '/api/federation/shares/{id}', 'verb' => 'DELETE', 'requirements' => ['id' => '\d+']],
        ['name' => 'federation#renewShare',  'url' => '/api/federation/shares/{id}/renew', 'verb' => 'POST', 'requirements' => ['id' => '\d+']],
        ['name' => 'federation#acceptShare',  'url' => '/api/federation/shares/{id}/accept',  'verb' => 'POST', 'requirements' => ['id' => '\d+']],
        ['name' => 'federation#declineShare', 'url' => '/api/federation/shares/{id}/decline', 'verb' => 'POST', 'requirements' => ['id' => '\d+']],

        // Credential broker (credential-broker-service) — owner-scoped credential
        // metadata CRUD + per-app signing-secret registration + the guarded broker
        // call. The token broker call (`/request`) reads the app id from the verified
        // X-Credential-Token header (never the body); the session broker call
        // (`/session-request`) authenticates via the NC session + CSRF requesttoken
        // and reads the app id from the body, with the owner guard still enforced
        // against the session user. All owner-scoped, static errors, no secret leak.
        ['name' => 'credential#index',         'url' => '/api/credentials',                       'verb' => 'GET'],
        ['name' => 'credential#providers',     'url' => '/api/credentials/providers',             'verb' => 'GET'],
        // Approval plane of app-declared credential providers (app-declared-credential-providers 3.2):
        // administrators only. The identifier is `<appId>:<localId>`.
        ['name' => 'declaredCredentialProviders#index', 'url' => '/api/credentials/providers/declared', 'verb' => 'GET'],
        ['name' => 'credentialProviderApproval#approve', 'url' => '/api/credentials/providers/{identifier}/approve', 'verb' => 'POST', 'requirements' => ['identifier' => '[a-z0-9_-]+:[^/]+']],
        ['name' => 'credentialProviderApproval#reject',  'url' => '/api/credentials/providers/{identifier}/reject',  'verb' => 'POST', 'requirements' => ['identifier' => '[a-z0-9_-]+:[^/]+']],
        ['name' => 'credentialProviderApproval#revoke',  'url' => '/api/credentials/providers/{identifier}/revoke',  'verb' => 'POST', 'requirements' => ['identifier' => '[a-z0-9_-]+:[^/]+']],
        // Sharing (shared-credentials-and-flows). `shared-with-me` is a LITERAL
        // segment and is registered next to `providers`, before the `{id}` routes,
        // so a future `GET /api/credentials/{id}` cannot swallow it.
        ['name' => 'credential#sharedWithMe',  'url' => '/api/credentials/shared-with-me',        'verb' => 'GET'],
        // Organisation picker of the organisation-credential form. A LITERAL, like shared-with-me.
        ['name' => 'credentialOrganisation#index', 'url' => '/api/credentials/organisations',     'verb' => 'GET'],
        ['name' => 'credential#shares',        'url' => '/api/credentials/{id}/shares',           'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'credential#updateShares',  'url' => '/api/credentials/{id}/shares',           'verb' => 'PUT',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'credential#create',        'url' => '/api/credentials',                       'verb' => 'POST'],
        ['name' => 'credential#update',        'url' => '/api/credentials/{id}',                  'verb' => 'PUT',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'credential#destroy',       'url' => '/api/credentials/{id}',                  'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'credential#registerApp',   'url' => '/api/credentials/apps/{appId}/register', 'verb' => 'POST',   'requirements' => ['appId' => '[a-z0-9_-]+']],
        ['name' => 'credential#brokerRequest', 'url' => '/api/credentials/{id}/request',           'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'credential#sessionBrokerRequest', 'url' => '/api/credentials/{id}/session-request', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        // OAuth2 connect (credential-oauth2-connect-flow). `start` sits under the
        // LITERAL `/api/credentials/oauth2/...` prefix, declared BEFORE any
        // `/api/credentials/{id}` route above would need to be consulted, so a
        // credential whose UUID happened to be the string `oauth2` could never
        // swallow it. The callback is deliberately NOT under /api: it is the URL a
        // provider redirects a BROWSER to, and it is the value registered with the
        // provider, so it must stay short, stable and free of an API prefix that
        // might later gain middleware a redirect cannot satisfy.
        ['name' => 'credentialOauth2#start',          'url' => '/api/credentials/oauth2/start',     'verb' => 'POST'],
        ['name' => 'credentialOauth2#disconnect',     'url' => '/api/credentials/oauth2/{id}',      'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'credentialOauth2#callback',       'url' => '/oauth2/callback',                  'verb' => 'GET'],
        ['name' => 'credentialOauth2#clientMetadata', 'url' => '/oauth2/client-metadata.json',      'verb' => 'GET'],

        // Web Push channel (openregister-web-push-engine).
        // VAPID public key (browser subscribe key) + current-user subscription CRUD
        // (owner-scoped, no IDOR) + per-originApp cobalt-hex notification icon/badge.
        ['name' => 'webPush#vapidPublicKey', 'url' => '/webpush/vapid-public-key', 'verb' => 'GET'],
        ['name' => 'webPush#subscribe',      'url' => '/webpush/subscription',     'verb' => 'POST'],
        ['name' => 'webPush#unsubscribe',    'url' => '/webpush/subscription',     'verb' => 'DELETE'],
        ['name' => 'webPush#hexIcon',  'url' => '/webpush/icon/{app}',  'verb' => 'GET', 'requirements' => ['app' => '[a-z0-9_-]+']],
        ['name' => 'webPush#hexBadge', 'url' => '/webpush/badge/{app}', 'verb' => 'GET', 'requirements' => ['app' => '[a-z0-9_-]+']],

        // Integration registry (read-only discovery API) —
        // pluggable-integration-registry task 4.3 / tasks.md#task-20.
        ['name' => 'integrations#index', 'url' => '/api/integrations', 'verb' => 'GET'],
        ['name' => 'integrations#show',  'url' => '/api/integrations/{id}', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        // The registry table of the admin page's Integrations tab (admin only; admin-settings-tabs).
        ['name' => 'integrationRegistry#index', 'url' => '/api/settings/integrations', 'verb' => 'GET'],

        // Object-scoped integration sub-resource dispatch —
        // pluggable-integration-registry task 4.2 / tasks.md#task-19.
        // A declared action run with {inputs}: a transition, a bound flow or inline
        // steps, and a hint about where the handler goes next. The action's own
        // right authorises it; the body adds no second permission model (ADR-023).
        // The actions the caller may run on this object: declared ones and the
        // lifecycle's transitions in one list, each with availability and reason.
        ['name' => 'objectActions#index', 'url' => '/api/objects/{register}/{schema}/{id}/actions', 'verb' => 'GET',
            'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+']],
        // The runs of actions on this object, `action.run` and the older `action.macro`, newest first.
        ['name' => 'objectActions#history', 'url' => '/api/objects/{register}/{schema}/{id}/actions/history', 'verb' => 'GET',
            'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+']],
        // `{key}`, not `{action}`: the router keeps `action` for the controller
        // method, so a route parameter of that name reaches the controller as null.
        ['name' => 'objectActions#invoke', 'url' => '/api/objects/{register}/{schema}/{id}/actions/{key}', 'verb' => 'POST',
            'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+', 'key' => '[^/]+']],
        // The same action on a selection: one run per object, reported per object.
        // Its own prefix, because `/api/objects/{register}/{schema}/...` with four
        // segments would be read as an object id by the routes above.
        ['name' => 'objectActions#invokeOnSelection', 'url' => '/api/object-actions/{register}/{schema}/{key}', 'verb' => 'POST',
            'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'key' => '[^/]+']],
        // The actions offered on a selection (the `bulk` surface).
        ['name' => 'objectActions#selection', 'url' => '/api/object-actions/{register}/{schema}', 'verb' => 'GET',
            'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+']],
        ['name' => 'objectIntegrations#index',   'url' => '/api/objects/{register}/{schema}/{id}/integrations/{integrationId}',            'verb' => 'GET',    'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+', 'integrationId' => '[^/]+']],
        ['name' => 'objectIntegrations#show',    'url' => '/api/objects/{register}/{schema}/{id}/integrations/{integrationId}/{entityId}', 'verb' => 'GET',    'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+', 'integrationId' => '[^/]+', 'entityId' => '[^/]+']],
        ['name' => 'objectIntegrations#create',  'url' => '/api/objects/{register}/{schema}/{id}/integrations/{integrationId}',            'verb' => 'POST',   'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+', 'integrationId' => '[^/]+']],
        ['name' => 'objectIntegrations#update',  'url' => '/api/objects/{register}/{schema}/{id}/integrations/{integrationId}/{entityId}', 'verb' => 'PUT',    'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+', 'integrationId' => '[^/]+', 'entityId' => '[^/]+']],
        ['name' => 'objectIntegrations#destroy', 'url' => '/api/objects/{register}/{schema}/{id}/integrations/{integrationId}/{entityId}', 'verb' => 'DELETE', 'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+', 'integrationId' => '[^/]+', 'entityId' => '[^/]+']],

        // Per-object scope and grants. `_authorization` is not writable through an
        // ordinary object save — non-admin writes have it stripped and the write
        // path omits the column so a routine update cannot destroy it — so
        // changing an object's scope needs this owner-checked entry point.
        ['name' => 'objectSharing#scope',        'url' => '/api/objects/{register}/{schema}/{id}/scope',            'verb' => 'GET',    'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+']],
        ['name' => 'objectSharing#setScope',     'url' => '/api/objects/{register}/{schema}/{id}/scope',            'verb' => 'PUT',    'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+']],
        ['name' => 'objectSharing#setDeny',      'url' => '/api/objects/{register}/{schema}/{id}/deny',             'verb' => 'PUT',    'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+']],
        ['name' => 'objectSharing#shares',       'url' => '/api/objects/{register}/{schema}/{id}/shares',           'verb' => 'GET',    'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+']],
        ['name' => 'objectSharing#createShare',  'url' => '/api/objects/{register}/{schema}/{id}/shares',           'verb' => 'POST',   'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+']],
        ['name' => 'objectSharing#destroyShare', 'url' => '/api/objects/{register}/{schema}/{id}/shares/{shareId}', 'verb' => 'DELETE', 'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+', 'shareId' => '[^/]+']],
        ['name' => 'objectSharing#createLink',   'url' => '/api/objects/{register}/{schema}/{id}/links',            'verb' => 'POST',   'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+']],
        // The objects other people shared with the caller, across registers (the shared-with-me widget).
        ['name' => 'objectsSharedWithMe#index',  'url' => '/api/shared-with-me/objects',                            'verb' => 'GET'],
        // Remote object grants (object-level-sharing 7.2): what other instances granted to the caller, read from each origin.
        ['name' => 'remoteObjectGrant#index',   'url' => '/api/shared-with-me/remote-objects',                     'verb' => 'GET'],
        ['name' => 'remoteObjectGrant#show',    'url' => '/api/shared-with-me/remote-objects/{shareId}',           'verb' => 'GET', 'requirements' => ['shareId' => '\\d+']],
        // The origin half: the instance holding a remote grant's OCM share token reads the object (header X-OpenRegister-Share-Token).
        ['name' => 'remoteObjectGrant#object',  'url' => '/api/federated/grants/object',                           'verb' => 'GET'],
        ['name' => 'objectSharing#inviteByEmail','url' => '/api/objects/{register}/{schema}/{id}/invitations',      'verb' => 'POST',   'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+']],

        // Who owns one object, and how it changes hands. `_owner` is not writable
        // through an ordinary object save: the save path derives the owner from
        // the acting user and refuses a body that names a different one, because a
        // caller who can set the owner can grant itself edit rights. So every
        // legitimate change of owner comes through these checked endpoints.
        //
        // The bulk route lives under `/api/ownership` rather than `/api/objects`
        // on purpose: `/api/objects/ownership/reassign` would be matched by the
        // two-segment `/api/objects/{register}/{schema}` create route first.
        // platform-collaboration-resources: the Nextcloud collections an object belongs to.
        ['name' => 'objectCollections#index', 'url' => '/api/objects/{register}/{schema}/{id}/collections', 'verb' => 'GET', 'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+']],
        ['name' => 'objectCollections#create', 'url' => '/api/objects/{register}/{schema}/{id}/collections', 'verb' => 'POST', 'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+']],
        ['name' => 'objectCollections#destroy', 'url' => '/api/objects/{register}/{schema}/{id}/collections/{collectionId}', 'verb' => 'DELETE', 'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+', 'collectionId' => '\\d+']],
        ['name' => 'objectOwnership#show',          'url' => '/api/objects/{register}/{schema}/{id}/ownership',       'verb' => 'GET',  'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+']],
        ['name' => 'objectOwnership#claim',         'url' => '/api/objects/{register}/{schema}/{id}/ownership/claim', 'verb' => 'POST', 'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+']],
        ['name' => 'objectOwnership#assign',        'url' => '/api/objects/{register}/{schema}/{id}/ownership',       'verb' => 'PUT',  'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+']],
        ['name' => 'objectOwnership#setOwnerGroup', 'url' => '/api/objects/{register}/{schema}/{id}/ownership/group', 'verb' => 'PUT',  'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+']],
        // grants-that-follow-a-slot-a-relation-or-a-reason REQ-GSR-004: emergency access, taken with a reason.
        ['name' => 'breakGlass#take',               'url' => '/api/objects/{register}/{schema}/{id}/break-glass',     'verb' => 'POST', 'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+']],
        ['name' => 'objectOwnership#reassign',      'url' => '/api/ownership/reassign',                               'verb' => 'POST'],

        // A draft's owner makes it definitive (decision 216). An explicit action:
        // a PUT or PATCH that sets `@self.status` to `active` stays refused, so
        // nothing leaves draft by accident. A plain Controller, so a refusal
        // keeps its status (OCSMiddleware would turn a 403 into a 200).
        ['name' => 'objectDraft#activate', 'url' => '/api/objects/{register}/{schema}/{id}/activate', 'verb' => 'POST', 'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+']],
        // Named drafts of an object beside the published one (records-draft-versions 2.2).
        ['name' => 'versions#index', 'url' => '/api/objects/{register}/{schema}/{id}/versions', 'verb' => 'GET', 'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+']],
        ['name' => 'versions#create', 'url' => '/api/objects/{register}/{schema}/{id}/versions', 'verb' => 'POST', 'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+']],
        ['name' => 'versions#show', 'url' => '/api/objects/{register}/{schema}/{id}/versions/{key}', 'verb' => 'GET', 'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+', 'key' => '[^/]+']],
        ['name' => 'versions#update', 'url' => '/api/objects/{register}/{schema}/{id}/versions/{key}', 'verb' => 'PUT', 'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+', 'key' => '[^/]+']],
        ['name' => 'versions#destroy', 'url' => '/api/objects/{register}/{schema}/{id}/versions/{key}', 'verb' => 'DELETE', 'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+', 'key' => '[^/]+']],
        ['name' => 'versions#promote', 'url' => '/api/objects/{register}/{schema}/{id}/versions/{key}/promote', 'verb' => 'POST', 'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+', 'key' => '[^/]+']],
        ['name' => 'versions#preview', 'url' => '/api/objects/{register}/{schema}/{id}/versions/{key}/preview', 'verb' => 'POST', 'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+', 'key' => '[^/]+']],

        // Who holds which right on one object, and how that set changed. The
        // other direction of `/api/scopes`: that one answers a caller about
        // themselves, these answer an auditor about everybody. Reading the
        // object is not enough to read them — see the controller's guard.
        // The history route precedes the index one so the longer path is
        // matched first.
        ['name' => 'objectPermissions#history', 'url' => '/api/objects/{register}/{schema}/{id}/permissions/history', 'verb' => 'GET', 'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+']],
        ['name' => 'objectPermissions#index',   'url' => '/api/objects/{register}/{schema}/{id}/permissions',         'verb' => 'GET', 'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+']],
        // Who holds access to one object, one row per principal and origin (an-object-lists-its-grants-with-their-origin).
        ['name' => 'objectGrants#index',        'url' => '/api/objects/{register}/{schema}/{id}/grants',              'verb' => 'GET', 'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+']],

        // Per-object watchers: following, with a notify switch on the PUT body
        // (`{"notify": false}` follows quietly). Following an object is per-user state that must not
        // be written through the object itself — that would put a subscription in
        // the object's audit trail and cut a version on every follow — so it gets
        // its own entry point. Anyone who may READ the object may follow it; the
        // list needs `update` and changing somebody else's subscription needs
        // `manage`, both decided in WatcherService.
        // Written over several lines, unlike their neighbours, because a
        // one-line route entry here is 215 characters and the line-length rule
        // is 150. The rest of this file predates the rule.
        [
            'name' => 'objectWatchers#watch',
            'url' => '/api/objects/{register}/{schema}/{id}/watch',
            'verb' => 'PUT',
            'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+'],
        ],
        [
            'name' => 'objectWatchers#unwatch',
            'url' => '/api/objects/{register}/{schema}/{id}/watch',
            'verb' => 'DELETE',
            'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+'],
        ],
        [
            'name' => 'objectWatchers#index',
            'url' => '/api/objects/{register}/{schema}/{id}/watchers',
            'verb' => 'GET',
            'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+'],
        ],
        [
            'name' => 'objectWatchers#add',
            'url' => '/api/objects/{register}/{schema}/{id}/watchers/{userId}',
            'verb' => 'PUT',
            'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+', 'userId' => '[^/]+'],
        ],
        [
            'name' => 'objectWatchers#remove',
            'url' => '/api/objects/{register}/{schema}/{id}/watchers/{userId}',
            'verb' => 'DELETE',
            'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+', 'userId' => '[^/]+'],
        ],

        // Per-object favourite, DEPRECATED (`merge-follow-and-favourites`). A
        // star is a follow with notifications off now: PUT follows quietly
        // (an existing follow is left alone), DELETE unfollows, and both answer
        // with a Deprecation header pointing at `.../watch`. Removed in the
        // release after the one that ships the merge.
        // Written over several lines, unlike their older neighbours, because a
        // one-line route entry here is over the 150-character line-length rule.
        [
            'name' => 'objectFavourite#star',
            'url' => '/api/objects/{register}/{schema}/{id}/favourite',
            'verb' => 'PUT',
            'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+'],
        ],
        [
            'name' => 'objectFavourite#unstar',
            'url' => '/api/objects/{register}/{schema}/{id}/favourite',
            'verb' => 'DELETE',
            'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+'],
        ],

        // Per-object read state. Reading an object is per-user state that must
        // not be written through the object itself, which would put "alice
        // looked at this" in the object's audit trail and cut a version on every
        // open, so it gets its own entry point. Anyone who may READ the object
        // may write their OWN read state, and nobody may write anybody else's:
        // there is no `manage` escape here, because a read state is a fact about
        // a person rather than about the object.
        // Written over several lines, unlike their older neighbours, because a
        // one-line route entry here is over the 150-character line-length rule.
        [
            'name' => 'objectReadState#show',
            'url' => '/api/objects/{register}/{schema}/{id}/read-state',
            'verb' => 'GET',
            'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+'],
        ],
        [
            'name' => 'objectReadState#markRead',
            'url' => '/api/objects/{register}/{schema}/{id}/read-state',
            'verb' => 'PUT',
            'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+'],
        ],
        [
            'name' => 'objectReadState#markUnread',
            'url' => '/api/objects/{register}/{schema}/{id}/read-state',
            'verb' => 'DELETE',
            'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+'],
        ],

        // PUBLIC. A share token is a bearer capability: nobody is logged in, so
        // there is no principal for RBAC to resolve and core's validation of the
        // token IS the authorization. Read-only, addresses exactly one object,
        // and deliberately offers no listing — see ObjectShareLinkController.
        ['name' => 'objectShareLink#show', 'url' => '/api/shared/{token}', 'verb' => 'GET', 'requirements' => ['token' => '[^/]+']],

        // PATCH routes for resources (partial updates).
        ['name' => 'registers#patch', 'url' => '/api/registers/{id}', 'verb' => 'PATCH', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'schemas#patch', 'url' => '/api/schemas/{id}', 'verb' => 'PATCH', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'sources#patch', 'url' => '/api/sources/{id}', 'verb' => 'PATCH', 'requirements' => ['id' => '[^/]+']],

        // Curated MDI glyph as an SVG image (used to render a schema's icon in unified search).
        // BAG address lookup by postcode and house number (bag-address-lookup-by-postcode): public, throttled, read-only.
        ['name' => 'bagAddress#index', 'url' => '/api/bag/addresses', 'verb' => 'GET'],
        ['name' => 'icon#mdi', 'url' => '/api/icon/mdi/{name}', 'verb' => 'GET', 'requirements' => ['name' => '[A-Za-z0-9-]+']],

        // Data sync / harvesting — manual trigger + status (data-sync-harvesting spec).
        // Registered source types (app-harvest-fetchers-and-flow-node). Before the
        // resource's show route so the literal segment wins over {id}.
        ['name' => 'sources#types',      'url' => '/api/sources/types',            'verb' => 'GET'],
        ['name' => 'sources#syncNow',    'url' => '/api/sources/{id}/sync',        'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'sources#syncStatus', 'url' => '/api/sources/{id}/sync-status', 'verb' => 'GET',  'requirements' => ['id' => '[^/]+']],
        // app-harvest-fetchers-and-flow-node (REQ-HAF-009): the conflict queue and its resolution. The bulk route first.
        ['name' => 'syncRecords#resolveBulk', 'url' => '/api/sources/{id}/sync-records/resolve', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'syncRecords#resolve', 'url' => '/api/sources/{id}/sync-records/{recordId}/resolve', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+', 'recordId' => '\d+']],
        ['name' => 'syncRecords#index', 'url' => '/api/sources/{id}/sync-records', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],

        // Virtual registers over DBAL — connection test + introspection (dbal-virtual-registers spec).
        ['name' => 'sources#testConnection', 'url' => '/api/sources/{id}/test-connection', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'sources#introspect',     'url' => '/api/sources/{id}/introspect',      'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'sources#tables',         'url' => '/api/sources/{id}/tables',          'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'sources#queryPreview',   'url' => '/api/sources/{id}/query-preview',   'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],

        ['name' => 'configurations#patch', 'url' => '/api/configurations/{id}', 'verb' => 'PATCH', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'applications#patch', 'url' => '/api/applications/{id}', 'verb' => 'PATCH', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'agents#patch', 'url' => '/api/agents/{id}', 'verb' => 'PATCH', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'endpoints#patch', 'url' => '/api/endpoints/{id}', 'verb' => 'PATCH', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'mappings#patch', 'url' => '/api/mappings/{id}', 'verb' => 'PATCH', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'consumers#patch', 'url' => '/api/consumers/{id}', 'verb' => 'PATCH', 'requirements' => ['id' => '[^/]+']],

        // Mappings - Custom routes.
        ['name' => 'mappings#test', 'url' => '/api/mappings/test', 'verb' => 'POST'],

        // Endpoints - Custom routes.
        ['name' => 'endpoints#test', 'url' => '/api/endpoints/{id}/test', 'verb' => 'POST', 'requirements' => ['id' => '\d+']],
        ['name' => 'endpoints#logs', 'url' => '/api/endpoints/{id}/logs', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],
        ['name' => 'endpoints#logStats', 'url' => '/api/endpoints/{id}/logs/stats', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],
        ['name' => 'endpoints#allLogs', 'url' => '/api/endpoints/logs', 'verb' => 'GET'],

        // Settings - Legacy endpoints (kept for compatibility).
        // Register descriptors — which app-declared registers landed, and a
        // forced re-import for the ones that did not. Admin-only, enforced in
        // the controller.
        ['name' => 'registerDescriptor#index', 'url' => '/api/register-descriptors', 'verb' => 'GET'],
        ['name' => 'registerDescriptor#import', 'url' => '/api/register-descriptors/{appId}/{slug}/import', 'verb' => 'POST'],

        // Working calendars — the year preview of an UNSAVED definition, so an
        // administrator can see what a rule means before committing it. There
        // is no CRUD here on purpose: calendars are objects in the flow-timers
        // register and the objects API is their public API (design D-1).
        ['name' => 'workingCalendar#preview', 'url' => '/api/flow-timers/calendars/preview', 'verb' => 'POST'],
        // The term engine narrating a date you choose (row Q8.18). POST because
        // it carries a calendar definition and an SLA, not because it writes:
        // it arms nothing, and nothing on its path holds a mapper.
        ['name' => 'flowTimerDiagnostic#explain', 'url' => '/api/flow-timers/diagnostic', 'verb' => 'POST'],
        // Action rights, including the rights flow steps need (flow-powerful-steps-need-a-right). Administrators only.
        ['name' => 'actionRights#index', 'url' => '/api/settings/action-rights', 'verb' => 'GET'],
        ['name' => 'actionRights#update', 'url' => '/api/settings/action-rights', 'verb' => 'PUT'],
        ['name' => 'settings#index', 'url' => '/api/settings', 'verb' => 'GET'],
        ['name' => 'settings#update', 'url' => '/api/settings', 'verb' => 'PUT'],
        ['name' => 'settings#rebase', 'url' => '/api/settings/rebase', 'verb' => 'POST'],
        // Generic per-user preferences (used by shared nextcloud-vue widgets, e.g. CnSupportDialog).
        ['name' => 'preferences#getPreference', 'url' => '/api/preferences/{key}', 'verb' => 'GET'],
        ['name' => 'preferences#setPreference', 'url' => '/api/preferences/{key}', 'verb' => 'PUT'],
        ['name' => 'settings#stats', 'url' => '/api/settings/stats', 'verb' => 'GET'],

        // Migration - Move objects between blob storage and magic tables.
        ['name' => 'migration#status', 'url' => '/api/migration/status/{register}/{schema}', 'verb' => 'GET', 'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+']],
        ['name' => 'migration#migrate', 'url' => '/api/migration/migrate', 'verb' => 'POST'],

        // Settings - Focused endpoints for better performance.
        ['name' => 'settings#getSearchBackend', 'url' => '/api/settings/search-backend', 'verb' => 'GET'],
        ['name' => 'settings#updateSearchBackend', 'url' => '/api/settings/search-backend', 'verb' => 'PATCH'],
        ['name' => 'settings#getSearchIndexStatus', 'url' => '/api/settings/search-index', 'verb' => 'GET'],
        ['name' => 'settings#queueSearchIndexRun', 'url' => '/api/settings/search-index/run', 'verb' => 'POST'],
        // The last report of the operator's seed directory (administrator only).
        ['name' => 'Settings\SeedReport#show', 'url' => '/api/settings/seed', 'verb' => 'GET'],
        ['name' => 'Settings\TranslationSettings#show', 'url' => '/api/settings/translation', 'verb' => 'GET'],
        ['name' => 'Settings\TranslationSettings#update', 'url' => '/api/settings/translation', 'verb' => 'PUT'],
        // The text search configuration `_search` stems with on PostgreSQL (administrator only).
        ['name' => 'Settings\SearchSettings#show', 'url' => '/api/settings/search', 'verb' => 'GET'],
        ['name' => 'Settings\SearchSettings#update', 'url' => '/api/settings/search', 'verb' => 'PUT'],
        // Magic Table Sync endpoints.
        ['name' => 'tables#sync', 'url' => '/api/tables/sync/{registerId}/{schemaId}', 'verb' => 'POST', 'requirements' => ['registerId' => '[^/]+', 'schemaId' => '[^/]+']],
        ['name' => 'tables#syncAll', 'url' => '/api/tables/sync', 'verb' => 'POST'],

        ['name' => 'Settings\ConfigurationSettings#getRbacSettings', 'url' => '/api/settings/rbac', 'verb' => 'GET'],
        ['name' => 'Settings\ConfigurationSettings#updateRbacSettings', 'url' => '/api/settings/rbac', 'verb' => 'PATCH'],
        ['name' => 'Settings\ConfigurationSettings#updateRbacSettings', 'url' => '/api/settings/rbac', 'verb' => 'PUT', 'postfix' => 'put'],

        ['name' => 'Settings\ConfigurationSettings#getMultitenancySettings', 'url' => '/api/settings/multitenancy', 'verb' => 'GET'],
        ['name' => 'Settings\ConfigurationSettings#updateMultitenancySettings', 'url' => '/api/settings/multitenancy', 'verb' => 'PATCH'],
        ['name' => 'Settings\ConfigurationSettings#updateMultitenancySettings', 'url' => '/api/settings/multitenancy', 'verb' => 'PUT', 'postfix' => 'put'],

        ['name' => 'Settings\ConfigurationSettings#getOrganisationSettings', 'url' => '/api/settings/organisation', 'verb' => 'GET'],
        ['name' => 'Settings\ConfigurationSettings#updateOrganisationSettings', 'url' => '/api/settings/organisation', 'verb' => 'PATCH'],
        ['name' => 'Settings\ConfigurationSettings#updateOrganisationSettings', 'url' => '/api/settings/organisation', 'verb' => 'PUT', 'postfix' => 'put'],

        ['name' => 'Settings\LlmSettings#getLLMSettings', 'url' => '/api/settings/llm', 'verb' => 'GET'],
        ['name' => 'settings#getDatabaseInfo', 'url' => '/api/settings/database', 'verb' => 'GET'],
        ['name' => 'settings#refreshDatabaseInfo', 'url' => '/api/settings/database/refresh', 'verb' => 'POST'],
        ['name' => 'Settings\LlmSettings#updateLLMSettings', 'url' => '/api/settings/llm', 'verb' => 'POST'],
        ['name' => 'Settings\LlmSettings#patchLLMSettings', 'url' => '/api/settings/llm', 'verb' => 'PATCH'],
        ['name' => 'Settings\LlmSettings#updateLLMSettings', 'url' => '/api/settings/llm', 'verb' => 'PUT', 'postfix' => 'put'],
        ['name' => 'Settings\LlmSettings#testEmbedding', 'url' => '/api/vectors/test-embedding', 'verb' => 'POST'],
        ['name' => 'Settings\LlmSettings#testChat', 'url' => '/api/llm/test-chat', 'verb' => 'POST'],
        ['name' => 'Settings\LlmSettings#getOllamaModels', 'url' => '/api/llm/ollama-models', 'verb' => 'GET'],
        ['name' => 'Settings\LlmSettings#checkEmbeddingModelMismatch', 'url' => '/api/vectors/check-model-mismatch', 'verb' => 'GET'],
        ['name' => 'Settings\LlmSettings#clearAllEmbeddings', 'url' => '/api/vectors/clear-all', 'verb' => 'DELETE'],
        ['name' => 'Settings\LlmSettings#getVectorStats', 'url' => '/api/vectors/stats', 'verb' => 'GET'],
        ['name' => 'Settings\FileSettings#getFileSettings', 'url' => '/api/settings/files', 'verb' => 'GET'],
        ['name' => 'Settings\FileSettings#updateFileSettings', 'url' => '/api/settings/files', 'verb' => 'PATCH'],
        ['name' => 'Settings\FileSettings#updateFileSettings', 'url' => '/api/settings/files', 'verb' => 'PUT', 'postfix' => 'put'],
        ['name' => 'Settings\FileSettings#getFileExtractionStats', 'url' => '/api/settings/files/stats', 'verb' => 'GET'],
        ['name' => 'Settings\FileSettings#testDolphinConnection', 'url' => '/api/settings/files/test-dolphin', 'verb' => 'POST'],
        ['name' => 'Settings\FileSettings#testPresidioConnection', 'url' => '/api/settings/files/test-presidio', 'verb' => 'POST'],
        ['name' => 'Settings\FileSettings#testOpenAnonymiserConnection', 'url' => '/api/settings/files/test-openanonymiser', 'verb' => 'POST'],

        // Anonymisation backend selection (admin-only).
        ['name' => 'anonymisationBackend#getBackendState', 'url' => '/api/admin/anonymisation/backend-state', 'verb' => 'GET'],
        ['name' => 'anonymisationBackend#testConnection', 'url' => '/api/admin/anonymisation/test-connection', 'verb' => 'POST'],
        ['name' => 'anonymisationPipeline#index', 'url' => '/api/admin/anonymisation/pipeline', 'verb' => 'GET'],
        // OpenAnonymiser's supported entity types, passed through for an app's settings (filinq propose-grondslag 7.2).
        ['name' => 'anonymiserEntityTypes#index', 'url' => '/api/admin/anonymisation/entity-types', 'verb' => 'GET'],

        ['name' => 'Settings\ConfigurationSettings#getObjectSettings', 'url' => '/api/settings/objects/vectorize', 'verb' => 'GET', 'postfix' => 'vectorize'],
        ['name' => 'Settings\ConfigurationSettings#getObjectSettings', 'url' => '/api/settings/objects', 'verb' => 'GET'],
        ['name' => 'Settings\ConfigurationSettings#updateObjectSettings', 'url' => '/api/settings/objects/vectorize', 'verb' => 'POST'],
        ['name' => 'Settings\ConfigurationSettings#patchObjectSettings', 'url' => '/api/settings/objects/vectorize', 'verb' => 'PATCH'],
        ['name' => 'Settings\ConfigurationSettings#updateObjectSettings', 'url' => '/api/settings/objects/vectorize', 'verb' => 'PUT', 'postfix' => 'put'],

        // Object vectorization endpoints.
        ['name' => 'objects#vectorizeBatch', 'url' => '/api/objects/vectorize/batch', 'verb' => 'POST'],
        ['name' => 'objects#getObjectVectorizationStats', 'url' => '/api/objects/vectorize/stats', 'verb' => 'GET'],

        // Object validation endpoint.
        ['name' => 'objects#validate', 'url' => '/api/objects/validate', 'verb' => 'POST'],

        // Batched object-count endpoint (one round-trip for many register/schema pairs).
        ['name' => 'objects#counts', 'url' => '/api/objects/counts', 'verb' => 'POST'],
        // Several aggregation reads in one request; literal, so before the {register}/{schema} create route.
        ['name' => 'aggregation#batch', 'url' => '/api/objects/aggregations/batch', 'verb' => 'POST'],
        // Several object list reads in one request; literal, so before the {register}/{schema} create route.
        ['name' => 'objects#reads', 'url' => '/api/objects/reads', 'verb' => 'POST'],

        // Core file extraction endpoints (use fileExtraction controller to avoid conflict with files controller).
        // NOTE: Specific routes MUST come before parameterized routes like {id}
        ['name' => 'fileExtraction#index', 'url' => '/api/files', 'verb' => 'GET'],
        ['name' => 'fileExtraction#stats', 'url' => '/api/files/stats', 'verb' => 'GET'],
        ['name' => 'fileExtraction#fileTypes', 'url' => '/api/files/types', 'verb' => 'GET'],
        ['name' => 'fileExtraction#vectorizeBatch', 'url' => '/api/files/vectorize/batch', 'verb' => 'POST'],
        ['name' => 'fileExtraction#discover', 'url' => '/api/files/discover', 'verb' => 'POST'],
        ['name' => 'fileExtraction#extractAll', 'url' => '/api/files/extract', 'verb' => 'POST'],
        ['name' => 'fileExtraction#retryFailed', 'url' => '/api/files/retry-failed', 'verb' => 'POST'],
        ['name' => 'fileExtraction#cleanup', 'url' => '/api/files/cleanup', 'verb' => 'POST'],
        // near-duplicate-documents-by-text (REQ-NDT-002): before /api/files/{id}, which would take the literal.
        ['name' => 'duplicate#nearDuplicates', 'url' => '/api/files/near-duplicates', 'verb' => 'GET'],
        // The attach picker: where the caller may save a file or a chat, and which objects match.
        // Before /api/files/{id}, which would take the literal.
        ['name' => 'attachTargets#index', 'url' => '/api/files/attach-targets', 'verb' => 'GET'],
        ['name' => 'fileExtraction#show', 'url' => '/api/files/{id}', 'verb' => 'GET'],
        ['name' => 'fileExtraction#extract', 'url' => '/api/files/{id}/extract', 'verb' => 'POST'],

        ['name' => 'Settings\ConfigurationSettings#getRetentionSettings', 'url' => '/api/settings/retention', 'verb' => 'GET'],
        // The audit aggregation window. Its own url rather than a key on the
        // general settings blob, because it changes what the audit trail says
        // and an administrator should be able to find it by that name.
        ['name' => 'Settings\AuditSettings#getAggregationSettings', 'url' => '/api/settings/audit-aggregation', 'verb' => 'GET'],
        ['name' => 'Settings\AuditSettings#updateAggregationSettings', 'url' => '/api/settings/audit-aggregation', 'verb' => 'PATCH'],
        ['name' => 'Settings\AuditSettings#updateAggregationSettings', 'url' => '/api/settings/audit-aggregation', 'verb' => 'PUT', 'postfix' => 'put'],
        // The one group, besides administrators, that reads the instance-wide
        // audit and search trails (#2001). Reading it is admin-only like setting it.
        ['name' => 'Settings\AuditSettings#getAuditorGroup', 'url' => '/api/settings/auditor-group', 'verb' => 'GET'],
        ['name' => 'Settings\AuditSettings#updateAuditorGroup', 'url' => '/api/settings/auditor-group', 'verb' => 'PUT'],
        // The load shedding thresholds and the database-pressure switch (administrator only).
        ['name' => 'Settings\LoadSheddingSettings#index', 'url' => '/api/settings/load-shedding', 'verb' => 'GET'],
        ['name' => 'Settings\LoadSheddingSettings#update', 'url' => '/api/settings/load-shedding', 'verb' => 'PUT'],

        // Settings — additional endpoints.
        ['name' => 'settings#load',                     'url' => '/api/settings/load',                            'verb' => 'GET'],
        ['name' => 'Settings\ConfigurationSettings#updateRetentionSettings', 'url' => '/api/settings/retention', 'verb' => 'PATCH'],
        ['name' => 'Settings\ConfigurationSettings#updateRetentionSettings', 'url' => '/api/settings/retention', 'verb' => 'PUT', 'postfix' => 'put'],

        ['name' => 'settings#getVersionInfo', 'url' => '/api/settings/version', 'verb' => 'GET'],

        // API Tokens for GitHub and GitLab.
        ['name' => 'Settings\ApiTokenSettings#getApiTokens', 'url' => '/api/settings/api-tokens', 'verb' => 'GET'],
        ['name' => 'Settings\ApiTokenSettings#saveApiTokens', 'url' => '/api/settings/api-tokens', 'verb' => 'POST'],
        ['name' => 'Settings\ApiTokenSettings#testGitHubToken', 'url' => '/api/settings/api-tokens/test/github', 'verb' => 'POST'],
        ['name' => 'Settings\ApiTokenSettings#testGitLabToken', 'url' => '/api/settings/api-tokens/test/gitlab', 'verb' => 'POST'],


        // Statistics endpoint.
        ['name' => 'settings#getStatistics', 'url' => '/api/settings/statistics', 'verb' => 'GET'],

        // Cache management.
        ['name' => 'Settings\CacheSettings#getCacheStats', 'url' => '/api/settings/cache', 'verb' => 'GET'],
        ['name' => 'Settings\CacheSettings#clearCache', 'url' => '/api/settings/cache', 'verb' => 'DELETE'],
        ['name' => 'Settings\CacheSettings#warmupNamesCache', 'url' => '/api/settings/cache/warmup-names', 'verb' => 'POST'],
        ['name' => 'Settings\CacheSettings#getWarmupInterval', 'url' => '/api/settings/cache/warmup-interval', 'verb' => 'GET'],
        ['name' => 'Settings\CacheSettings#setWarmupInterval', 'url' => '/api/settings/cache/warmup-interval', 'verb' => 'PUT'],
        // The engine store plane for OpenRegister's own Marketplace page, the
        // routes every leaf app gets from Routes::standard() (bound to
        // GenericStoreController in Application::register()).
        ['name' => 'store#search',  'url' => '/api/store/items', 'verb' => 'GET'],
        ['name' => 'store#install', 'url' => '/api/store/items/{slug}/install', 'verb' => 'POST', 'requirements' => ['slug' => '[a-z0-9][a-z0-9-]*[a-z0-9]']],
        ['name' => 'store#publish', 'url' => '/api/store/publish', 'verb' => 'POST'],
        ['name' => 'Settings\CacheSettings#clearAppStoreCache', 'url' => '/api/settings/cache/appstore', 'verb' => 'DELETE'],

        // Instance hardening - the controls an administrator switches and sees.
        // Administrator-only on purpose: the report names the security posture of
        // one gemeente's installation, and a caller that may read it may read what
        // is NOT switched on. The write paths answer 409 when a change would take a
        // control below the floor this instance declared for itself.
        ['name' => 'hardening#report', 'url' => '/api/hardening/report', 'verb' => 'GET'],
        ['name' => 'hardening#floors', 'url' => '/api/hardening/floors', 'verb' => 'GET'],
        ['name' => 'hardening#updateControls', 'url' => '/api/hardening/controls', 'verb' => 'PUT'],
        ['name' => 'hardening#updateFloors', 'url' => '/api/hardening/floors', 'verb' => 'PUT'],
        // A write here needs a password confirmed in the last period, not just
        // an open session (REQ-IHC-002), and `elevate` is throttled because a
        // correct guess buys the right to weaken every control above.
        ['name' => 'hardening#elevate', 'url' => '/api/hardening/elevation', 'verb' => 'POST'],
        // Reversible bars on an account (REQ-IHC-005, D-6), administrator-only.
        ['name' => 'hardeningBar#index', 'url' => '/api/hardening/bars', 'verb' => 'GET'],
        ['name' => 'hardeningBar#bar', 'url' => '/api/hardening/bars/{userId}', 'verb' => 'PUT'],
        ['name' => 'hardeningBar#lift', 'url' => '/api/hardening/bars/{userId}', 'verb' => 'DELETE'],
        // Grants held for a second administrator (REQ-IHC-005, D-5), administrator-only.
        ['name' => 'hardeningHeldGrant#index', 'url' => '/api/hardening/held-grants', 'verb' => 'GET'],
        ['name' => 'hardeningHeldGrant#confirm', 'url' => '/api/hardening/held-grants/{id}/confirm', 'verb' => 'POST'],
        ['name' => 'hardeningHeldGrant#reject', 'url' => '/api/hardening/held-grants/{id}/reject', 'verb' => 'POST'],
        // The statement (REQ-IHC-001). The two reads and the acceptance are the
        // only hardening routes an ordinary account may call, and each answers
        // about the SESSION's account: no user id is read from the request.
        ['name' => 'hardeningStatement#statement', 'url' => '/api/hardening/statement', 'verb' => 'GET'],
        ['name' => 'hardeningStatement#acceptStatement', 'url' => '/api/hardening/statement/acceptance', 'verb' => 'POST'],
        ['name' => 'hardeningStatement#publishStatement', 'url' => '/api/hardening/statement', 'verb' => 'PUT'],
        ['name' => 'hardeningStatement#withdrawStatement', 'url' => '/api/hardening/statement', 'verb' => 'DELETE'],
        ['name' => 'Settings\ValidationSettings#validateAllObjects', 'url' => '/api/settings/validate-all-objects', 'verb' => 'POST'],
        ['name' => 'Settings\ValidationSettings#massValidateObjects', 'url' => '/api/settings/mass-validate', 'verb' => 'POST'],
        ['name' => 'Settings\ValidationSettings#predictMassValidationMemory', 'url' => '/api/settings/mass-validate/memory-prediction', 'verb' => 'POST'],
        // Manifest endpoint — returns host-app manifest enriched with runtime.user context.
        ['name' => 'manifest#index', 'url' => '/api/manifest/{appId}', 'verb' => 'GET', 'requirements' => ['appId' => '[^/]+']],
        // Heartbeat - Keep-alive endpoint for long-running operations.
        ['name' => 'heartbeat#heartbeat', 'url' => '/api/heartbeat', 'verb' => 'GET'],
        // Prometheus metrics endpoint — served by OpenRegister's own AppHost
        // declarative observability engine (ADR-040). OR dogfoods the engine:
        // the canonical /api/metrics URL is aliased at GenericMetricsController,
        // which reads the `observability.metrics` block of src/manifest.json.
        // URL + output contract are unchanged from the deleted MetricsController
        // (parity-verified); $appName resolves to "openregister".
        ['name' => 'AppHost\Controller\GenericMetrics#index', 'url' => '/api/metrics', 'verb' => 'GET'],
        // Monitoring tab of the admin page (production-observability): admin-only figures.
        ['name' => 'monitoring#index', 'url' => '/api/monitoring', 'verb' => 'GET'],
        // Health check endpoint — served by the AppHost engine from the
        // `observability.health` block. The engine adds #[PublicPage] (ADR-006
        // anon health, an intentional improvement over the login-gated bespoke
        // controller) and the standard {status, app, version, checks} shape.
        ['name' => 'AppHost\Controller\GenericHealth#index', 'url' => '/api/health', 'verb' => 'GET'],
        // Readiness probe (production-observability): 503 while this app's migrations are pending or the
        // database does not answer, so an orchestrator keeps the pod out of rotation instead of restarting it.
        ['name' => 'AppHost\Controller\GenericReadiness#index', 'url' => '/api/ready', 'verb' => 'GET'],
        // URN resolution endpoints (RFC 8141 system-independent identifiers).
        ['name' => 'urn#resolve', 'url' => '/api/urn/resolve', 'verb' => 'GET'],
        ['name' => 'urn#lookup',  'url' => '/api/urn/lookup',  'verb' => 'GET'],
        ['name' => 'urn#bulk',    'url' => '/api/urn/bulk',    'verb' => 'POST'],
        // JSON-LD context document endpoints (json-ld-output). Dereferenceable
        // @context documents referenced by JSON-LD object serializations.
        ['name' => 'contexts#register', 'url' => '/api/contexts/{register}',          'verb' => 'GET'],
        ['name' => 'contexts#schema',   'url' => '/api/contexts/{register}/{schema}', 'verb' => 'GET'],
        ['name' => 'shapes#show',       'url' => '/api/shapes/{register}/{schema}',   'verb' => 'GET'],
        // RBAC scope discovery endpoint — clients query effective (register,
        // schema, action) scopes for the authenticated user without probing
        // every endpoint individually.
        ['name' => 'scopes#index', 'url' => '/api/scopes', 'verb' => 'GET'],
        // The scopes a schema's department matrix compiles to for one user,
        // for the Rights tab's preview; administrators only
        // (rbac-department-role-matrix 3.2).
        ['name' => 'scopes#matrixPreview', 'url' => '/api/schemas/{id}/authorization/matrix/preview', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        // The grantable permission set, and what the staged deny would refuse.
        // A role editor cannot offer a set nobody publishes, which is why every
        // consumer in the fleet invented its own vocabulary. The preview reads
        // the rules as written rather than a log of what has fired, so a deny
        // nobody has hit yet is still in the report (D15).
        ['name' => 'permissions#index',       'url' => '/api/permissions',              'verb' => 'GET'],
        ['name' => 'permissionsAudit#denyPreview', 'url' => '/api/permissions/deny-preview', 'verb' => 'GET'],
        ['name' => 'permissionsAudit#compareRoles', 'url' => '/api/permissions/compare-roles', 'verb' => 'GET'],
        ['name' => 'permissionsAudit#scopeAudit',  'url' => '/api/permissions/scope-audit',   'verb' => 'GET'],
        // The full authorisation matrix with provenance (REQ-RAH-001). Administrator
        // only: no NoAdminRequired, so the framework refuses everybody else.
        ['name' => 'permissionsAudit#matrix',      'url' => '/api/permissions/matrix',        'verb' => 'GET'],
        // Administrator only: the route carries no NoAdminRequired, so the
        // framework refuses everybody else before the method runs.
        ['name' => 'derivedGrants#reapply', 'url' => '/api/permissions/derived-grants/reapply', 'verb' => 'POST'],
        // AVG / GDPR Art 30 verwerkingsregister CRUD + accountability document.
        ['name' => 'verwerkingsactiviteiten#index',          'url' => '/api/avg/processing-activities',        'verb' => 'GET'],
        ['name' => 'verwerkingsactiviteiten#show',           'url' => '/api/avg/processing-activities/{id}',   'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'verwerkingsactiviteiten#create',         'url' => '/api/avg/processing-activities',        'verb' => 'POST'],
        ['name' => 'verwerkingsactiviteiten#update',         'url' => '/api/avg/processing-activities/{id}',   'verb' => 'PUT',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'verwerkingsactiviteiten#destroy',        'url' => '/api/avg/processing-activities/{id}',   'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'verwerkingsactiviteiten#accountability', 'url' => '/api/avg/accountability',               'verb' => 'GET'],
        // Doelbinding: the administered purposes a read may be made under, and
        // the count of entries per purpose. `report` is registered ABOVE
        // `show` so the literal segment wins over the {id} placeholder.
        ['name' => 'processingPurpose#index',   'url' => '/api/avg/purposes',        'verb' => 'GET'],
        ['name' => 'processingPurpose#report',  'url' => '/api/avg/purposes/report', 'verb' => 'GET'],
        ['name' => 'processingPurpose#show',    'url' => '/api/avg/purposes/{id}',   'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'processingPurpose#create',  'url' => '/api/avg/purposes',        'verb' => 'POST'],
        ['name' => 'processingPurpose#update',  'url' => '/api/avg/purposes/{id}',   'verb' => 'PUT',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'processingPurpose#destroy', 'url' => '/api/avg/purposes/{id}',   'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+']],
        // Whether the audit trail is actually reaching the organisation's log platform.
        ['name' => 'auditSink#show',        'url' => '/api/audit/sink',             'verb' => 'GET'],
        ['name' => 'auditSink#acknowledge', 'url' => '/api/audit/sink/acknowledge', 'verb' => 'POST'],
        // Reported content and the copies taken of it. Filing is open to any
        // authenticated caller; reading a copy is the reviewer group's. `copy`
        // is registered ABOVE the bare {id} routes so the literal segment wins
        // over the placeholder.
        ['name' => 'contentReport#index',  'url' => '/api/content-reports',             'verb' => 'GET'],
        ['name' => 'contentReport#create', 'url' => '/api/content-reports',             'verb' => 'POST'],
        ['name' => 'contentReport#copy',   'url' => '/api/content-reports/{id}/copy',   'verb' => 'GET',  'requirements' => ['id' => '[^/]+']],
        ['name' => 'contentReport#show',   'url' => '/api/content-reports/{id}',        'verb' => 'GET',  'requirements' => ['id' => '[^/]+']],
        ['name' => 'contentReport#update', 'url' => '/api/content-reports/{id}',        'verb' => 'PUT',  'requirements' => ['id' => '[^/]+']],
        // AVG / GDPR data-subject rights endpoints (Phase 2b).
        ['name' => 'dsar#access',         'url' => '/api/avg/access',         'verb' => 'GET'],
        ['name' => 'dsar#portability',    'url' => '/api/avg/portability',    'verb' => 'GET'],
        ['name' => 'dsar#erasure',        'url' => '/api/avg/erasure',        'verb' => 'POST'],
        ['name' => 'dsar#rectification',  'url' => '/api/avg/rectification',  'verb' => 'POST'],
        ['name' => 'dsar#compliance',     'url' => '/api/avg/compliance',     'verb' => 'GET'],
        // Generic, RBAC + tenant scoped GDPR data-subject-rights endpoints
        // (consumable by leaf apps; NOT admin-only, distinct from dsar#*).
        ['name' => 'dataSubjectRequest#subjectData',  'url' => '/api/gdpr/subject-data',  'verb' => 'GET'],
        ['name' => 'dataSubjectRequest#accessExport', 'url' => '/api/gdpr/access-export', 'verb' => 'GET'],
        ['name' => 'dataSubjectRequest#rectify',      'url' => '/api/gdpr/rectify',       'verb' => 'POST'],
        ['name' => 'dataSubjectRequest#erase',        'url' => '/api/gdpr/erase',         'verb' => 'POST'],
        ['name' => 'dataSubjectRequest#restrict',     'url' => '/api/gdpr/restrict',      'verb' => 'POST'],
        ['name' => 'dataSubjectRequest#objection',    'url' => '/api/gdpr/object',        'verb' => 'POST'],
        // Previewed erasure (data-subject-rights-across-the-instance): count
        // first, approve, then erase through the recorded destruction. The
        // one-call `dataSubjectRequest#erase` above stays for callers that had
        // already decided; this is the surface for a request that has to be
        // ANSWERED, protected records and all.
        ['name' => 'erasurePreview#create', 'url' => '/api/gdpr/erasure-previews', 'verb' => 'POST'],
        ['name' => 'erasurePreview#show', 'url' => '/api/gdpr/erasure-previews/{id}',
            'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'erasurePreview#approve', 'url' => '/api/gdpr/erasure-previews/{id}/approve',
            'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'erasurePreview#run', 'url' => '/api/gdpr/erasure-previews/{id}/run',
            'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        // Reach and revocation (data-subject-rights-across-the-instance task 4):
        // everything one principal can reach, listed from the resolver, then
        // taken away in one recorded act. Admin-gated by the framework.
        ['name' => 'principalReach#show', 'url' => '/api/rbac/reach/{principal}',
            'verb' => 'GET', 'requirements' => ['principal' => '[^/]+']],
        ['name' => 'principalReach#revoke', 'url' => '/api/rbac/reach/{principal}/revoke',
            'verb' => 'POST', 'requirements' => ['principal' => '[^/]+']],
        // The data subject's own export (task 3): ask, read the state back,
        // take the file. The middle route exists because the assembly is a
        // background job and a caller needs to know when it is ready.
        ['name' => 'subjectExport#create', 'url' => '/api/gdpr/subject-exports', 'verb' => 'POST'],
        ['name' => 'subjectExport#show', 'url' => '/api/gdpr/subject-exports/{id}',
            'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'subjectExport#download', 'url' => '/api/gdpr/subject-exports/{id}/download',
            'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        // Configuration as a deployment (configuration-as-a-deployment). A
        // configuration change is drafted into a named set, previewed, approved
        // and deployed as one unit; a rollback is a new deployment restoring an
        // earlier one. Administrator only, by the framework: no route here
        // carries NoAdminRequired, so the middleware refuses everybody else
        // before the method runs.
        ['name' => 'configurationDeployment#index', 'url' => '/api/configuration/draft-sets',
            'verb' => 'GET'],
        ['name' => 'configurationDeployment#create', 'url' => '/api/configuration/draft-sets',
            'verb' => 'POST'],
        ['name' => 'configurationDeployment#show', 'url' => '/api/configuration/draft-sets/{id}',
            'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'configurationDeployment#discard', 'url' => '/api/configuration/draft-sets/{id}',
            'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'configurationDeployment#draftValue', 'url' => '/api/configuration/draft-sets/{id}/values',
            'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'configurationDeployment#preview', 'url' => '/api/configuration/draft-sets/{id}/preview',
            'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'configurationDeployment#approve', 'url' => '/api/configuration/draft-sets/{id}/approve',
            'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'configurationDeployment#deploy', 'url' => '/api/configuration/draft-sets/{id}/deploy',
            'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'configurationDeployment#deployments', 'url' => '/api/configuration/deployments',
            'verb' => 'GET'],
        ['name' => 'configurationDeployment#deployment', 'url' => '/api/configuration/deployments/{id}',
            'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'configurationDeployment#rollback', 'url' => '/api/configuration/deployments/{id}/rollback',
            'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'configurationDeployment#effective', 'url' => '/api/configuration/effective',
            'verb' => 'GET'],
        // Configuration bundles. A bundle is a binding, not a model: its values
        // live at the bundle layer of openregister_config_values and these
        // routes address it by name. Administrator only, same as above.
        ['name' => 'configurationBundle#index', 'url' => '/api/configuration/bundles',
            'verb' => 'GET'],
        ['name' => 'configurationBundle#show', 'url' => '/api/configuration/bundles/{id}',
            'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'configurationBundle#bind', 'url' => '/api/configuration/bundles/{id}/bindings',
            'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'configurationBundle#unbind', 'url' => '/api/configuration/bundles/{id}/bindings/{subject}',
            'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'subject' => '[^/]+']],
        ['name' => 'configurationBundle#copy', 'url' => '/api/configuration/draft-sets/{id}/copy',
            'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        // Stage the working defaults as a draft set. Administrator only, same as above.
        ['name' => 'configurationSeed#create', 'url' => '/api/configuration/seed',
            'verb' => 'POST'],
        // Stage a leaf app's repair-time seed as a draft set (SeedActionProviderInterface). Administrator only.
        ['name' => 'configurationSeed#createFor', 'url' => '/api/configuration/seed/{provider}',
            'verb' => 'POST', 'requirements' => ['provider' => '[a-z0-9-]+']],
        // DSAR case-management engine (dsar-case-engine): stateful case workflow.
        // All @NoAdminRequired (never @PublicPage); @NoCSRFRequired only on the
        // one-time download (browser navigation). Case-level access control
        // (handler-scopes-own + officer-override, fail-closed) enforced in-body.
        ['name' => 'dsarCase#create',         'url' => '/api/gdpr/cases',                        'verb' => 'POST'],
        ['name' => 'dsarCase#transition',     'url' => '/api/gdpr/cases/{id}/transition',        'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'dsarCase#evidence',       'url' => '/api/gdpr/cases/{id}/evidence',          'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'dsarCase#redact',         'url' => '/api/gdpr/cases/{id}/redactions',        'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'dsarCase#generateBundle', 'url' => '/api/gdpr/cases/{id}/bundle',            'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'dsarCase#downloadBundle', 'url' => '/api/gdpr/cases/{id}/bundle/download',   'verb' => 'GET',  'requirements' => ['id' => '[^/]+']],
        ['name' => 'dsarCase#dossier',        'url' => '/api/gdpr/cases/{id}/dossier',           'verb' => 'GET',  'requirements' => ['id' => '[^/]+']],
        // DSAR integration seams (dsar-integration-seams): pack-selector-driven,
        // fail-closed identity-verify + regulator-escalate call-outs.
        ['name' => 'dsarCase#identityVerify', 'url' => '/api/gdpr/cases/{id}/verify-identity',   'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'dsarCase#escalate',       'url' => '/api/gdpr/cases/{id}/escalate',          'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'dsarCaseDeadline#extend',  'url' => '/api/gdpr/cases/{id}/extend',            'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        // AVG / GDPR per-access processing log (verwerkingenlogging) — read-only,
        // admin-default + FG-delegated, append-only by surface (no write routes).
        ['name' => 'processingLog#index',      'url' => '/api/avg/verwerkingen',            'verb' => 'GET'],
        ['name' => 'processingLog#involvedParty', 'url' => '/api/avg/verwerkingen/betrokkene', 'verb' => 'GET'],
        // Translation sidecar — search, per-object slots + completeness, status updates.
        ['name' => 'translation#search',        'url' => '/api/translations/search',                                          'verb' => 'GET'],
        ['name' => 'translation#showByObject',  'url' => '/api/translations/object/{uuid}',                                   'verb' => 'GET'],
        ['name' => 'translation#setStatus',     'url' => '/api/translations/object/{uuid}/{property}/{language}/status',      'verb' => 'POST'],
        ['name' => 'translation#bulkTranslate', 'url' => '/api/translations/object/{uuid}/bulk-translate',                    'verb' => 'POST'],
        // Names - object name lookup. Both remaining routes require a session and
        // return 401 without one. The single-object route `/api/names/{id}` and the
        // `/stats` + `/warmup` routes were REMOVED (SEC-CTRL-2): all three were
        // #[PublicPage], and `{id}` resolved any object's name through
        // findAcross(_rbac: false, _multitenancy: false). Manual warmup
        // still exists, admin-only, at POST /api/settings/cache/warmup-names.
        ['name' => 'names#index', 'url' => '/api/names', 'verb' => 'GET'],
        ['name' => 'names#create', 'url' => '/api/names', 'verb' => 'POST'],
        // Dashbaord.
        ['name' => 'dashboard#index', 'url' => '/api/dashboard', 'verb' => 'GET'],
        ['name' => 'dashboard#calculate', 'url' => '/api/dashboard/calculate/{registerId}', 'verb' => 'POST', 'requirements' => ['registerId' => '\d+']],
        // Dashboard Charts.
        ['name' => 'dashboard#getAuditTrailActionChart', 'url' => '/api/dashboard/charts/audit-trail-actions', 'verb' => 'GET'],
        ['name' => 'dashboard#getObjectsByRegisterChart', 'url' => '/api/dashboard/charts/objects-by-register', 'verb' => 'GET'],
        ['name' => 'dashboard#getObjectsBySchemaChart', 'url' => '/api/dashboard/charts/objects-by-schema', 'verb' => 'GET'],
        ['name' => 'dashboard#getObjectsBySizeChart', 'url' => '/api/dashboard/charts/objects-by-size', 'verb' => 'GET'],
        // Dashboard Statistics.
        ['name' => 'dashboard#getAuditTrailStatistics', 'url' => '/api/dashboard/statistics/audit-trail', 'verb' => 'GET'],
        ['name' => 'dashboard#getAuditTrailActionDistribution', 'url' => '/api/dashboard/statistics/audit-trail-distribution', 'verb' => 'GET'],
        ['name' => 'dashboard#getMostActiveObjects', 'url' => '/api/dashboard/statistics/most-active-objects', 'verb' => 'GET'],
        // Every chart and statistics panel in one read (dashboard-panels-in-one-read).
        ['name' => 'dashboard#getPanels', 'url' => '/api/dashboard/panels', 'verb' => 'GET'],
        // Linked entities (mail sidebar, contacts sidebar, etc.).
        // Must be before objects/{register}/{schema} routes to avoid wildcard matching.
        ['name' => 'linked_entity#addObjectLink', 'url' => '/api/objects/{uuid}/_linked/{type}', 'verb' => 'POST', 'requirements' => ['uuid' => '[^/]+', 'type' => '[^/]+']],
        ['name' => 'linked_entity#removeObjectLink', 'url' => '/api/objects/{uuid}/_linked/{type}/{entityId}', 'verb' => 'DELETE', 'requirements' => ['uuid' => '[^/]+', 'type' => '[^/]+', 'entityId' => '.+']],
        ['name' => 'linked_entity#addRegisterLink', 'url' => '/api/registers/{uuid}/_linked/{type}', 'verb' => 'POST', 'requirements' => ['uuid' => '[^/]+', 'type' => '[^/]+']],
        ['name' => 'linked_entity#addSchemaLink', 'url' => '/api/schemas/{uuid}/_linked/{type}', 'verb' => 'POST', 'requirements' => ['uuid' => '[^/]+', 'type' => '[^/]+']],
        // Note: entityId uses .+ (not [^/]+) because mail entity refs are `{accountId}/{messageId}`
        // with a RAW slash — the sidebar deliberately does not URL-encode it (Apache rejects %2F in
        // paths unless AllowEncodedSlashes is on; see commit d8acb45f0). The legacy underscore-
        // prefixed variant (/api/linked/_{type}/{entityId}) is gone (#1535): the mail sidebar ships
        // inside OpenRegister, so no client of another version calls it.
        ['name' => 'linked_entity#reverseLookup', 'url' => '/api/linked/{type}/{entityId}', 'verb' => 'GET', 'requirements' => ['type' => '[^/]+', 'entityId' => '.+']],

        // Objects.
        ['name' => 'objects#objects', 'url' => '/api/objects', 'verb' => 'GET'],
        // SEC-CTRL-10: the clearBlob route was removed — blob storage retired; the controller method was a no-op.
        // The objects import route was also removed — use the registers import endpoint instead.
        // Lifecycle transitions — MUST precede the wildcard {register}/{schema} routes
        // so /api/objects/{id}/transition isn't grabbed as register=id, schema=transition.
        ['name' => 'transition#transition', 'url' => '/api/objects/{id}/transition', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'transition#availableActions', 'url' => '/api/objects/{id}/available-actions', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],

        // Aggregations — ad-hoc time-bucket primitive (must be ordered
        // BEFORE the {name} wildcard so /timeseries literal matches first).
        ['name' => 'aggregation#timeseries', 'url' => '/api/objects/aggregations/{register}/{schema}/timeseries', 'verb' => 'GET'],
        // Aggregations — ad-hoc single-value + categorical group-by primitives (literal before {name}).
        ['name' => 'aggregation#value', 'url' => '/api/objects/aggregations/{register}/{schema}/value', 'verb' => 'GET'],
        ['name' => 'aggregation#grouped', 'url' => '/api/objects/aggregations/{register}/{schema}/grouped', 'verb' => 'GET'],
        // Aggregations sugar endpoint — named annotation surface.
        ['name' => 'aggregation#aggregate', 'url' => '/api/objects/aggregations/{register}/{schema}/{name}', 'verb' => 'GET'],

        // MDM read-only surface — quality statistics + lowest-quality listing
        // (must be ordered BEFORE the bare {register}/{schema} listing so the
        // literal /stats segment matches first).
        ['name' => 'quality#stats', 'url' => '/api/objects/quality/{register}/{schema}/stats', 'verb' => 'GET'],
        ['name' => 'quality#index', 'url' => '/api/objects/quality/{register}/{schema}', 'verb' => 'GET'],
        // MDM read-only surface — duplicate-candidate listing.
        ['name' => 'duplicate#index', 'url' => '/api/objects/duplicates/{register}/{schema}', 'verb' => 'GET'],
        // Duplicate check at intake: score an UNSAVED body against what is stored.
        //
        // ORDER MATTERS. `objects#postPatch` is POST /api/objects/{register}/{schema}/{id}
        // and would otherwise match this URL with `dedup-check` as the id, turning a
        // read-only check into a patch of a non-existent object. It is registered far
        // below (the objects block), so this entry must stay ABOVE it, here.
        ['name' => 'duplicate#check', 'url' => '/api/objects/{register}/{schema}/dedup-check', 'verb' => 'POST', 'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+']],
        // Dismissal surface: a pair a person reviewed and ruled NOT the same.
        // Under the literal /duplicates/ prefix, so unlike the check above these
        // cannot collide with the object routes at all.
        [
            'name' => 'duplicate#dismiss',
            'url' => '/api/objects/duplicates/{register}/{schema}/dismiss',
            'verb' => 'POST',
            'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+'],
        ],
        [
            'name' => 'duplicate#undismiss',
            'url' => '/api/objects/duplicates/{register}/{schema}/undismiss',
            'verb' => 'POST',
            'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+'],
        ],
        // MDM reversible merge surface (ADR-045 follow-on #B) — preview / execute / reverse.
        ['name' => 'merge#preview', 'url' => '/api/objects/merge/preview', 'verb' => 'POST'],
        ['name' => 'merge#execute', 'url' => '/api/objects/merge/execute', 'verb' => 'POST'],
        ['name' => 'merge#reverse', 'url' => '/api/objects/merge/{id}/reverse', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],

        // MDM per-object attribute-override primitive (ADR-045 follow-on #E) —
        // sets/clears one attribute override on a master object and recomputes
        // its golden record.
        ['name' => 'survivorship#override', 'url' => '/api/objects/survivorship/{id}/override', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        // Resolve a master's competing source records (embedded or reverse-FK)
        // for the conflict-resolution UI.
        ['name' => 'survivorship#sources', 'url' => '/api/objects/survivorship/{id}/sources', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],

        // Contacts matching API — used by ContactsMenuProvider + mail-sidebar.
        ['name' => 'contacts#match', 'url' => '/api/contacts/match', 'verb' => 'GET'],
        // Contacts leaf: name search over the user's readable address books.
        ['name' => 'contactSearch#search', 'url' => '/api/integrations/contacts/search', 'verb' => 'GET'],
        // The address CnContactPicker searches ({apiBase}/contacts/search): same action, same rows; its own route name, or the router keeps only one of the two.
        ['name' => 'contactSearch#search', 'url' => '/api/contacts/search', 'verb' => 'GET', 'postfix' => 'picker'],
        ['name' => 'contacts#cases', 'url' => '/api/integrations/contacts/{contactUid}/cases', 'verb' => 'GET', 'requirements' => ['contactUid' => '[^/]+']],

        // Mail sidebar — reverse lookup of OR objects linked to an email.
        // Search + bySender are app-global (no register/schema in path) and
        // stay on the legacy Tier-1 controller. The per-object link/unlink
        // surface is served by the Tier-2 `emailLinks` controller which adds
        // idempotent upsert + composite-key uniqueness; the picker step
        // routes (accounts/mailboxes/messages) live alongside.
        ['name' => 'emails#index',    'url' => '/api/objects/{register}/{schema}/{id}/emails/list',  'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'emails#create',   'url' => '/api/objects/{register}/{schema}/{id}/emails/send',  'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'emails#destroy',  'url' => '/api/objects/{register}/{schema}/{id}/emails/direct/{emailId}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'emailId' => '[^/]+']],
        ['name' => 'emails#search',   'url' => '/api/emails/search',                                'verb' => 'GET'],
        ['name' => 'emails#resolve',  'url' => '/api/emails/resolve',                               'verb' => 'POST'],
        ['name' => 'emails#bySender', 'url' => '/api/emails/by-sender',                             'verb' => 'GET'],
        ['name' => 'emailLinks#index',   'url' => '/api/objects/{register}/{schema}/{id}/emails',           'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'emailLinks#link',    'url' => '/api/objects/{register}/{schema}/{id}/emails',           'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'emailLinks#destroy', 'url' => '/api/objects/{register}/{schema}/{id}/emails/{linkId}',  'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'linkId' => '[0-9]+']],
        ['name' => 'emailLinks#accounts',  'url' => '/api/integrations/email/accounts',                                       'verb' => 'GET'],
        ['name' => 'emailLinks#mailboxes', 'url' => '/api/integrations/email/accounts/{accountId}/mailboxes',                 'verb' => 'GET',    'requirements' => ['accountId' => '[0-9]+']],
        ['name' => 'emailLinks#messages',  'url' => '/api/integrations/email/accounts/{accountId}/messages',                  'verb' => 'GET',    'requirements' => ['accountId' => '[0-9]+']],

        // Contacts — object↔NC contact links + reverse lookup. Match is app-global.
        // The explicit `/contacts/new` route is the Tier-2 create-only path
        // surfaced to the new `CnContactCreate` dialog; the bare POST still
        // accepts both link- and create-shaped payloads for back-compat.
        ['name' => 'contacts#index',     'url' => '/api/objects/{register}/{schema}/{id}/contacts',                 'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'contacts#createNew', 'url' => '/api/objects/{register}/{schema}/{id}/contacts/new',             'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'contacts#create',    'url' => '/api/objects/{register}/{schema}/{id}/contacts',                 'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'contacts#update',    'url' => '/api/objects/{register}/{schema}/{id}/contacts/{contactUid}',    'verb' => 'PUT',    'requirements' => ['id' => '[^/]+', 'contactUid' => '[^/]+']],
        ['name' => 'contacts#destroy',   'url' => '/api/objects/{register}/{schema}/{id}/contacts/{contactUid}',    'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'contactUid' => '[^/]+']],
        ['name' => 'contacts#objects',   'url' => '/api/contacts/{contactUid}/objects',                              'verb' => 'GET',    'requirements' => ['contactUid' => '[^/]+']],

        // Parties — a party holds a typed role on an object for a period, and
        // may have no Nextcloud account at all. The literal `/parties/primary`
        // route comes BEFORE `/parties/{partyUuid}` on purpose: the wildcard
        // would otherwise match the literal string "primary" and the replace
        // would 404 on a route that exists.
        ['name' => 'party#index',          'url' => '/api/objects/{register}/{schema}/{id}/parties',              'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'party#create',         'url' => '/api/objects/{register}/{schema}/{id}/parties',              'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'party#replacePrimary', 'url' => '/api/objects/{register}/{schema}/{id}/parties/primary',      'verb' => 'PUT',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'party#destroy',        'url' => '/api/objects/{register}/{schema}/{id}/parties/{partyUuid}',  'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'partyUuid' => '[^/]+']],
        // App-global party reads. `search` and `resolve` are literals and come
        // before the `{partyUuid}` wildcard for the same reason.
        ['name' => 'party#search',         'url' => '/api/parties/search',                                        'verb' => 'GET'],
        ['name' => 'party#resolve',        'url' => '/api/parties/resolve',                                       'verb' => 'GET'],
        ['name' => 'party#show',           'url' => '/api/parties/{partyUuid}',                                   'verb' => 'GET',    'requirements' => ['partyUuid' => '[^/]+']],

        // Calendar events — object↔CalDAV event links via DAV principal.
        ['name' => 'calendarEvents#index',     'url' => '/api/objects/{register}/{schema}/{id}/events',                 'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'calendarEvents#create',    'url' => '/api/objects/{register}/{schema}/{id}/events',                 'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'calendarEvents#link',      'url' => '/api/objects/{register}/{schema}/{id}/events/link',            'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'calendarEvents#unlink',    'url' => '/api/objects/{register}/{schema}/{id}/events/{eventUid}/link', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'eventUid' => '[^/]+']],
        ['name' => 'calendarEvents#destroy',   'url' => '/api/objects/{register}/{schema}/{id}/events/{eventId}',       'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'eventId' => '[^/]+']],
        // Calendar integration — picker source endpoints (per-user CalDAV scope).
        ['name' => 'taskLists#index',                   'url' => '/api/integrations/tasks/lists',                                    'verb' => 'GET'],
        ['name' => 'taskLists#create',                  'url' => '/api/integrations/tasks/lists',                                    'verb' => 'POST'],
        ['name' => 'calendarEvents#listCalendars',      'url' => '/api/integrations/calendar/calendars',                              'verb' => 'GET'],
        ['name' => 'calendarEvents#listCalendarEvents', 'url' => '/api/integrations/calendar/calendars/{calendarUri}/events',         'verb' => 'GET',    'requirements' => ['calendarUri' => '[^/]+']],

        // Deck — Tier-2 link table + picker UX. Replaces the Tier-1
        // single-endpoint `deck#create` with explicit link/create
        // verbs so the picker can drive a multi-step modal.
        ['name' => 'deckLinks#index',     'url' => '/api/objects/{register}/{schema}/{id}/deck',              'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'deckLinks#link',      'url' => '/api/objects/{register}/{schema}/{id}/deck',              'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'deckLinks#createNew', 'url' => '/api/objects/{register}/{schema}/{id}/deck/new',          'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'deckLinks#destroy',   'url' => '/api/objects/{register}/{schema}/{id}/deck/{cardId}',     'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'cardId' => '[0-9]+']],
        ['name' => 'deckLinks#boards',    'url' => '/api/integrations/deck/boards',                           'verb' => 'GET'],
        ['name' => 'deckLinks#stacks',    'url' => '/api/integrations/deck/boards/{boardId}/stacks',          'verb' => 'GET',    'requirements' => ['boardId' => '[0-9]+']],
        // Schema-level sticky default board+stack (per-schema config, not object data).
        ['name' => 'deckLinks#getDefault', 'url' => '/api/integrations/deck/default/{schema}',                 'verb' => 'GET'],
        ['name' => 'deckLinks#setDefault', 'url' => '/api/integrations/deck/default/{schema}',                 'verb' => 'PUT'],
        // Tier-1 legacy endpoints (superseded by deckLinks; kept for back-compat).
        ['name' => 'deck#index',          'url' => '/api/objects/{register}/{schema}/{id}/deck/cards',         'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'deck#create',         'url' => '/api/objects/{register}/{schema}/{id}/deck/cards',         'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        // Reverse lookup — keep on Tier-1 controller (not in Tier-2 scope).
        ['name' => 'deck#objects',        'url' => '/api/deck/boards/{boardId}/objects',                      'verb' => 'GET',    'requirements' => ['boardId' => '[^/]+']],

        // Talk — Tier-2 link table + picker UX. Specific routes (`/new`)
        // MUST precede the wildcard `{roomToken}` route so they aren't
        // grabbed as roomToken='new'. The picker source endpoint is
        // app-global (not per-object).
        ['name' => 'talkLinks#index',     'url' => '/api/objects/{register}/{schema}/{id}/talk',              'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'talkLinks#link',      'url' => '/api/objects/{register}/{schema}/{id}/talk',              'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'talkLinks#createNew', 'url' => '/api/objects/{register}/{schema}/{id}/talk/new',          'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'talkLinks#destroy',   'url' => '/api/objects/{register}/{schema}/{id}/talk/{roomToken}',  'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'roomToken' => '[A-Za-z0-9]+']],
        ['name' => 'talkLinks#rooms',     'url' => '/api/integrations/talk/rooms',                            'verb' => 'GET'],

        // Polls — Tier-2 link table + picker UX. Specific routes (`/new`)
        // MUST precede the wildcard `{pollId}` route so they aren't grabbed
        // as pollId='new'. Available-polls picker is app-global.
        ['name' => 'pollLinks#available', 'url' => '/api/integrations/polls/available',                       'verb' => 'GET'],
        ['name' => 'pollLinks#index',     'url' => '/api/objects/{register}/{schema}/{id}/polls',             'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'pollLinks#link',      'url' => '/api/objects/{register}/{schema}/{id}/polls',             'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'pollLinks#createNew', 'url' => '/api/objects/{register}/{schema}/{id}/polls/new',         'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'pollLinks#destroy',   'url' => '/api/objects/{register}/{schema}/{id}/polls/{pollId}',    'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'pollId' => '[0-9]+']],

        // Bookmarks — Tier-2 link table + picker UX. Specific routes
        // (`/new`) MUST precede the wildcard `{bookmarkId}` route so they
        // aren't grabbed as bookmarkId='new'. Available-bookmarks picker
        // is app-global.
        ['name' => 'bookmarkLinks#available', 'url' => '/api/integrations/bookmarks/available',                       'verb' => 'GET'],
        ['name' => 'bookmarkLinks#index',     'url' => '/api/objects/{register}/{schema}/{id}/bookmarks',             'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'bookmarkLinks#link',      'url' => '/api/objects/{register}/{schema}/{id}/bookmarks',             'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'bookmarkLinks#createNew', 'url' => '/api/objects/{register}/{schema}/{id}/bookmarks/new',         'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'bookmarkLinks#destroy',   'url' => '/api/objects/{register}/{schema}/{id}/bookmarks/{bookmarkId}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'bookmarkId' => '[0-9]+']],

        // Shares — Tier-2: NO link table, NO cache. Every endpoint wraps
        // OCP\Share\IManager (NC core sharing is the single source of
        // truth). The shareable-files picker source is app-global but
        // object-scoped (it lists files inside the object's folder), so
        // the specific `/api/integrations/shares/files/...` route is
        // declared before the per-object wildcard `{shareId}` route.
        // `/shares` on an object belongs to the grant API (objectSharing#*
        // above), so file shares live under `/file-shares`.
        ['name' => 'shareLinks#files',   'url' => '/api/integrations/shares/files/{register}/{schema}/{id}', 'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'shareLinks#index',   'url' => '/api/objects/{register}/{schema}/{id}/file-shares',       'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'shareLinks#create',  'url' => '/api/objects/{register}/{schema}/{id}/file-shares',       'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'shareLinks#destroy', 'url' => '/api/objects/{register}/{schema}/{id}/file-shares/{shareId}',  'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'shareId' => '[^/]+']],

        // Flow (workflowengine) — Tier-2 link-table API. Admin-gated:
        // POST/DELETE return 403 for non-admins; GET is read-only for
        // everyone. NC Flow operations are configured globally in the
        // Workflow Settings UI; this surface only records "operation X
        // is pinned to OR object Y" so the sidebar tab can show it.
        // Visual flow builder — trigger event catalog (read-only, all users).
        ['name' => 'flow#eventCatalog', 'url' => '/api/flow/event-catalog', 'verb' => 'GET'],
        ['name' => 'flow#nodeCatalog',  'url' => '/api/flow/node-catalog',  'verb' => 'GET'],
        // Which kinds of principal this instance understands. The SERVER
        // decides what is valid; an editor that offered only what it can
        // search would silently refuse a type an app contributes.
        ['name' => 'flowPrincipal#types', 'url' => '/api/flow/principal-types', 'verb' => 'GET'],
        // The links one run-log entry earns, asked of the node that wrote it.
        // POST because the entry is the input and a log entry carries payloads
        // — a GET would put a run's data in a URL, and in every access log that
        // URL passes through.
        ['name' => 'flow#logActions', 'url' => '/api/flow/log-actions', 'verb' => 'POST'],
        // Preflight a flow document against the live node registry WITHOUT
        // saving it — the question a CI job or a deploy check needs to ask
        // about a document it is not writing. Must stay above `{flowId}` so
        // "validate" is never captured as a flow uuid.
        ['name' => 'flow#validate',     'url' => '/api/flow/validate',      'verb' => 'POST'],
        // What a flow is holding between runs — the read side of flow state,
        // so a dashboard can render slot occupancy (or#2216).
        ['name' => 'flow#state',        'url' => '/api/flow/{flowId}/state', 'verb' => 'GET', 'requirements' => ['flowId' => '[^/]+']],

        // Flow definitions — the one native store every app's builder reads and
        // writes (flow-engine-unification). PLURAL `/api/flows`, deliberately
        // distinct from the singular `/api/flow/...` catalog surface above, so
        // neither can ever capture the other's paths.
        //
        // `{id}/run` is declared BEFORE `{id}` so a POST to a run URL is never
        // matched as an update of a flow whose uuid happens to end in "/run".
        //
        // All six are `#[NoAdminRequired]`: flows are per-organisation, not
        // per-instance, so admin-gating them would make the feature unusable
        // for the tenants it exists for. The authorisation that matters is the
        // organisation scoping and per-flow guard inside FlowService.
        // Incoming-webhook flow triggers (flow-calendar-and-webhook-triggers):
        // public, signed with the trigger's secret; #[PublicPage] in the controller.
        ['name' => 'flowWebhook#receive', 'url' => '/api/flows/hooks/{token}', 'verb' => 'POST', 'requirements' => ['token' => '[0-9a-f]{32}']],
        // The same address with a path after the token, bound as `request.path` / `request.segments` (flow-parity-mapping-and-webhooks).
        ['name' => 'flowWebhook#receive', 'url' => '/api/flows/hooks/{token}/{path}', 'verb' => 'POST', 'requirements' => ['token' => '[0-9a-f]{32}', 'path' => '.+'], 'postfix' => 'path'],
        // A GET on the same addresses answers the trigger's declared challenge and starts no run (credential-broker-webhook-verification).
        ['name' => 'flowWebhook#challenge', 'url' => '/api/flows/hooks/{token}', 'verb' => 'GET', 'requirements' => ['token' => '[0-9a-f]{32}']],
        ['name' => 'flowWebhook#challenge', 'url' => '/api/flows/hooks/{token}/{path}', 'verb' => 'GET', 'requirements' => ['token' => '[0-9a-f]{32}', 'path' => '.+'], 'postfix' => 'path'],
        ['name' => 'flow#run',     'url' => '/api/flows/{id}/run', 'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        // Try a flow against an object without effect (flow-dry-run): the `flow.update` right.
        ['name' => 'flowDryRun#dryRun', 'url' => '/api/flows/{id}/dry-run', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        // The author's pinned step output on the draft, which the dry run walks with (flow-pins REQ-PIN-003): the `flow.update` right.
        ['name' => 'flowPin#update', 'url' => '/api/flows/{id}/pins', 'verb' => 'PUT', 'requirements' => ['id' => '[^/]+']],
        // BPMN 2.0 interchange. Export is read-guarded and import is
        // flow.create-guarded, both inside the controller; the auth posture is
        // declared there with #[NoAdminRequired] and no CSRF exemption, because
        // both are called by a browser that has a token to send.
        ['name' => 'flow#exportBpmn', 'url' => '/api/flows/{id}/bpmn',  'verb' => 'GET',  'requirements' => ['id' => '[^/]+']],
        ['name' => 'flow#importBpmn', 'url' => '/api/flows/import/bpmn', 'verb' => 'POST'],
        // Take over the runAs declaration of the named flows (flow-runas-redeclare).
        ['name' => 'flowRedeclare#redeclare', 'url' => '/api/flows/redeclare', 'verb' => 'POST'],
        // Portable flows (portable-flows): export as a document, preview an import, import. Administrator
        // only (no NoAdminRequired on FlowTransferController). The literal paths sit above `/api/flows/{id}`
        // so `export` and `import` are never read as a flow id.
        ['name' => 'flowTransfer#export',  'url' => '/api/flows/export',         'verb' => 'GET'],
        ['name' => 'flowTransfer#preview', 'url' => '/api/flows/import/preview', 'verb' => 'POST'],
        ['name' => 'flowTransfer#import',  'url' => '/api/flows/import',         'verb' => 'POST'],
        // DMN 1.3 interchange of stored decision tables (decision-table-dmn-interchange). Export reads and
        // import writes with the caller's RBAC on the decision-tables register; no CSRF exemption.
        ['name' => 'decisionTableInterchange#exportDmn', 'url' => '/api/decision-tables/{id}/dmn', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'decisionTableInterchange#importDmn', 'url' => '/api/decision-tables/import/dmn', 'verb' => 'POST'],

        // Direct node invocation (or-flow-run-node): run ONE named node of a
        // published flow against ONE subject, authorized against that
        // subject via OpenRegister's object-RBAC — deliberately NOT the same
        // `flow.run` right `flow#run` above checks (RN-1, design.md: `flow.run`
        // is subject-blind and adds no safety here). A SEPARATE controller,
        // not `FlowController`, because its authorization shape has nothing
        // in common with the flow CRUD/catalogue endpoints below. `{id}` here
        // is `[^/]+` like every other flow route, so `nodeId` — also
        // `[^/]+` — can never be swallowed by it.
        ['name' => 'flowNodeRun#form', 'url' => '/api/flows/{id}/nodes/{nodeId}/run', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+', 'nodeId' => '[^/]+']],
        ['name' => 'flowNodeRun#run',  'url' => '/api/flows/{id}/nodes/{nodeId}/run', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+', 'nodeId' => '[^/]+']],

        // Lifecycle. Declared BEFORE the bare `{id}` routes for the same reason
        // `{id}/run` is: `id` matches `[^/]+`, so a uuid can never swallow a
        // trailing literal segment, but keeping the specific paths first means
        // a future looser requirement cannot silently start capturing them.
        //
        // The VERSION number is `\d+`, not `[^/]+`. Without that,
        // `/versions/publish` would match `version` with the literal string
        // "publish" and return a 404 for a route that exists.
        // Adoption: the CALLER becomes the owner of a shipped, ownerless flow.
        // A deliberate act with its own verb — `owner` is not an editable field
        // on PUT, so this is the only path from imported to dispatchable.
        ['name' => 'flow#adopt',     'url' => '/api/flows/{id}/adopt',               'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'flow#versions',  'url' => '/api/flows/{id}/versions',            'verb' => 'GET',  'requirements' => ['id' => '[^/]+']],
        ['name' => 'flow#version',   'url' => '/api/flows/{id}/versions/{version}',  'verb' => 'GET',  'requirements' => ['id' => '[^/]+', 'version' => '\d+']],
        ['name' => 'flow#publish',   'url' => '/api/flows/{id}/publish',             'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        // Asked BEFORE publishing: what would the next version be called, and
        // what does this publish take away. A GET, and it changes nothing.
        ['name' => 'flow#versionPreview', 'url' => '/api/flows/{id}/version-preview', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'flow#draft',     'url' => '/api/flows/{id}/draft',               'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'flow#deprecate', 'url' => '/api/flows/{id}/deprecate',           'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        // Workflow progress (tasks-progress-report). Above `/api/flows/{id}`
        // so `progress` is never read as a flow id.
        ['name' => 'flowProgress#index', 'url' => '/api/flows/progress',      'verb' => 'GET'],
        ['name' => 'flowProgress#show',  'url' => '/api/flows/{id}/progress', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        // Flow sharing (shared-credentials-and-flows, group 6). `shared-with-me`
        // is a LITERAL and sits above `/api/flows/{id}` so it is not read as an id.
        ['name' => 'flowShare#sharedWithMe', 'url' => '/api/flows/shared-with-me', 'verb' => 'GET'],
        ['name' => 'flowShare#shares',       'url' => '/api/flows/{id}/shares',    'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'flowShare#updateShares', 'url' => '/api/flows/{id}/shares',    'verb' => 'PUT', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'flow#index',   'url' => '/api/flows',          'verb' => 'GET'],
        ['name' => 'flow#create',  'url' => '/api/flows',          'verb' => 'POST'],
        ['name' => 'flow#show',    'url' => '/api/flows/{id}',     'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'flow#update',  'url' => '/api/flows/{id}',     'verb' => 'PUT',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'flow#destroy', 'url' => '/api/flows/{id}',     'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+']],

        ['name' => 'flowLinks#available', 'url' => '/api/integrations/flow/operations',                       'verb' => 'GET'],
        ['name' => 'flowLinks#index',     'url' => '/api/objects/{register}/{schema}/{id}/flow',              'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'flowLinks#link',      'url' => '/api/objects/{register}/{schema}/{id}/flow',              'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'flowLinks#destroy',   'url' => '/api/objects/{register}/{schema}/{id}/flow/{operationId}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'operationId' => '[0-9]+']],

        // Photos (NC Photos) — Tier-2 link-table API. User-scoped (no
        // admin gate). The specific `/photos/new` (create + link) route
        // MUST precede the wildcard `/photos/{albumId}` unlink route.
        ['name' => 'photoLinks#available',    'url' => '/api/integrations/photos/available',                   'verb' => 'GET'],
        ['name' => 'photoLinks#index',        'url' => '/api/objects/{register}/{schema}/{id}/photos',         'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'photoLinks#createAndLink','url' => '/api/objects/{register}/{schema}/{id}/photos/new',     'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'photoLinks#link',         'url' => '/api/objects/{register}/{schema}/{id}/photos',         'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'photoExif#exif',          'url' => '/api/objects/{register}/{schema}/{id}/photos/{albumId}/files/{fileId}/exif', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+', 'albumId' => '[0-9]+', 'fileId' => '[0-9]+']],
        ['name' => 'photoLinks#destroy',      'url' => '/api/objects/{register}/{schema}/{id}/photos/{albumId}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'albumId' => '[0-9]+']],

        // Collectives (NC Knowledge) — Tier-2 link-table API. User-scoped
        // (no admin gate). The specific `/collectives/new` (create + link)
        // route MUST precede the wildcard `/collectives/{pageId}` unlink
        // route, and the app-global `available`/`list` routes precede the
        // object-scoped routes.
        ['name' => 'collectiveLinks#available',    'url' => '/api/integrations/collectives/available',                  'verb' => 'GET'],
        ['name' => 'collectiveLinks#collectives',  'url' => '/api/integrations/collectives/list',                       'verb' => 'GET'],
        ['name' => 'collectiveLinks#index',        'url' => '/api/objects/{register}/{schema}/{id}/collectives',        'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'collectiveLinks#createAndLink','url' => '/api/objects/{register}/{schema}/{id}/collectives/new',    'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'collectiveLinks#link',         'url' => '/api/objects/{register}/{schema}/{id}/collectives',        'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'collectiveLinks#destroy',      'url' => '/api/objects/{register}/{schema}/{id}/collectives/{pageId}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'pageId' => '[0-9]+']],

        // xWiki (remote, OpenConnector-routed) — Tier-2 link-table API.
        // External: no NC app gate; the OpenConnector `xwiki` source carries
        // credentials. The specific `/xwiki/new` (create + link) route MUST
        // precede the wildcard `/xwiki/{pageRef}` unlink route, and the
        // app-global `available` route precedes the object-scoped routes.
        // pageRef is a url-encoded canonical page reference (`%2F` not `/`),
        // so the `[^/]+` requirement matches the whole segment.
        ['name' => 'xwikiLinks#available',    'url' => '/api/integrations/xwiki/available',                  'verb' => 'GET'],
        ['name' => 'xwikiLinks#search',       'url' => '/api/integrations/xwiki/search',                     'verb' => 'GET'],
        ['name' => 'xwikiLinks#index',        'url' => '/api/objects/{register}/{schema}/{id}/xwiki',        'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'xwikiLinks#createAndLink','url' => '/api/objects/{register}/{schema}/{id}/xwiki/new',    'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'xwikiLinks#link',         'url' => '/api/objects/{register}/{schema}/{id}/xwiki',        'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'xwikiLinks#destroy',      'url' => '/api/objects/{register}/{schema}/{id}/xwiki/{pageRef}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'pageRef' => '[^/]+']],

        // KvK + OpenCorporates company lookup (external, OpenConnector-routed)
        // — read-only, object-independent company-lookup leaves. No NC app
        // gate; the OpenConnector `kvk` / `opencorporates` sources carry the
        // base URL + API key. Unconfigured/down → 503 with details.cause.
        // @spec openspec/specs/integration-company-lookup/spec.md#requirement-kvk-company-lookup
        ['name' => 'companyLookup#kvkCompany',           'url' => '/api/integrations/kvk/company',            'verb' => 'GET'],
        ['name' => 'companyLookup#kvkSearch',            'url' => '/api/integrations/kvk/search',             'verb' => 'GET'],
        // @spec openspec/specs/integration-company-lookup/spec.md#requirement-opencorporates-company-search
        ['name' => 'companyLookup#openCorporatesSearch', 'url' => '/api/integrations/opencorporates/search',  'verb' => 'GET'],
        // BRP HaalCentraal person lookup (external, OpenConnector-routed) —
        // read-only, object-independent person-lookup leaf. No NC app gate; the
        // OpenConnector `brp-haalcentraal` source carries the base URL + OAuth2
        // client_credentials secret + PKIoverheid mutual-TLS client certificate
        // (both applied natively by CallService). Unconfigured/down → 503 with
        // details.cause. The BSN travels in the request body only, never logged.
        // @spec openspec/specs/integration-person-lookup/spec.md#requirement-brp-person-lookup-relays-wet-brp-audit-metadata
        ['name' => 'personLookup#brpPerson',             'url' => '/api/integrations/brp/person',             'verb' => 'GET'],
        // Outbound-messaging dispatch (external, OpenConnector-routed) —
        // side-effecting send leaf. No NC app gate; the OpenConnector
        // cmcom-sms / messagebird-sms / twilio-sms (SMS) and
        // whatsapp-cloud-api / whatsapp-bsp (WhatsApp) sources carry the base
        // URL + provider credential. The consuming app (pipelinq) composes the
        // vendor-shaped body + path and owns all orchestration (provider
        // selection, STOP opt-out, template-approval, 24h session, dedupe,
        // delivery-status); this leaf only POSTs the message. Unconfigured/down
        // → 503 with details.cause.
        // @spec openspec/specs/integration-message-dispatch/spec.md#requirement-outbound-messaging-send-endpoints
        ['name' => 'messageDispatch#smsSend',            'url' => '/api/integrations/sms/send',               'verb' => 'POST'],
        ['name' => 'messageDispatch#whatsappSend',       'url' => '/api/integrations/whatsapp/send',          'verb' => 'POST'],
        ['name' => 'messageDispatch#emailSend',          'url' => '/api/integrations/email/send',             'verb' => 'POST'],
        // Cospend (NC Costs) — Tier-2 link-table API. User-scoped (no
        // admin gate). The specific `/cospend/new` (create + link) route
        // MUST precede the wildcard `/cospend/{entryId}` unlink route, and
        // the app-global `available` route precedes the object-scoped
        // routes. The link POST handles BOTH project and bill rows
        // (discriminated by a `billId`/`entryType` in the body).
        ['name' => 'cospendLinks#available',    'url' => '/api/integrations/cospend/available',                  'verb' => 'GET'],
        ['name' => 'cospendLinks#index',        'url' => '/api/objects/{register}/{schema}/{id}/cospend',        'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'cospendLinks#createAndLink','url' => '/api/objects/{register}/{schema}/{id}/cospend/new',    'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'cospendLinks#link',         'url' => '/api/objects/{register}/{schema}/{id}/cospend',        'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'cospendLinks#destroy',      'url' => '/api/objects/{register}/{schema}/{id}/cospend/{entryId}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'entryId' => '[0-9]+']],

        // OpenProject (external / OpenConnector-routed) — Tier-2 link-table
        // API. The picker source `available` is reached through the
        // OpenConnector `openproject` source. The specific
        // `/openproject/new` (create + link) route MUST precede the
        // wildcard `/openproject/{wpId}` unlink route, and the app-global
        // `available` route precedes the object-scoped routes.
        ['name' => 'openProjectLinks#available',    'url' => '/api/integrations/openproject/available',                  'verb' => 'GET'],
        ['name' => 'openProjectLinks#index',        'url' => '/api/objects/{register}/{schema}/{id}/openproject',        'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'openProjectLinks#createAndLink','url' => '/api/objects/{register}/{schema}/{id}/openproject/new',    'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'openProjectLinks#link',         'url' => '/api/objects/{register}/{schema}/{id}/openproject',        'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'openProjectLinks#destroy',      'url' => '/api/objects/{register}/{schema}/{id}/openproject/{wpId}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'wpId' => '[0-9]+']],

        // Maps (NC Maps / Location) — Tier-2 link-table API. User-scoped
        // (no admin gate). The specific `/maps/new` (create + link) route
        // MUST precede the wildcard `/maps/{favoriteId}` unlink route.
        ['name' => 'mapLinks#available',    'url' => '/api/integrations/maps/available',                       'verb' => 'GET'],
        ['name' => 'mapLinks#index',        'url' => '/api/objects/{register}/{schema}/{id}/maps',             'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'mapLinks#createAndLink','url' => '/api/objects/{register}/{schema}/{id}/maps/new',         'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'mapLinks#link',         'url' => '/api/objects/{register}/{schema}/{id}/maps',             'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'mapLinks#destroy',      'url' => '/api/objects/{register}/{schema}/{id}/maps/{favoriteId}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'favoriteId' => '[0-9]+']],

        // Time-tracker (NC TimeManager) — Tier-2 link-table API. User-scoped
        // (no admin gate). The leaf slug is `time-tracker` (hyphen); the NC
        // app id is `timemanager`. The specific `/time-tracker/new` (create +
        // link client) route MUST precede the wildcard
        // `/time-tracker/{entryId}` unlink route, and the app-global
        // `available` route precedes the object-scoped routes. entryId is a
        // TimeManager uuid (not numeric), so it matches `[^/]+`.
        ['name' => 'timeTrackerLinks#available',    'url' => '/api/integrations/time-tracker/available',                    'verb' => 'GET'],
        ['name' => 'timeTrackerLinks#index',        'url' => '/api/objects/{register}/{schema}/{id}/time-tracker',          'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        // @spec openspec/specs/integration-time-tracker/spec.md
        ['name' => 'timeTrackerLinks#captureTime',  'url' => '/api/objects/{register}/{schema}/{id}/time-tracker/time',     'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'timeTrackerLinks#createAndLink','url' => '/api/objects/{register}/{schema}/{id}/time-tracker/new',      'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        // {objectId}, not {id}: the body's `id` names the TimeManager entry, and a JSON body overrides a route parameter of the same name (#1913).
        ['name' => 'timeTrackerLinks#link',         'url' => '/api/objects/{register}/{schema}/{objectId}/time-tracker',    'verb' => 'POST',   'requirements' => ['objectId' => '[^/]+']],
        ['name' => 'timeTrackerLinks#destroy',      'url' => '/api/objects/{register}/{schema}/{id}/time-tracker/{entryId}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'entryId' => '[^/]+']],

        // Analytics (NC Analytics) — Tier-2 link-table API. User-scoped
        // (no admin gate). The specific `/analytics/new` (create + link)
        // route MUST precede the wildcard `/analytics/{reportId}` unlink
        // route, and the app-global `available` picker route MUST precede
        // the per-object wildcard routes.
        // @spec openspec/specs/generic-integrations/spec.md#requirement-object-scoped-integration-link-rest-contract
        ['name' => 'analyticsLinks#available',    'url' => '/api/integrations/analytics/available',                  'verb' => 'GET'],
        ['name' => 'analyticsLinks#index',        'url' => '/api/objects/{register}/{schema}/{id}/analytics',        'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'analyticsLinks#createAndLink','url' => '/api/objects/{register}/{schema}/{id}/analytics/new',    'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'analyticsLinks#link',         'url' => '/api/objects/{register}/{schema}/{id}/analytics',        'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'analyticsLinks#destroy',      'url' => '/api/objects/{register}/{schema}/{id}/analytics/{reportId}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'reportId' => '[0-9]+']],

        // Analytics page-level series — leaf-foundation render surface.
        // A leaf (procest SLA dashboard) registers a pre-computed series
        // (labels + datasets); the render layer fetches it as a chart
        // widget. RBAC-scoped inside AnalyticsSeriesService.
        // @spec openspec/specs/integration-leaf-foundation/spec.md#requirement-register-a-page-level-analytics-series
        ['name' => 'analyticsSeries#register', 'url' => '/api/integrations/analytics/series',              'verb' => 'POST'],
        // @spec openspec/specs/integration-leaf-foundation/spec.md#requirement-fetch-a-page-level-analytics-series-rbac-scoped
        ['name' => 'analyticsSeries#fetch',    'url' => '/api/integrations/analytics/series/{seriesKey}',  'verb' => 'GET',  'requirements' => ['seriesKey' => '[^/]+']],

        // Maps page-level overview — multi-object "cases on map" render
        // surface (procest issue #112). register declares a `map` page
        // widget; points queries the RBAC-scoped marker set for a
        // register/schema. RBAC enforced inside MapsOverviewService via the
        // canonical OR read path (_rbac:true for non-admins, fail-closed).
        // @spec openspec/specs/integration-maps-overview/spec.md#requirement-register-a-page-level-map-overview-widget
        ['name' => 'mapsOverview#register', 'url' => '/api/integrations/maps/overviews',                            'verb' => 'POST'],
        // @spec openspec/specs/integration-maps-overview/spec.md#requirement-query-the-map-marker-point-set-rbac-scoped
        ['name' => 'mapsOverview#points',   'url' => '/api/integrations/maps/overviews/{register}/{schema}/points', 'verb' => 'GET', 'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+']],

        // Public "track your case" token resolve — anonymous, RBAC-scoped
        // public-safe object view minted via the Shares integration
        // provider. Fails closed (404) on unknown/revoked/expired tokens.
        // @spec openspec/specs/integration-leaf-foundation/spec.md#requirement-resolve-a-public-case-token-rbac-respecting
        ['name' => 'caseToken#resolve', 'url' => '/api/public/case-tokens/{token}', 'verb' => 'GET', 'requirements' => ['token' => '[^/]+']],

        // Object dates as a calendar feed. The public endpoint carries no
        // session, so it is reachable without one, but the calendar it answers
        // is generated as the principal the token names and holds exactly what
        // that principal may list. An unknown, revoked or expired token gets
        // the same 404 as any other.
        // @spec openspec/specs/calendar-provider/spec.md
        ['name' => 'calendarFeed#feed', 'url' => '/api/public/calendar-feeds/{token}.ics', 'verb' => 'GET', 'requirements' => ['token' => '[^/.]+']],
        ['name' => 'calendarFeed#index', 'url' => '/api/calendar-feeds', 'verb' => 'GET'],
        ['name' => 'calendarFeed#mint', 'url' => '/api/calendar-feeds', 'verb' => 'POST'],
        ['name' => 'calendarFeed#revoke', 'url' => '/api/calendar-feeds/{id}', 'verb' => 'DELETE', 'requirements' => ['id' => '\\d+']],
        [
            'name' => 'calendarFeed#attendeeResponses',
            'url' => '/api/objects/{id}/attendee-responses',
            'verb' => 'GET',
            'requirements' => ['id' => '[^/]+'],
        ],
        [
            'name' => 'calendarFeed#recordAttendeeResponse',
            'url' => '/api/objects/{id}/attendee-responses',
            'verb' => 'POST',
            'requirements' => ['id' => '[^/]+'],
        ],

        // Access links (access-by-link-not-by-account). A scoped, expiring link
        // that opens one object, view or file for somebody with no account. The
        // four `/api/public/links/` endpoints carry no session: the link row is
        // the whole access decision, and it resolves a principal that is the
        // link itself. An unknown, revoked, switched-off or expired anchor all
        // answer the same 404. The four owner endpoints mint, list, switch off
        // and revoke, and each is scoped to the principal that minted the link.
        // Distinct from `objectShareLink#show` above, which resolves a CORE
        // Files share token on the object's folder: that one is read-only,
        // declares no capability set, requires no expiry and attributes nothing.
        // @spec openspec/specs/public-access-links/spec.md
        ['name' => 'accessLink#open', 'url' => '/api/public/links/{anchor}', 'verb' => 'GET', 'requirements' => ['anchor' => '[A-Za-z0-9]+']],
        [
            'name' => 'accessLink#comment',
            'url' => '/api/public/links/{anchor}/comments',
            'verb' => 'POST',
            'requirements' => ['anchor' => '[A-Za-z0-9]+'],
        ],
        [
            'name' => 'accessLink#upload',
            'url' => '/api/public/links/{anchor}/files',
            'verb' => 'POST',
            'requirements' => ['anchor' => '[A-Za-z0-9]+'],
        ],
        // An `edit` link's journey: prefilled read and the change of its record.
        ['name' => 'accessLinkJourney#show', 'url' => '/api/public/links/{anchor}/journey', 'verb' => 'GET', 'requirements' => ['anchor' => '[A-Za-z0-9]+']],
        ['name' => 'accessLinkJourney#submit', 'url' => '/api/public/links/{anchor}/journey', 'verb' => 'POST', 'requirements' => ['anchor' => '[A-Za-z0-9]+']],
        // The file a file link names, streamed to its holder (access-by-link 7.7).
        ['name' => 'accessLink#download', 'url' => '/api/public/links/{anchor}/download', 'verb' => 'GET', 'requirements' => ['anchor' => '[A-Za-z0-9]+']],
        // The page a holder lands on (#4061): renders what the link opens for a
        // person, reading the holder endpoints above; it decides nothing itself.
        ['name' => 'accessLinkPage#show', 'url' => '/links/{anchor}', 'verb' => 'GET', 'requirements' => ['anchor' => '[A-Za-z0-9]+']],
        ['name' => 'accessLink#index', 'url' => '/api/access-links', 'verb' => 'GET'],
        ['name' => 'accessLink#mint', 'url' => '/api/access-links', 'verb' => 'POST'],
        ['name' => 'accessLink#update', 'url' => '/api/access-links/{id}', 'verb' => 'PUT', 'requirements' => ['id' => '\\d+']],
        ['name' => 'accessLink#revoke', 'url' => '/api/access-links/{id}', 'verb' => 'DELETE', 'requirements' => ['id' => '\\d+']],

        // Vocabulary (skos-concept-registers) — public read-only SKOS concept
        // resolution over the bundled `vocabulary` register. Query-param based
        // (uri/scheme values are full URIs, unsafe as path segments). 404
        // standard error shape on unknown uri/scheme/notation (SKOS-004).
        // @spec openspec/specs/skos-concept-registers/spec.md#skos-004
        ['name' => 'vocabulary#resolveByUri', 'url' => '/api/vocabulary/concept', 'verb' => 'GET'],
        ['name' => 'vocabulary#resolveByNotation', 'url' => '/api/vocabulary/concept/notation', 'verb' => 'GET'],
        ['name' => 'vocabulary#listConcepts', 'url' => '/api/vocabulary/concepts', 'verb' => 'GET'],

        // Code-list options for one schema property, as a flat list or as a
        // tree, narrowed by the context in play and by each value's validity
        // window. A retired value is absent here and still resolves through
        // the three routes above, which is the whole point of retiring
        // rather than deleting (REQ-CLH-001, REQ-CLH-002).
        // @spec openspec/specs/skos-concept-registers/spec.md
        ['name' => 'vocabulary#propertyOptions', 'url' => '/api/vocabulary/options', 'verb' => 'GET'],

        // Activity — Tier-2 read-only API. NC Activity entries are
        // core-generated (no link/create/delete verbs); this surface
        // only filters + cursor-paginates the entries linked to an OR
        // object via the `[or:{uuid}]` marker in `activity.subject`
        // (wave-5.3 MarkerLookupTrait carve-out, preserved). The
        // app-global `types`/`actors` dropdown routes MUST precede the
        // per-object wildcard route so they aren't grabbed as register
        // slugs.
        // @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
        ['name' => 'activityLinks#types',  'url' => '/api/integrations/activity/types',                  'verb' => 'GET'],
        ['name' => 'activityLinks#actors', 'url' => '/api/integrations/activity/actors',                 'verb' => 'GET'],
        ['name' => 'activityLinks#index',  'url' => '/api/objects/{register}/{schema}/{id}/activity',    'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        // The merged feed of one object (audit trail + Activity rows, kind
        // chips, reads toggle, range) that nextcloud-vue's CnActivityTab reads,
        // and the CSV export of the rows it has on screen.
        // @spec openspec/specs/integration-activity/spec.md#requirement-the-merged-feed-is-a-tab-and-a-widget-surface
        ['name' => 'activityFeed#index',   'url' => '/api/objects/{register}/{schema}/{id}/activity-feed',        'verb' => 'GET',  'requirements' => ['id' => '[^/]+']],
        ['name' => 'activityFeed#export',  'url' => '/api/objects/{register}/{schema}/{id}/activity-feed/export', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],

        // Forms — Tier-2 link-table API. Specific routes (`/new`, `/submissions/{id}`)
        // MUST precede the wildcard `{formId}` route so they aren't grabbed as
        // formId='new' / formId='submissions'. Available-forms picker is app-global.
        [
            'name' => 'formLinks#available',
            'url'  => '/api/integrations/forms/available',
            'verb' => 'GET',
        ],
        [
            'name'         => 'formLinks#index',
            'url'          => '/api/objects/{register}/{schema}/{id}/forms',
            'verb'         => 'GET',
            'requirements' => ['id' => '[^/]+'],
        ],
        [
            'name'         => 'formLinks#create',
            'url'          => '/api/objects/{register}/{schema}/{id}/forms/new',
            'verb'         => 'POST',
            'requirements' => ['id' => '[^/]+'],
        ],
        [
            'name'         => 'formLinks#link',
            'url'          => '/api/objects/{register}/{schema}/{id}/forms',
            'verb'         => 'POST',
            'requirements' => ['id' => '[^/]+'],
        ],
        [
            'name'         => 'formLinks#destroySubmission',
            'url'          => '/api/objects/{register}/{schema}/{id}/forms/{formId}/submissions/{submissionId}',
            'verb'         => 'DELETE',
            'requirements' => [
                'id'           => '[^/]+',
                'formId'       => '[0-9]+',
                'submissionId' => '[0-9]+',
            ],
        ],
        [
            'name'         => 'formLinks#destroyForm',
            'url'          => '/api/objects/{register}/{schema}/{id}/forms/{formId}',
            'verb'         => 'DELETE',
            'requirements' => ['id' => '[^/]+', 'formId' => '[0-9]+'],
        ],

        // Unified relations endpoint — aggregates emails/contacts/calendar/deck for an object.
        ['name' => 'relations#index', 'url' => '/api/objects/{register}/{schema}/{id}/relations',          'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],

        // Linked-entity-types — generic per-{type} link API (mail / event / contact / deck).
        ['name' => 'linkedEntity#addObjectLink',    'url' => '/api/objects/{uuid}/_{type}',           'verb' => 'POST',   'requirements' => ['uuid' => '[^/]+', 'type' => '[a-z]+']],
        ['name' => 'linkedEntity#removeObjectLink', 'url' => '/api/objects/{uuid}/_{type}/{entityId}','verb' => 'DELETE', 'requirements' => ['uuid' => '[^/]+', 'type' => '[a-z]+', 'entityId' => '.+']],
        ['name' => 'linkedEntity#addRegisterLink',  'url' => '/api/registers/{uuid}/_{type}',         'verb' => 'POST',   'requirements' => ['uuid' => '[^/]+', 'type' => '[a-z]+']],
        ['name' => 'linkedEntity#addSchemaLink',    'url' => '/api/schemas/{uuid}/_{type}',           'verb' => 'POST',   'requirements' => ['uuid' => '[^/]+', 'type' => '[a-z]+']],

        // TMLO metadata export endpoints (declarative archival metadata per Dutch TMLO standard).
        ['name' => 'tmlo#summary',      'url' => '/api/tmlo/{register}/{schema}/summary',                'verb' => 'GET'],
        ['name' => 'tmlo#exportSingle', 'url' => '/api/tmlo/{register}/{schema}/{id}/export',            'verb' => 'GET',  'requirements' => ['id' => '[^/]+']],
        ['name' => 'tmlo#exportBatch',  'url' => '/api/tmlo/{register}/{schema}/export',                 'verb' => 'GET'],

        // FileSidebar — list OR objects connected to a Files entry + show extraction state.
        ['name' => 'fileSidebar#getObjectsForFile',    'url' => '/api/files/{fileId}/objects',           'verb' => 'GET',  'requirements' => ['fileId' => '[0-9]+']],
        ['name' => 'fileSidebar#getExtractionStatus',  'url' => '/api/files/{fileId}/extraction-status', 'verb' => 'GET',  'requirements' => ['fileId' => '[0-9]+']],
        ['name' => 'fileSidebar#getThread',            'url' => '/api/files/{fileId}/thread',            'verb' => 'GET',  'requirements' => ['fileId' => '[0-9]+']],
        // Inbound message viewer: remote references held until the reader allows them (REQ-IHC-004).
        ['name' => 'inboundMessage#show',              'url' => '/api/files/{fileId}/message',                'verb' => 'GET',  'requirements' => ['fileId' => '[0-9]+']],
        ['name' => 'inboundMessage#frame',             'url' => '/api/files/{fileId}/message/frame',          'verb' => 'GET',  'requirements' => ['fileId' => '[0-9]+']],
        ['name' => 'inboundMessage#allowRemote',       'url' => '/api/files/{fileId}/message/remote-content', 'verb' => 'POST', 'requirements' => ['fileId' => '[0-9]+']],

        // Action registry CRUD + utilities.

        ['name' => 'objects#index', 'url' => '/api/objects/{register}/{schema}', 'verb' => 'GET'],

        ['name' => 'geo#geoSearch', 'url' => '/api/objects/{register}/{schema}/geo-search', 'verb' => 'POST'],
        ['name' => 'geo#geoJson', 'url' => '/api/geo/{register}/{schema}/geojson', 'verb' => 'GET'],
        ['name' => 'geo#wfs', 'url' => '/api/geo/{register}/{schema}/wfs', 'verb' => 'GET'],
        ['name' => 'objects#geocode', 'url' => '/api/geo/geocode', 'verb' => 'GET'],

        ['name' => 'objects#create', 'url' => '/api/objects/{register}/{schema}', 'verb' => 'POST'],
        // BEFORE objects#postPatch (POST /{register}/{schema}/{id}), which would read `validate` as an id.
        ['name' => 'objects#validateSample', 'url' => '/api/objects/{register}/{schema}/validate', 'verb' => 'POST'],
        // Re-derive the calculated fields of a selection (recompute-and-reindex-on-demand).
        ['name' => 'recompute#recompute', 'url' => '/api/objects/{register}/{schema}/recompute', 'verb' => 'POST'],
        // Decision 179 (ADR-117): a form submits into its destination object.
        ['name' => 'forms#validate', 'url' => '/api/forms/validate', 'verb' => 'POST'],
        ['name' => 'forms#submit', 'url' => '/api/forms/{formId}/submit', 'verb' => 'POST'],
        ['name' => 'forms#upload', 'url' => '/api/forms/{formId}/uploads', 'verb' => 'POST'],
        ['name' => 'forms#draft', 'url' => '/api/forms/{formId}/draft', 'verb' => 'POST'],
        // Journey runs (or-form-and-journey-registry): public and throttled; a saved run is the filer's or the resume token's draft.
        ['name' => 'journeyRun#start', 'url' => '/api/journeys/{journeyId}/runs', 'verb' => 'POST'],
        ['name' => 'journeyRun#answer', 'url' => '/api/journeys/{journeyId}/runs/answer', 'verb' => 'POST'],
        ['name' => 'journeyRun#save', 'url' => '/api/journeys/{journeyId}/runs/save', 'verb' => 'POST'],
        ['name' => 'journeyRun#resume', 'url' => '/api/journeys/{journeyId}/runs/resume', 'verb' => 'GET'],
        // A form open to visitors without an account (`access: anonymous`), on a page that needs no account.
        ['name' => 'publicFormPage#show', 'url' => '/forms/{formId}', 'verb' => 'GET'],
        ['name' => 'objectExport#export', 'url' => '/api/objects/{register}/{schema}/export', 'verb' => 'GET'],
        // One record as a PDF (export-pdf-house-style task 2.4): its readable fields, the export right checked first.
        ['name' => 'recordPdf#show', 'url' => '/api/objects/{register}/{schema}/{id}/pdf', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        // The reporting aggregation (rapportage-bi-export): literal, so before objects#show.
        ['name' => 'aggregation#report', 'url' => '/api/objects/{register}/{schema}/aggregate', 'verb' => 'GET'],
        // Chart labels and series over the same report (rapportage-bi-export): literal, so before objects#show.
        ['name' => 'aggregation#chart', 'url' => '/api/objects/{register}/{schema}/chart', 'verb' => 'GET'],
        // Period-over-period comparison of one metric (rapportage-bi-export).
        ['name' => 'aggregation#compare', 'url' => '/api/reports/compare', 'verb' => 'GET'],
        // rapportage-bi-export: one aggregation across registers (total and
        // per register, or a count series per register); RBAC per pair.
        ['name' => 'crossRegisterReport#aggregate', 'url' => '/api/reports/aggregate', 'verb' => 'GET'],
        // rapportage-bi-export: OData v4 for BI tools (service document, $metadata, one entity set per pair).
        ['name' => 'oData#service', 'url' => '/api/odata', 'verb' => 'GET'],
        ['name' => 'oData#metadata', 'url' => '/api/odata/$metadata', 'verb' => 'GET'],
        ['name' => 'oData#entitySet', 'url' => '/api/odata/{register}/{schema}', 'verb' => 'GET'],
        // BEFORE objects#show, because `{id}` matches `[^/]+` and a route with
        // a longer path must be declared first or the generic one swallows it.
        // Address an object by its schema's declared identity. BEFORE objects#show for the same reason.
        ['name' => 'objects#showByKey', 'url' => '/api/objects/{register}/{schema}/by-key', 'verb' => 'GET'],
        ['name' => 'objects#updateByKey', 'url' => '/api/objects/{register}/{schema}/by-key', 'verb' => 'PUT'],
        ['name' => 'objects#patchByKey', 'url' => '/api/objects/{register}/{schema}/by-key', 'verb' => 'PATCH'],
        ['name' => 'objects#destroyByKey', 'url' => '/api/objects/{register}/{schema}/by-key', 'verb' => 'DELETE'],
        ['name' => 'objects#referenceOptions', 'url' => '/api/objects/{register}/{schema}/{id}/reference-options', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'objects#show', 'url' => '/api/objects/{register}/{schema}/{id}', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'objects#update', 'url' => '/api/objects/{register}/{schema}/{id}', 'verb' => 'PUT', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'objects#patch', 'url' => '/api/objects/{register}/{schema}/{id}', 'verb' => 'PATCH', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'objects#postPatch', 'url' => '/api/objects/{register}/{schema}/{id}', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'objects#destroy', 'url' => '/api/objects/{register}/{schema}/{id}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'objects#canDelete', 'url' => '/api/objects/{register}/{schema}/{id}/can-delete', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'objects#merge', 'url' => '/api/objects/{register}/{schema}/{id}/merge', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'objects#migrate', 'url' => '/api/migrate', 'verb' => 'POST'],
        // Relations.
        ['name' => 'objects#contracts', 'url' => '/api/objects/{register}/{schema}/{id}/contracts', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'objects#uses',      'url' => '/api/objects/{register}/{schema}/{id}/uses',      'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'objects#used',      'url' => '/api/objects/{register}/{schema}/{id}/used',      'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        // The reverse view: which records reference this object, grouped by schema,
        // each with its title, its status and when it last changed (REQ-OHC-001).
        [
            'name' => 'objects#referencedBy',
            'url' => '/api/objects/{register}/{schema}/{id}/referenced-by',
            'verb' => 'GET',
            'requirements' => ['id' => '[^/]+'],
        ],
        // The record's own map features plus the ones it inherits from what it
        // references, each naming the relation it arrived through (REQ-OHC-006).
        [
            'name' => 'objects#geoFeatures',
            'url' => '/api/objects/{register}/{schema}/{id}/geo-features',
            'verb' => 'GET',
            'requirements' => ['id' => '[^/]+'],
        ],
        ['name' => 'auditTrail#objectLogs', 'url' => '/api/objects/{register}/{schema}/{id}/logs',      'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        // Relation rows and the relation graph (relation-types-with-inverses).
        // The stored rows are the links no $ref property can hold: a split's
        // provenance, what a child inherited, an address outside the product,
        // and a reference somebody wrote in prose. `uses` and `used` above
        // still answer for the $ref relations; these answer for the rest, and
        // the graph unions both.
        ['name' => 'objectRelations#index',       'url' => '/api/objects/{register}/{schema}/{id}/relation-rows',              'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'objectRelations#addLink',     'url' => '/api/objects/{register}/{schema}/{id}/relation-rows',              'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'objectRelations#removeLink',  'url' => '/api/objects/{register}/{schema}/{id}/relation-rows/{relationId}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'relationId' => '[^/]+']],
        ['name' => 'objectRelations#removeReferences', 'url' => '/api/objects/{register}/{schema}/{id}/relation-references/{anchor}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'anchor' => '[^/]+']],
        ['name' => 'objectRelations#derive',      'url' => '/api/objects/{register}/{schema}/{id}/derive',                     'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'objectRelations#graph',       'url' => '/api/objects/{register}/{schema}/{id}/graph',                      'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'objectRelations#affected',    'url' => '/api/objects/{register}/{schema}/{id}/affected',                   'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        // several-legal-entities-in-one-instance (REQ-SLE-002): move an object graph to another organisation, previewed first.
        ['name' => 'objectTransfer#preview', 'url' => '/api/objects/{register}/{schema}/{id}/transfer/preview', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'objectTransfer#run', 'url' => '/api/objects/{register}/{schema}/{id}/transfer', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'objectRelations#tree',        'url' => '/api/objects/{register}/{schema}/{id}/tree',                       'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'objectRelations#exportGraph', 'url' => '/api/objects/{register}/{schema}/{id}/graph/export',               'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        // Locks.
            // Whether a row exists in other registers, and nothing about the
            // row (cross-register-existence-query). NOT a search with fields
            // removed: the answer is assembled from named values, so a schema
            // that grows a property grows nothing here. ONE segment, so it
            // cannot collide with the two-segment `{register}/{schema}` create
            // route that shares the verb: `exists` is never read as a register
            // name, because there is no schema segment behind it to match.
        ['name' => 'objects#exists', 'url' => '/api/objects/exists', 'verb' => 'POST'],
            // Who has this object open (object-presence). A heartbeat, not a
            // connection: notify_push says nothing about who is looking at
            // what, so the client beats every 30 s and the server stops
            // believing it after 90. Every one of the three goes through the
            // object's OWN read authorisation, so presence can never tell a
            // caller that an object exists when they may not read it.
        ['name' => 'objects#presenceBeat',   'url' => '/api/objects/{register}/{schema}/{id}/presence', 'verb' => 'PUT',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'objects#presenceDepart', 'url' => '/api/objects/{register}/{schema}/{id}/presence', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+']],
            // A closing tab can only send a beacon, which is always a POST. The
            // client marks it `?_method=DELETE`; Nextcloud does not read that
            // marker, so without this route every beacon answered 405 and the
            // closed tab lingered for a whole window. The method refuses a POST
            // that does not carry the marker.
        ['name' => 'objects#presenceDepartByBeacon', 'url' => '/api/objects/{register}/{schema}/{id}/presence', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'objects#presenceList',   'url' => '/api/objects/{register}/{schema}/{id}/presence', 'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
            // Move an object to another register and schema, keeping its uuid
            // and everything keyed on it (identity-survives-a-move). NOT a
            // copy: a second uuid would orphan the audit trail, the versions,
            // the files, the notes, the watchers, the favourites, the presence
            // and the timers, silently, which is what closing and refiling
            // does today.
        ['name' => 'objects#move', 'url' => '/api/objects/{register}/{schema}/{id}/move', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        // A copy is a new identity with its own trail (records-copy-with-links).
        ['name' => 'objects#copy', 'url' => '/api/objects/{register}/{schema}/{id}/copy', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'objects#lock', 'url' => '/api/objects/{register}/{schema}/{id}/lock', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'objects#unlock', 'url' => '/api/objects/{register}/{schema}/{id}/unlock', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
            // An administrator breaking another holder's lock (user or flow run):
            // audited as lock.broken with the displaced holder and run. Admin only.
        ['name' => 'objects#breakLock', 'url' => '/api/objects/{register}/{schema}/{id}/lock/break', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
            // 🔴 THE SAME RELEASE, REACHED BY DELETING THE LOCK. A lock is a
            // resource at `/lock`, and DELETE is the verb a client reaches for;
            // `@conduction/nextcloud-vue`'s `useObjectLock.release()` sent
            // exactly this until nextcloud-vue#1202 changed it to POST
            // `/unlock`, because this app declared no DELETE and every release
            // 404ed. The composable reads a 404 as "already released;
            // idempotent" and returned WITHOUT A WORD, so every release in
            // every app on that library succeeded loudly and freed nothing.
            //
            // Declaring it costs one line and one route, and it turns that 404
            // into a fact about the object (see `unlock()`: not locked) rather
            // than a fact about the router. Consumers pinned to 3.2.0 or older
            // start working; consumers on the fix keep using POST `/unlock`.
            // One controller method answers both, so the two verbs cannot drift.
        ['name' => 'objects#unlock', 'url' => '/api/objects/{register}/{schema}/{id}/lock', 'verb' => 'DELETE', 'postfix' => 'delete', 'requirements' => ['id' => '[^/]+']],
        // Archive and freeze (object-archive-state). DELETE undoes POST on the
        // same url, which is what makes restore the obvious opposite of
        // archive; a second `/unarchive` url would read as a third state.
        // Neither verb needs `delete` on the object — archiving is not a step
        // towards deletion (openregister ADR-010).
        ['name' => 'objectState#archive', 'url' => '/api/objects/{register}/{schema}/{id}/archive', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'objectState#unarchive', 'url' => '/api/objects/{register}/{schema}/{id}/archive', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'objectState#freeze', 'url' => '/api/objects/{register}/{schema}/{id}/freeze', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'objectState#unfreeze', 'url' => '/api/objects/{register}/{schema}/{id}/freeze', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+']],
        // Correcting a mis-registered value. Its own url rather than a flag on
        // PATCH, because a correction is its own act: it needs the
        // `object.correct` right and a reason, and it lands in the trail as a
        // correction. A flag on the ordinary update would be a flag somebody
        // forgets, and then the answer to "which of these were corrections" is
        // wrong in the quiet direction.
        ['name' => 'corrections#correct', 'url' => '/api/objects/{register}/{schema}/{id}/correct', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        // Registry subscriptions (registry-subscriptions, finding B22).
        ['name' => 'registrySubscription#subscribe', 'url' => '/api/objects/{register}/{schema}/{id}/registry-subscription', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'registrySubscription#unsubscribe', 'url' => '/api/objects/{register}/{schema}/{id}/registry-subscription', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+']],
        // The connector's inbound update, one route per registry id.
        ['name' => 'registryUpdates#update', 'url' => '/api/registry/{registry}/updates', 'verb' => 'POST'],
        // Bulk Operations.
        // Record import (administrators only): propose a column mapping for an uploaded
        // file, then import it with the confirmed mapping through the streaming save.
        ['name' => 'recordImport#mapping', 'url' => '/api/record-import/{register}/{schema}/mapping', 'verb' => 'POST'],
        ['name' => 'recordImport#progress', 'url' => '/api/record-import/progress/{token}', 'verb' => 'GET'],
        ['name' => 'recordImport#dryRun', 'url' => '/api/record-import/{register}/{schema}/dry-run', 'verb' => 'POST'],
        ['name' => 'recordImport#import', 'url' => '/api/record-import/{register}/{schema}', 'verb' => 'POST'],
        ['name' => 'bulk#save', 'url' => '/api/bulk/{register}/{schema}/save', 'verb' => 'POST'],
        ['name' => 'bulk#delete', 'url' => '/api/bulk/{register}/{schema}/delete', 'verb' => 'POST'],
        ['name' => 'bulk#deleteSchema', 'url' => '/api/bulk/{register}/{schema}/delete-schema', 'verb' => 'POST'],
        ['name' => 'bulk#deleteSchemaObjects', 'url' => '/api/bulk/{register}/{schema}/delete-objects', 'verb' => 'POST'],
        ['name' => 'bulk#deleteRegister', 'url' => '/api/bulk/{register}/delete-register', 'verb' => 'POST'],
        ['name' => 'bulk#runSchemaValidation', 'url' => '/api/bulk/schema/{schema}/validate', 'verb' => 'POST'],
        // Bulk action jobs — a bulk act as one previewed, cancellable job.
        // The static routes come before the parameterised {id} ones.
        ['name' => 'bulkJobs#actions', 'url' => '/api/bulk-actions', 'verb' => 'GET'],
        ['name' => 'bulkJobs#index', 'url' => '/api/bulk-jobs', 'verb' => 'GET'],
        ['name' => 'bulkJobs#create', 'url' => '/api/bulk-jobs', 'verb' => 'POST'],
        ['name' => 'bulkJobs#show', 'url' => '/api/bulk-jobs/{id}', 'verb' => 'GET', 'requirements' => ['id' => '\\d+']],
        ['name' => 'bulkJobs#members', 'url' => '/api/bulk-jobs/{id}/members', 'verb' => 'GET', 'requirements' => ['id' => '\\d+']],
        ['name' => 'bulkJobs#download', 'url' => '/api/bulk-jobs/{id}/download', 'verb' => 'GET', 'requirements' => ['id' => '\\d+']],
        ['name' => 'bulkJobs#commit', 'url' => '/api/bulk-jobs/{id}/commit', 'verb' => 'POST', 'requirements' => ['id' => '\\d+']],
        ['name' => 'bulkJobs#cancel', 'url' => '/api/bulk-jobs/{id}/cancel', 'verb' => 'POST', 'requirements' => ['id' => '\\d+']],
        ['name' => 'bulkJobs#retry', 'url' => '/api/bulk-jobs/{id}/retry', 'verb' => 'POST', 'requirements' => ['id' => '\\d+']],
        ['name' => 'bulkJobs#reverse', 'url' => '/api/bulk-jobs/{id}/reverse', 'verb' => 'POST', 'requirements' => ['id' => '\\d+']],
        // Pause and resume — a hold that keeps the cursor, against cancel,
        // which throws it away. The operations console drives both.
        ['name' => 'bulkJobs#pause', 'url' => '/api/bulk-jobs/{id}/pause', 'verb' => 'POST', 'requirements' => ['id' => '\\d+']],
        ['name' => 'bulkJobs#resume', 'url' => '/api/bulk-jobs/{id}/resume', 'verb' => 'POST', 'requirements' => ['id' => '\\d+']],
        // Operations console — one read over what the instance is doing:
        // the panes with their counts, the job pane's rows with the verbs
        // each row allows, and the rules engine's recent runs. Administrators
        // only, and by the middleware: no method here carries
        // #[NoAdminRequired], so a non-administrator is rejected before the
        // controller is constructed. The acting verbs stay on the resources
        // that own them (bulkJobs#pause / #resume / #retry / #cancel).
        ['name' => 'operationsConsole#index', 'url' => '/api/operations/console', 'verb' => 'GET'],
        ['name' => 'operationsConsole#jobs', 'url' => '/api/operations/jobs', 'verb' => 'GET'],
        ['name' => 'operationsConsole#ruleRuns', 'url' => '/api/operations/rule-runs', 'verb' => 'GET'],
        // The run history and the acts over it. Run now, the schedule, the
        // repair and maintenance mode are writes, so they carry no
        // #[NoCSRFRequired] and are refused without a token.
        ['name' => 'operationsConsole#runs', 'url' => '/api/operations/runs', 'verb' => 'GET'],
        ['name' => 'operationsConsole#runNow', 'url' => '/api/operations/run-now', 'verb' => 'POST'],
        ['name' => 'operationsConsole#schedule', 'url' => '/api/operations/schedule', 'verb' => 'GET'],
        ['name' => 'operationsConsole#schedule', 'url' => '/api/operations/schedule', 'verb' => 'PUT', 'postfix' => 'administer'],
        ['name' => 'operationsConsole#alerts', 'url' => '/api/operations/alerts', 'verb' => 'GET'],
        ['name' => 'operationsConsole#administerAlerts', 'url' => '/api/operations/alerts', 'verb' => 'PUT'],
        ['name' => 'operationsConsistency#consistency', 'url' => '/api/operations/consistency', 'verb' => 'GET'],
        ['name' => 'operationsConsistency#repairPlan', 'url' => '/api/operations/repair-plan', 'verb' => 'GET'],
        ['name' => 'operationsConsistency#repair', 'url' => '/api/operations/repair', 'verb' => 'POST'],
        ['name' => 'operationsMaintenance#maintenance', 'url' => '/api/operations/maintenance', 'verb' => 'GET'],
        ['name' => 'operationsMaintenance#maintenance', 'url' => '/api/operations/maintenance', 'verb' => 'POST', 'postfix' => 'enter'],
        ['name' => 'operationsMaintenance#maintenance', 'url' => '/api/operations/maintenance', 'verb' => 'DELETE', 'postfix' => 'leave'],
        ['name' => 'operationsMaintenance#supportBundle', 'url' => '/api/operations/support-bundle', 'verb' => 'GET'],
        ['name' => 'operationsMaintenance#facts', 'url' => '/api/operations/facts', 'verb' => 'GET'],
        ['name' => 'operationsReindex#reindex', 'url' => '/api/operations/reindex', 'verb' => 'POST'],
        ['name' => 'operationsQuery#run', 'url' => '/api/operations/query', 'verb' => 'POST'],
        ['name' => 'operationsQuery#export', 'url' => '/api/operations/query/export', 'verb' => 'POST'],
        // Dependency breakers (operate-load-shedding D-7): administrator-only.
        ['name' => 'operationsDependencies#index', 'url' => '/api/operations/dependencies', 'verb' => 'GET'],
        ['name' => 'operationsDependencies#reset', 'url' => '/api/operations/dependencies/{key}/reset', 'verb' => 'POST', 'requirements' => ['key' => '[^/]+']],
        // Import preview and conflict policy — an import says what it would
        // create, update, skip and refuse before it writes anything.
        // The static routes come before the parameterised {id} ones.
        ['name' => 'qualityAudit#index', 'url' => '/api/quality-audits', 'verb' => 'GET'],
        ['name' => 'qualityAudit#create', 'url' => '/api/quality-audits', 'verb' => 'POST'],
        ['name' => 'qualityAudit#show', 'url' => '/api/quality-audits/{id}', 'verb' => 'GET', 'requirements' => ['id' => '\\d+']],
        ['name' => 'qualityAudit#update', 'url' => '/api/quality-audits/{id}', 'verb' => 'PUT', 'requirements' => ['id' => '\\d+']],
        ['name' => 'qualityAudit#destroy', 'url' => '/api/quality-audits/{id}', 'verb' => 'DELETE', 'requirements' => ['id' => '\\d+']],
        ['name' => 'qualityAudit#run', 'url' => '/api/quality-audits/{id}/run', 'verb' => 'POST', 'requirements' => ['id' => '\\d+']],
        ['name' => 'qualityAudit#runs', 'url' => '/api/quality-audits/{id}/runs', 'verb' => 'GET', 'requirements' => ['id' => '\\d+']],
        ['name' => 'qualityAudit#failures', 'url' => '/api/quality-audit-runs/{id}/failures', 'verb' => 'GET', 'requirements' => ['id' => '\\d+']],
        ['name' => 'qualityAudit#failuresCsv', 'url' => '/api/quality-audit-runs/{id}/failures.csv', 'verb' => 'GET', 'requirements' => ['id' => '\\d+']],
        ['name' => 'importPreview#policies', 'url' => '/api/import-previews/policies', 'verb' => 'GET'],
        ['name' => 'importPreview#index', 'url' => '/api/import-previews', 'verb' => 'GET'],
        ['name' => 'importPreview#create', 'url' => '/api/import-previews', 'verb' => 'POST'],
        // A whole base export: read it and propose the register it becomes; writes nothing (REQ-IPC-006).
        ['name' => 'importPreview#proposeBase', 'url' => '/api/import-previews/base', 'verb' => 'POST'],
        ['name' => 'importPreview#confirmBase', 'url' => '/api/import-previews/base/confirm', 'verb' => 'POST'],
        ['name' => 'importPreview#rollbackBase', 'url' => '/api/import-previews/base/{id}/rollback', 'verb' => 'POST', 'requirements' => ['id' => '\\d+']],
        ['name' => 'instanceSet#serialise', 'url' => '/api/instance-sets', 'verb' => 'POST'],
        ['name' => 'instanceSet#load', 'url' => '/api/instance-sets/load', 'verb' => 'POST'],
        ['name' => 'instanceSet#download', 'url' => '/api/instance-sets/{id}', 'verb' => 'GET', 'requirements' => ['id' => '\\d+']],
        ['name' => 'importPreview#show', 'url' => '/api/import-previews/{id}', 'verb' => 'GET', 'requirements' => ['id' => '\\d+']],
        ['name' => 'importPreview#rows', 'url' => '/api/import-previews/{id}/rows', 'verb' => 'GET', 'requirements' => ['id' => '\\d+']],
        ['name' => 'importPreview#failed', 'url' => '/api/import-previews/{id}/failed', 'verb' => 'GET', 'requirements' => ['id' => '\\d+']],
        ['name' => 'importPreview#commit', 'url' => '/api/import-previews/{id}/commit', 'verb' => 'POST', 'requirements' => ['id' => '\\d+']],
        // Audit Trails — specific routes MUST come before parameterized {id} routes.
        ['name' => 'auditTrail#objects', 'url' => '/api/objects/{register}/{schema}/{id}/audit-trails', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'auditTrail#index', 'url' => '/api/audit-trails', 'verb' => 'GET'],
        // The scoped sibling of index(). Open to any signed-in user and narrower
        // on purpose: only the entries of objects the caller may read, and
        // without the session/request/ip columns. Declared ABOVE `show`, whose
        // `{id}` requirement is `[^/]+` and would otherwise swallow the word
        // `readable` as an audit-trail id.
        ['name' => 'auditTrail#readable', 'url' => '/api/audit-trails/readable', 'verb' => 'GET'],
        ['name' => 'auditTrail#statistics', 'url' => '/api/audit-trails/statistics', 'verb' => 'GET'],
        ['name' => 'auditTrail#export', 'url' => '/api/audit-trails/export', 'verb' => 'GET'],
        ['name' => 'auditTrail#verify', 'url' => '/api/audit-trails/verify', 'verb' => 'GET'],
        ['name' => 'auditTrail#integrity', 'url' => '/api/audit-trails/integrity', 'verb' => 'GET'],
        ['name' => 'auditTrail#processingActivities', 'url' => '/api/audit-trails/processing-activities', 'verb' => 'GET'],
        ['name' => 'auditTrail#subjectAuditTrail', 'url' => '/api/audit-trails/subject-lookup', 'verb' => 'GET'],
        ['name' => 'auditTrail#clearAll', 'url' => '/api/audit-trails/clear-all', 'verb' => 'DELETE'],
        ['name' => 'auditTrail#show', 'url' => '/api/audit-trails/{id}', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'auditTrail#update', 'url' => '/api/audit-trails/{id}', 'verb' => 'PUT', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'auditTrail#destroy', 'url' => '/api/audit-trails/{id}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'auditTrail#destroyMultiple', 'url' => '/api/audit-trails', 'verb' => 'DELETE'],
        // Audit Query (v2) — unified, cross-app query/export of audit-entry
        // objects (e.g. procest's aiAuditEntry, parafering's paraferingAuditEntry).
        // Distinct from Audit Trails above (OR's own object-mutation log);
        // this queries app-defined audit-entry OBJECTS via ObjectService.
        // /export MUST come before the (paramless) query route is irrelevant
        // here since both are static paths, but kept in the same specific-first
        // order as the audit-trails block above for consistency.
        ['name' => 'auditQuery#export', 'url' => '/api/v2/audit/export', 'verb' => 'GET'],
        ['name' => 'auditQuery#query', 'url' => '/api/v2/audit', 'verb' => 'GET'],
        // Notification History — read-only audit trail of every dispatch.
        ['name' => 'notificationHistory#index', 'url' => '/api/notification-history', 'verb' => 'GET'],
        // Automation run records (automation-run-records): notification and lifecycle-action outcomes, by key prefix.
        ['name' => 'automationRecords#index', 'url' => '/api/automation-records', 'verb' => 'GET'],
        // The same records in the consuming-app shape (a-consuming-app-reads-what-a-notification-and-a-lifecycle-action-did).
        ['name' => 'automationRecords#outcomes', 'url' => '/api/automation-outcomes', 'verb' => 'GET'],
        // The bell's own verbs (`object-read-state`). A snooze postpones a
        // notice, an archive takes it out without claiming it was read, and a
        // thread is marked read as a whole. Each is scoped to the caller's own
        // notices inside NotificationClearingService, never by the route.
        [
            'name' => 'notificationHistory#snooze',
            'url' => '/api/notification-history/{id}/snooze',
            'verb' => 'PUT',
            'requirements' => ['id' => '\\d+'],
        ],
        [
            'name' => 'notificationHistory#archive',
            'url' => '/api/notification-history/{id}/archive',
            'verb' => 'PUT',
            'requirements' => ['id' => '\\d+'],
        ],
        ['name' => 'notificationHistory#markThreadRead', 'url' => '/api/notification-history/thread/read', 'verb' => 'PUT'],
        // Notification Subscriptions — DEPRECATED per-user (register, schema) opt-in surface.
        // Superseded by override-only Notification Preferences below; kept during the deprecation window.
        ['name' => 'notificationSubscriptions#index',   'url' => '/api/notification-subscriptions', 'verb' => 'GET'],
        ['name' => 'notificationSubscriptions#create',  'url' => '/api/notification-subscriptions', 'verb' => 'POST'],
        ['name' => 'notificationSubscriptions#destroy', 'url' => '/api/notification-subscriptions', 'verb' => 'DELETE'],
        // Notification Preferences — override-only, per-(schema, notification) user preferences.
        ['name' => 'notificationPreferences#index',  'url' => '/api/notification-preferences', 'verb' => 'GET'],
        ['name' => 'notificationPreferences#update', 'url' => '/api/notification-preferences', 'verb' => 'PUT'],
        // What one recipient gets for one kind, and which layer decided it: an
        // administrator's read of another person's preferences (REQ-NKF-003).
        // Which notification rules reached nobody (a-rule-that-reaches-nobody-says-so 3.2); administrators only.
        ['name' => 'notificationRuleReach#index', 'url' => '/api/notification-rule-reach', 'verb' => 'GET'],
        ['name' => 'notificationRecipientAnswer#show', 'url' => '/api/notification-preferences/recipient-answer', 'verb' => 'GET'],
        // Notification Templates — the shipped text per platform event, the
        // events that have none, and an administrator's edit of either.
        ['name' => 'notificationTemplates#index',  'url' => '/api/notification-templates', 'verb' => 'GET'],
        ['name' => 'notificationTemplates#gaps',   'url' => '/api/notification-templates/gaps', 'verb' => 'GET'],
        ['name' => 'notificationTemplates#update', 'url' => '/api/notification-templates/{event}', 'verb' => 'PUT'],
        // Notification Broadcasts — one administered message to every user.
        // The active read and the acknowledge act on the caller's own receipt
        // and are open to any signed-in user; the rest is administrators only.
        ['name' => 'notificationBroadcast#index',   'url' => '/api/notification-broadcasts', 'verb' => 'GET'],
        ['name' => 'notificationBroadcast#create',  'url' => '/api/notification-broadcasts', 'verb' => 'POST'],
        ['name' => 'notificationBroadcast#active',  'url' => '/api/notification-broadcasts/active', 'verb' => 'GET'],
        [
            'name' => 'notificationBroadcast#acknowledge',
            'url' => '/api/notification-broadcasts/{uuid}/acknowledge',
            'verb' => 'POST',
        ],
        ['name' => 'notificationBroadcast#destroy', 'url' => '/api/notification-broadcasts/{uuid}', 'verb' => 'DELETE'],
        // Notification Group Preferences — the team's layer between the schema
        // default and each member's own value. Writing requires administering
        // the named group; reading is open to its members.
        ['name' => 'notificationGroupPreferences#index',  'url' => '/api/notification-group-preferences', 'verb' => 'GET'],
        ['name' => 'notificationGroupPreferences#update', 'url' => '/api/notification-group-preferences', 'verb' => 'PUT'],
        // Notification Delivery Window — override-only, per-user quiet-hours preference.
        ['name' => 'notificationDeliveryWindow#index',  'url' => '/api/notification-delivery-window', 'verb' => 'GET'],
        ['name' => 'notificationDeliveryWindow#update', 'url' => '/api/notification-delivery-window', 'verb' => 'PUT'],
        // Search Trails - specific routes first, then general ones.
        ['name' => 'searchTrail#index', 'url' => '/api/search-trails', 'verb' => 'GET'],
        ['name' => 'searchTrail#statistics', 'url' => '/api/search-trails/statistics', 'verb' => 'GET'],
        ['name' => 'searchTrail#popularTerms', 'url' => '/api/search-trails/popular-terms', 'verb' => 'GET'],
        ['name' => 'searchTrail#activity', 'url' => '/api/search-trails/activity', 'verb' => 'GET'],
        ['name' => 'searchTrail#registerSchemaStats', 'url' => '/api/search-trails/register-schema-stats', 'verb' => 'GET'],
        ['name' => 'searchTrail#userAgentStats', 'url' => '/api/search-trails/user-agent-stats', 'verb' => 'GET'],
        ['name' => 'searchTrail#panels', 'url' => '/api/search-trails/panels', 'verb' => 'GET'],
        ['name' => 'searchTrail#export', 'url' => '/api/search-trails/export', 'verb' => 'GET'],
        ['name' => 'searchTrail#cleanup', 'url' => '/api/search-trails/cleanup', 'verb' => 'POST'],
        ['name' => 'searchTrail#destroyMultiple', 'url' => '/api/search-trails', 'verb' => 'DELETE'],
        ['name' => 'searchTrail#clearAll', 'url' => '/api/search-trails/clear-all', 'verb' => 'DELETE'],
        ['name' => 'searchTrail#show', 'url' => '/api/search-trails/{id}', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'searchTrail#destroy', 'url' => '/api/search-trails/{id}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+']],
        // Deleted Objects.
        ['name' => 'deleted#index', 'url' => '/api/deleted', 'verb' => 'GET'],
        ['name' => 'deleted#statistics', 'url' => '/api/deleted/statistics', 'verb' => 'GET'],
        ['name' => 'deleted#topDeleters', 'url' => '/api/deleted/top-deleters', 'verb' => 'GET'],
        ['name' => 'deleted#restore', 'url' => '/api/deleted/{id}/restore', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'deleted#restoreMultiple', 'url' => '/api/deleted/restore', 'verb' => 'POST'],
        [
            'name' => 'deleted#restorePreview',
            'url' => '/api/deleted/{id}/restore-preview',
            'verb' => 'GET',
            'requirements' => ['id' => '[^/]+'],
        ],
        [
            'name' => 'deletedDestruction#destructionPreview',
            'url' => '/api/deleted/{id}/destruction-preview',
            'verb' => 'GET',
            'requirements' => ['id' => '[^/]+'],
        ],
        ['name' => 'deletedDestruction#destructionRecord', 'url' => '/api/deleted/{id}/destruction', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'deletedDestruction#destroy', 'url' => '/api/deleted/{id}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'deletedDestruction#destroyMultiple', 'url' => '/api/deleted', 'verb' => 'DELETE'],
        // Revert.
        ['name' => 'revert#revert', 'url' => '/api/objects/{register}/{schema}/{id}/revert', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],

        // Files operations under objects.
		['name' => 'files#create', 'url' => '/api/objects/{register}/{schema}/{id}/files', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
		['name' => 'files#save', 'url' => '/api/objects/{register}/{schema}/{id}/files/save', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
		// Files leaf: attach a file the caller already has in Files ("Add to object").
		['name' => 'files#attach', 'url' => '/api/objects/{register}/{schema}/{id}/files/attach', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
		// Talk: save a conversation to the object as a text file ("Save chat to object").
		['name' => 'files#saveChat', 'url' => '/api/objects/{register}/{schema}/{id}/files/chat', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
		['name' => 'files#index', 'url' => '/api/objects/{register}/{schema}/{id}/files', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'files#show', 'url' => '/api/objects/{register}/{schema}/{id}/files/{fileId}', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+', 'fileId' => '\d+']],
        ['name' => 'objectFilesArchive#downloadFiles', 'url' => '/api/objects/{register}/{schema}/{id}/files/download', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
		['name' => 'files#createMultipart', 'url' => '/api/objects/{register}/{schema}/{id}/files-multipart', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
		// Uploads in parts with resume and a completeness check (large-file-handling, REQ-LFH-002/003).
		['name' => 'chunkedUpload#open', 'url' => '/api/objects/{register}/{schema}/{id}/uploads', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
		['name' => 'chunkedUpload#part', 'url' => '/api/objects/{register}/{schema}/{id}/uploads/{uploadId}/parts/{n}', 'verb' => 'PUT', 'requirements' => ['id' => '[^/]+', 'uploadId' => '[0-9a-f-]{36}', 'n' => '\\d+']],
		['name' => 'chunkedUpload#status', 'url' => '/api/objects/{register}/{schema}/{id}/uploads/{uploadId}', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+', 'uploadId' => '[0-9a-f-]{36}']],
		['name' => 'chunkedUpload#complete', 'url' => '/api/objects/{register}/{schema}/{id}/uploads/{uploadId}/complete', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+', 'uploadId' => '[0-9a-f-]{36}']],
		// Legacy camelCase address of the same upload, kept so existing clients keep working.
		['name' => 'files#createMultipart', 'url' => '/api/objects/{register}/{schema}/{id}/filesMultipart', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+'], 'postfix' => 'legacy'],
		['name' => 'files#update', 'url' => '/api/objects/{register}/{schema}/{id}/files/{fileId}', 'verb' => 'PUT', 'requirements' => ['id' => '[^/]+', 'fileId' => '\d+']],
		['name' => 'files#delete', 'url' => '/api/objects/{register}/{schema}/{id}/files/{fileId}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'fileId' => '\d+']],
		// File-actions (rename / copy / move / versions / lock / batch / preview / labels).
		['name' => 'files#rename',         'url' => '/api/objects/{register}/{schema}/{id}/files/{fileId}/rename',                       'verb' => 'PUT',  'requirements' => ['id' => '[^/]+', 'fileId' => '\d+']],
		['name' => 'files#copy',           'url' => '/api/objects/{register}/{schema}/{id}/files/{fileId}/copy',                         'verb' => 'POST', 'requirements' => ['id' => '[^/]+', 'fileId' => '\d+']],
		['name' => 'files#move',           'url' => '/api/objects/{register}/{schema}/{id}/files/{fileId}/move',                         'verb' => 'POST', 'requirements' => ['id' => '[^/]+', 'fileId' => '\d+']],
		['name' => 'files#listVersions',   'url' => '/api/objects/{register}/{schema}/{id}/files/{fileId}/versions',                     'verb' => 'GET',  'requirements' => ['id' => '[^/]+', 'fileId' => '\d+']],
		['name' => 'files#restoreVersion', 'url' => '/api/objects/{register}/{schema}/{id}/files/{fileId}/versions/{versionId}/restore', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+', 'fileId' => '\d+', 'versionId' => '[^/]+']],
		['name' => 'files#lock',           'url' => '/api/objects/{register}/{schema}/{id}/files/{fileId}/lock',                         'verb' => 'POST', 'requirements' => ['id' => '[^/]+', 'fileId' => '\d+']],
		['name' => 'files#unlock',         'url' => '/api/objects/{register}/{schema}/{id}/files/{fileId}/unlock',                       'verb' => 'POST', 'requirements' => ['id' => '[^/]+', 'fileId' => '\d+']],
		['name' => 'files#batch',          'url' => '/api/objects/{register}/{schema}/{id}/files/batch',                                 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
		['name' => 'files#preview',        'url' => '/api/objects/{register}/{schema}/{id}/files/{fileId}/preview',                      'verb' => 'GET',  'requirements' => ['id' => '[^/]+', 'fileId' => '\d+']],
		['name' => 'files#updateLabels',   'url' => '/api/objects/{register}/{schema}/{id}/files/{fileId}/labels',                       'verb' => 'PUT',  'requirements' => ['id' => '[^/]+', 'fileId' => '\d+']],
		// Description and category had NO surface before this: only labels did,
		// which is why the gap was easy to miss. `file-actions` specifies all three.
		['name' => 'files#updateMetadata', 'url' => '/api/objects/{register}/{schema}/{id}/files/{fileId}/metadata', 'verb' => 'PUT',  'requirements' => ['id' => '[^/]+', 'fileId' => '\d+']],
		// The whole dossier's file metadata in one save. It cannot be mistaken
		// for the per-file url above it: that one requires `fileId` to be
		// digits, and `metadata` is not.
		['name' => 'files#saveMetadataForm', 'url' => '/api/objects/{register}/{schema}/{id}/files/metadata', 'verb' => 'PUT', 'requirements' => ['id' => '[^/]+']],

        // Direct file access by ID (authenticated).
        ['name' => 'files#downloadById', 'url' => '/api/files/{fileId}/download', 'verb' => 'GET', 'requirements' => ['fileId' => '\d+']],
        // Whether a published file still matches its sealed digest (published-file-digest REQ-PFD-002).
        ['name' => 'files#verifyDigest', 'url' => '/api/files/{fileId}/digest/verify', 'verb' => 'GET', 'requirements' => ['fileId' => '\d+']],
		['name' => 'files#office', 'url' => '/api/objects/{register}/{schema}/{id}/files/{fileId}/office', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+', 'fileId' => '\d+']],
		['name' => 'files#officePage', 'url' => '/office/{register}/{schema}/{id}/{fileId}', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+', 'fileId' => '\d+']],
		// An object's folder for the files browser, subfolders included, through
		// the object's rule instead of WebDAV (object-folder-in-files-browser).
		['name' => 'objectFolder#index',   'url' => '/api/objects/{register}/{schema}/{id}/folder',          'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
		['name' => 'objectFolder#create',  'url' => '/api/objects/{register}/{schema}/{id}/folder',          'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
		['name' => 'objectFolder#upload',  'url' => '/api/objects/{register}/{schema}/{id}/folder/upload',   'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
		['name' => 'objectFolder#rename',  'url' => '/api/objects/{register}/{schema}/{id}/folder/{nodeId}', 'verb' => 'PUT',    'requirements' => ['id' => '[^/]+', 'nodeId' => '\d+']],
		['name' => 'objectFolder#destroy', 'url' => '/api/objects/{register}/{schema}/{id}/folder/{nodeId}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'nodeId' => '\d+']],

        // Tasks: user-scoped listing (all CalDAV VTODOs for current user).
        ['name' => 'tasks#allUserTasks', 'url' => '/api/tasks', 'verb' => 'GET'],
        ['name' => 'tasks#updateUserTask', 'url' => '/api/tasks/{uid}', 'verb' => 'PATCH', 'requirements' => ['uid' => '[^/]+']],

        // Tasks operations under objects (CalDAV VTODO wrapper).
        ['name' => 'tasks#index', 'url' => '/api/objects/{register}/{schema}/{id}/tasks', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'tasks#create', 'url' => '/api/objects/{register}/{schema}/{id}/tasks', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'tasks#update', 'url' => '/api/objects/{register}/{schema}/{id}/tasks/{taskId}', 'verb' => 'PUT', 'requirements' => ['id' => '[^/]+', 'taskId' => '[^/]+']],
        ['name' => 'tasks#destroy', 'url' => '/api/objects/{register}/{schema}/{id}/tasks/{taskId}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'taskId' => '[^/]+']],

        // Notes operations under objects (Nextcloud Comments wrapper).
        ['name' => 'notes#index', 'url' => '/api/objects/{register}/{schema}/{id}/notes', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'notes#create', 'url' => '/api/objects/{register}/{schema}/{id}/notes', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'notes#update', 'url' => '/api/objects/{register}/{schema}/{id}/notes/{noteId}', 'verb' => 'PUT', 'requirements' => ['id' => '[^/]+', 'noteId' => '[^/]+']],
        [
            'name' => 'notes#patch',
            'url' => '/api/objects/{register}/{schema}/{id}/notes/{noteId}',
            'verb' => 'PATCH',
            'requirements' => ['id' => '[^/]+', 'noteId' => '[^/]+'],
        ],
        [
            'name' => 'notes#versions',
            'url' => '/api/objects/{register}/{schema}/{id}/notes/{noteId}/versions',
            'verb' => 'GET',
            'requirements' => ['id' => '[^/]+', 'noteId' => '[^/]+'],
        ],
        ['name' => 'notes#destroy', 'url' => '/api/objects/{register}/{schema}/{id}/notes/{noteId}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'noteId' => '[^/]+']],
        ['name' => 'notes#lock', 'url' => '/api/objects/{register}/{schema}/{id}/notes/{noteId}/lock', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+', 'noteId' => '[^/]+']],
        ['name' => 'notes#journal', 'url' => '/api/objects/{register}/{schema}/{id}/notes-journal', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],

        // Timeline entries under objects: the entry as a record, with its
        // kind, its fields, the pin, the follow-up and the raw inbound
        // source. All #[NoAdminRequired] with a per-object RBAC guard in the
        // method body (ADR-005/016/029); CSRF stays enabled on the writes.
        // Messages bound to an object: list, and cancel a scheduled one
        // (send-at-on-the-messaging-leaf). #[NoAdminRequired] with the object
        // resolved under the caller's read access in the method body; cancel
        // also checks author or `update`. CSRF stays enabled on the cancel.
        [
            'name' => 'scheduledMessages#index',
            'url' => '/api/objects/{register}/{schema}/{id}/messages',
            'verb' => 'GET',
            'requirements' => ['id' => '[^/]+'],
        ],
        [
            'name' => 'scheduledMessages#cancel',
            'url' => '/api/objects/{register}/{schema}/{id}/messages/{messageId}/cancel',
            'verb' => 'POST',
            'requirements' => ['id' => '[^/]+', 'messageId' => '[0-9]+'],
        ],
        [
            'name' => 'timelineEntries#index',
            'url' => '/api/objects/{register}/{schema}/{id}/timeline',
            'verb' => 'GET',
            'requirements' => ['id' => '[^/]+'],
        ],
        [
            'name' => 'timelineEntries#create',
            'url' => '/api/objects/{register}/{schema}/{id}/timeline',
            'verb' => 'POST',
            'requirements' => ['id' => '[^/]+'],
        ],
        [
            'name' => 'timelineEntries#show',
            'url' => '/api/objects/{register}/{schema}/{id}/timeline/{entryId}',
            'verb' => 'GET',
            'requirements' => ['id' => '[^/]+', 'entryId' => '[^/]+'],
        ],
        [
            'name' => 'timelineEntries#update',
            'url' => '/api/objects/{register}/{schema}/{id}/timeline/{entryId}',
            'verb' => 'PATCH',
            'requirements' => ['id' => '[^/]+', 'entryId' => '[^/]+'],
        ],
        // A record closed to new entries and notes (object-archive-state C29.4); DELETE reopens it.
        ['name' => 'timelineClosure#show',   'url' => '/api/objects/{register}/{schema}/{id}/entries-closure', 'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
        ['name' => 'timelineClosure#close',  'url' => '/api/objects/{register}/{schema}/{id}/entries-closure', 'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
        ['name' => 'timelineClosure#reopen', 'url' => '/api/objects/{register}/{schema}/{id}/entries-closure', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+']],
        [
            'name' => 'timelineEntries#source',
            'url' => '/api/objects/{register}/{schema}/{id}/timeline/{entryId}/source',
            'verb' => 'GET',
            'requirements' => ['id' => '[^/]+', 'entryId' => '[^/]+'],
        ],

        // The cross-object entry search: the Woo path. Static, because it
        // spans every object the caller may read rather than one of them.
        ['name' => 'timelineEntries#searchEntries', 'url' => '/api/timeline/search', 'verb' => 'GET'],

        // The three administered declarations behind the timeline. Reading
        // them is open to any authenticated caller, because a handler writing
        // an entry needs the list; declaring and withdrawing are admin-only.
        ['name' => 'timelineAdmin#kinds', 'url' => '/api/timeline/kinds', 'verb' => 'GET'],
        ['name' => 'timelineAdmin#declareKind', 'url' => '/api/timeline/kinds', 'verb' => 'POST'],
        ['name' => 'timelineAdmin#withdrawKind', 'url' => '/api/timeline/kinds/{slug}', 'verb' => 'DELETE', 'requirements' => ['slug' => '[^/]+']],
        ['name' => 'timelineAdmin#patterns', 'url' => '/api/timeline/reference-patterns', 'verb' => 'GET'],
        ['name' => 'timelineAdmin#declarePattern', 'url' => '/api/timeline/reference-patterns', 'verb' => 'POST'],
        [
            'name' => 'timelineAdmin#withdrawPattern',
            'url' => '/api/timeline/reference-patterns/{slug}',
            'verb' => 'DELETE',
            'requirements' => ['slug' => '[^/]+'],
        ],
        ['name' => 'timelineAdmin#textBlocks', 'url' => '/api/timeline/text-blocks', 'verb' => 'GET'],
        ['name' => 'timelineAdmin#declareTextBlock', 'url' => '/api/timeline/text-blocks', 'verb' => 'POST'],
        [
            'name' => 'timelineAdmin#withdrawTextBlock',
            'url' => '/api/timeline/text-blocks/{slug}',
            'verb' => 'DELETE',
            'requirements' => ['slug' => '[^/]+'],
        ],

        // Semantic-object handoff engine (ADR-051): availability + execute.
        // Both #[NoAdminRequired] with a per-object RBAC guard in the method
        // body (ADR-005/016/029); CSRF stays enabled on the POST.
        ['name' => 'handoff#availability', 'url' => '/api/objects/{register}/{schema}/{id}/handoffs', 'verb' => 'GET', 'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+']],
        ['name' => 'handoff#execute', 'url' => '/api/objects/{register}/{schema}/{id}/handoffs/{handoffId}', 'verb' => 'POST', 'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+', 'handoffId' => '[^/]+']],

        // Schemas.
        // Cross-app semantic reference discovery (ADR-048): resolve a canonical
        // semantic-type URI to the installed provider schema. Static path,
        // registered before the `{id}` schema routes so it is not shadowed.
        ['name' => 'schemas#resolveByImplements', 'url' => '/api/schemas/resolve-by-implements', 'verb' => 'GET'],
        // JSON-AST calculations (computed-values-by-json-ast): the operator
        // catalogue an expression builder is generated from, and the dry run
        // that evaluates a declaration before the schema is saved. Static
        // paths, registered before the `{id}` schema routes so they are not
        // shadowed. Both #[NoAdminRequired]; the dry run's object lookup is
        // RBAC- and tenancy-scoped, which is its per-object guard (ADR-005/016).
        ['name' => 'calculations#operators', 'url' => '/api/schemas/calculation-operators', 'verb' => 'GET'],
        ['name' => 'calculations#evaluate', 'url' => '/api/schemas/calculation-evaluate', 'verb' => 'POST'],
        // The rules engine's operator surface (rules-engine-operability). The
        // inventory is derived from the schema on every read, so it is a read
        // of configuration and is admin-only; the vocabulary is a static table
        // with nothing per-instance in it and is open to any signed-in caller,
        // as the operator catalogue beside it already is. A derived rule id
        // carries colons, which are legal unescaped in a path segment, so every
        // `ruleId` requirement is `[^/]+`.
        ['name' => 'rules#vocabulary', 'url' => '/api/rules/vocabulary', 'verb' => 'GET'],
        ['name' => 'rules#runs', 'url' => '/api/rules/{ruleId}/runs', 'verb' => 'GET', 'requirements' => ['ruleId' => '[^/]+']],
        ['name' => 'rules#index', 'url' => '/api/schemas/{schema}/rules', 'verb' => 'GET', 'requirements' => ['schema' => '[^/]+']],
        ['name' => 'rules#setEnabled', 'url' => '/api/schemas/{schema}/rules/{ruleId}', 'verb' => 'PATCH', 'requirements' => ['schema' => '[^/]+', 'ruleId' => '[^/]+']],
        ['name' => 'rules#evaluate', 'url' => '/api/schemas/{schema}/rules/{ruleId}/evaluate', 'verb' => 'POST', 'requirements' => ['schema' => '[^/]+', 'ruleId' => '[^/]+']],
        [
            'name' => 'rules#replay',
            'url' => '/api/schemas/{schema}/rules/{ruleId}/replay',
            'verb' => 'POST',
            'requirements' => ['schema' => '[^/]+', 'ruleId' => '[^/]+'],
        ],

        // The property vocabulary: what a property may be, published so an
        // editor is generated from it instead of retyped per app. Literal
        // paths, registered before the `{id}` schema routes so they are not
        // shadowed. Both #[NoAdminRequired]; the vocabulary reaches no data at
        // all, and the narrowing read lists schemas through the RBAC- and
        // tenancy-scoped mapper (ADR-005/016).
        ['name' => 'propertyVocabulary#index', 'url' => '/api/schemas/property-vocabulary', 'verb' => 'GET'],
        ['name' => 'propertyVocabulary#extendingForms', 'url' => '/api/schemas/extending-forms', 'verb' => 'GET'],
        ['name' => 'schemas#upload', 'url' => '/api/schemas/upload', 'verb' => 'POST'],
        ['name' => 'schemas#uploadUpdate', 'url' => '/api/schemas/{id}/upload', 'verb' => 'PUT', 'requirements' => ['id' => '[^/]+']],
        // A draft is saved with PUT /api/schemas/{id}?draft=true; these publish or discard it (modelling-schema-draft).
        ['name' => 'schemas#publishDraft', 'url' => '/api/schemas/{id}/draft/publish', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'schemas#discardDraft', 'url' => '/api/schemas/{id}/draft', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'schemas#download', 'url' => '/api/schemas/{id}/download', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'schemas#related', 'url' => '/api/schemas/{id}/related', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'schemas#changes', 'url' => '/api/schemas/{id}/changes', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],
        ['name' => 'registers#changes', 'url' => '/api/registers/{id}/changes', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],
        // The list surface a schema declares: columns and search fields, so a
        // generic surface renders any object type without a page of its own.
        [
            'name' => 'schemas#listPresentation',
            'url' => '/api/schemas/{id}/list-presentation',
            'verb' => 'GET',
            'requirements' => ['id' => '[^/]+'],
        ],
        ['name' => 'schemas#stats', 'url' => '/api/schemas/{id}/stats', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'shapes#slice', 'url' => '/api/schemas/{id}/shacl/shapes/{shape}', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'schemas#indexes', 'url' => '/api/schemas/{id}/indexes', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'schemas#explore', 'url' => '/api/schemas/{id}/explore', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'schemas#updateFromExploration', 'url' => '/api/schemas/{id}/update-from-exploration', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        // Schema versioning & object migration (schema-versioning-and-object-migration).
        ['name' => 'schemaMigration#changelog', 'url' => '/api/schemas/{id}/changelog', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],
        // Follow a schema's breaking changes (schema-breaking-change-notice).
        ['name' => 'schemaChangeFollowers#follow', 'url' => '/api/schemas/{id}/change-followers', 'verb' => 'POST', 'requirements' => ['id' => '\d+']],
        ['name' => 'schemaChangeFollowers#unfollow', 'url' => '/api/schemas/{id}/change-followers', 'verb' => 'DELETE', 'requirements' => ['id' => '\d+']],
        ['name' => 'schemaMigration#revalidate', 'url' => '/api/schemas/{id}/revalidate', 'verb' => 'POST', 'requirements' => ['id' => '\d+']],
        ['name' => 'schemaMigration#runs', 'url' => '/api/schemas/{id}/runs', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],
        ['name' => 'schemaMigration#run', 'url' => '/api/schemas/{id}/runs/{run}', 'verb' => 'GET', 'requirements' => ['id' => '\d+', 'run' => '\d+']],
        // generated-identifier C41.5: a scheme change rewrites issued identifiers in a background job.
        ['name' => 'identifierSchemeMigrations#create', 'url' => '/api/schemas/{id}/identifier-migrations', 'verb' => 'POST', 'requirements' => ['id' => '\d+']],
        ['name' => 'identifierSchemeMigrations#show', 'url' => '/api/identifier-migrations/{run}', 'verb' => 'GET', 'requirements' => ['run' => '\d+']],
        ['name' => 'schemaMigration#previewMigration', 'url' => '/api/schemas/{id}/migrations/preview', 'verb' => 'POST', 'requirements' => ['id' => '\d+']],
        ['name' => 'schemaMigration#migrate', 'url' => '/api/schemas/{id}/migrations', 'verb' => 'POST', 'requirements' => ['id' => '\d+']],
        // One named part of one schema back to what its app shipped (admin; shipped-baseline-reset-is-reachable).
        ['name' => 'shippedBaseline#preview', 'url' => '/api/schemas/{id}/shipped-baseline/reset', 'verb' => 'GET'],
        ['name' => 'shippedBaseline#reset', 'url' => '/api/schemas/{id}/shipped-baseline/reset', 'verb' => 'POST'],
        // A part an app upgrade kept local: list them, accept what the app shipped (admin; local-changes-to-app-shipped-configuration 3.3b).
        ['name' => 'shippedConflict#conflicts', 'url' => '/api/schemas/{id}/shipped-baseline/conflicts', 'verb' => 'GET'],
        ['name' => 'shippedConflict#accept', 'url' => '/api/schemas/{id}/shipped-baseline/conflicts/accept', 'verb' => 'POST'],
        ['name' => 'schemaMigration#rollback', 'url' => '/api/schemas/{id}/runs/{run}/rollback', 'verb' => 'POST', 'requirements' => ['id' => '\d+', 'run' => '\d+']],

        // Property type conversion — the supported conversions are published,
        // and a conversion over populated objects is previewed before it is
        // taken. An unsupported one is refused with its reason and never
        // attempted (REQ-CLH-005).
        // @spec openspec/specs/runtime-schema-api/spec.md
        ['name' => 'schemaMigration#conversions', 'url' => '/api/schemas/property-conversions', 'verb' => 'GET'],
        ['name' => 'schemaMigration#previewConversion', 'url' => '/api/schemas/{id}/conversions/preview', 'verb' => 'POST', 'requirements' => ['id' => '\d+']],
        // Schema providers (schema-import-external-sources, REQ-SIE-001): list open to users, writes admin-only.
        ['name' => 'schemaProviders#index', 'url' => '/api/schema-providers', 'verb' => 'GET'],
        ['name' => 'schemaProviders#create', 'url' => '/api/schema-providers', 'verb' => 'POST'],
        ['name' => 'schemaProviders#update', 'url' => '/api/schema-providers/{id}', 'verb' => 'PUT', 'requirements' => ['id' => '[a-z0-9-]+']],
        ['name' => 'schemaProviders#destroy', 'url' => '/api/schema-providers/{id}', 'verb' => 'DELETE', 'requirements' => ['id' => '[a-z0-9-]+']],
        ['name' => 'schemaProviders#probe', 'url' => '/api/schema-providers/{id}/probe', 'verb' => 'POST', 'requirements' => ['id' => '[a-z0-9-]+']],
        ['name' => 'schemaProviders#browse', 'url' => '/api/schema-providers/{id}/browse', 'verb' => 'GET', 'requirements' => ['id' => '[a-z0-9-]+']],
        ['name' => 'schemaProviders#preview', 'url' => '/api/schema-providers/{id}/preview', 'verb' => 'POST', 'requirements' => ['id' => '[a-z0-9-]+']],
        ['name' => 'schemaProviders#import', 'url' => '/api/schema-providers/{id}/import', 'verb' => 'POST', 'requirements' => ['id' => '[a-z0-9-]+']],
        ['name' => 'schemaProviders#nightlyCheck', 'url' => '/api/schema-provider-settings/nightly-check', 'verb' => 'PUT'],
        // Schema import from external standards (schema-import-standards). Admin-gated by NC framework default.
        ['name' => 'schemaImport#types', 'url' => '/api/schema-import/{dialect}/types', 'verb' => 'GET', 'requirements' => ['dialect' => '[^/]+']],
        ['name' => 'schemaImport#snapshot', 'url' => '/api/schema-import/{dialect}/snapshot', 'verb' => 'GET', 'requirements' => ['dialect' => '[^/]+']],
        ['name' => 'schemaImport#import', 'url' => '/api/schema-import/{dialect}', 'verb' => 'POST', 'requirements' => ['dialect' => '[^/]+']],
        ['name' => 'schemaImport#reimport', 'url' => '/api/schemas/{id}/reimport', 'verb' => 'POST', 'requirements' => ['id' => '\d+']],
        ['name' => 'schemaSourceUpdate#show', 'url' => '/api/schemas/{id}/source-update', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],
        // Registers
        ['name' => 'registers#export', 'url' => '/api/registers/{id}/export', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'registers#import', 'url' => '/api/registers/{id}/import', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'registers#rollbackImport', 'url' => '/api/registers/import/rollback', 'verb' => 'POST'],
        [
            'name'         => 'registers#importTemplate',
            'url'          => '/api/registers/{id}/schemas/{schema}/import-template',
            'verb'         => 'GET',
            'requirements' => ['id' => '[^/]+', 'schema' => '[^/]+'],
        ],
        ['name' => 'registers#publishToGitHub', 'url' => '/api/registers/{id}/publish/github', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'registers#schemas', 'url' => '/api/registers/{id}/schemas', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'registers#model', 'url' => '/api/registers/{id}/model', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'registers#stats', 'url' => '/api/registers/{id}/stats', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'oas#conformanceAll', 'url' => '/api/registers/oas/conformance', 'verb' => 'GET'],
        ['name' => 'oas#conformance', 'url' => '/api/registers/{id}/oas/conformance', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'oas#probe', 'url' => '/api/registers/{id}/oas/conformance/probe', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'oas#generate', 'url' => '/api/registers/{id}/oas', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        ['name' => 'oas#generateAll', 'url' => '/api/registers/oas', 'verb' => 'GET'],

        // The API as a described, versioned surface (api-as-a-versioned-surface).
        // `capabilities` and `versions` are PUBLIC on purpose: a client that has
        // to authenticate to learn the upload limit will not learn the upload
        // limit, and every integrator currently discovers it by hitting it. The
        // public body carries versions and ceilings only; the operational
        // switches appear only when a session is present (design D-5).
        //
        // `/api/versions/{version}/oas` names the DOCUMENT, not the contract the
        // call itself speaks — a caller may legitimately read the description of
        // a version it has not moved to yet.
        ['name' => 'apiSurface#capabilities', 'url' => '/api/capabilities', 'verb' => 'GET'],
        ['name' => 'apiSurface#versions', 'url' => '/api/versions', 'verb' => 'GET'],
        // The root OpenAPI document, public (NL API Design Rules, /core/publish-openapi).
        ['name' => 'openApi#show', 'url' => '/api/openapi.json', 'verb' => 'GET'],
        [
            'name'         => 'apiSurface#contract',
            'url'          => '/api/versions/{version}/oas',
            'verb'         => 'GET',
            'requirements' => ['version' => '[0-9]{1,3}'],
        ],

        // Who called what, and the declaration an administrator edits to
        // deprecate it. Both administrator-only, checked in the method body:
        // the caller record names every principal that integrates with this
        // gemeente, and #[NoAdminRequired] answers "is anyone logged in", which
        // is not the question.
        ['name' => 'apiCallers#index', 'url' => '/api/callers', 'verb' => 'GET'],
        ['name' => 'apiCallers#readDeclaration', 'url' => '/api/settings/api-versions', 'verb' => 'GET'],
        ['name' => 'apiCallers#writeDeclaration', 'url' => '/api/settings/api-versions', 'verb' => 'PUT'],

        // The well-known discovery paths, security.txt first. Served under the
        // app's own prefix: an app cannot claim /.well-known for the whole
        // instance, and the contact for the platform is the administrator's to
        // publish. The index names the one rewrite that points the server root
        // here, so the instruction sits where somebody looking will be.
        ['name' => 'wellKnown#index', 'url' => '/.well-known', 'verb' => 'GET'],
        ['name' => 'wellKnown#securityTxt', 'url' => '/.well-known/security.txt', 'verb' => 'GET'],
        // Configurations - CRUD (singular ConfigurationController — richer implementation than the resource-routed ConfigurationsController).
        ['name' => 'configuration#index',  'url' => '/api/configuration',         'verb' => 'GET'],
        ['name' => 'configuration#show',   'url' => '/api/configuration/{id}',    'verb' => 'GET',    'requirements' => ['id' => '\d+']],
        ['name' => 'configuration#create', 'url' => '/api/configuration',         'verb' => 'POST'],
        ['name' => 'configuration#update', 'url' => '/api/configuration/{id}',    'verb' => 'PUT',    'requirements' => ['id' => '\d+']],
        ['name' => 'configuration#destroy','url' => '/api/configuration/{id}',    'verb' => 'DELETE', 'requirements' => ['id' => '\d+']],
        // Configurations - Management.
        ['name' => 'configuration#versionStatus', 'url' => '/api/configurations/{id}/check-version', 'verb' => 'POST', 'requirements' => ['id' => '\d+']],
        ['name' => 'configuration#preview', 'url' => '/api/configurations/{id}/preview', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],
        ['name' => 'configuration#import', 'url' => '/api/configurations/{id}/import', 'verb' => 'POST', 'requirements' => ['id' => '\d+']],
        ['name' => 'configuration#export', 'url' => '/api/configurations/{id}/export', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],

        // Configuration discovery endpoints.
        ['name' => 'configuration#discover', 'url' => '/api/configurations/discover', 'verb' => 'GET'],
        ['name' => 'configuration#enrichDetails', 'url' => '/api/configurations/enrich', 'verb' => 'GET'],
        ['name' => 'configuration#getGitHubBranches', 'url' => '/api/configurations/github/branches', 'verb' => 'GET'],
        ['name' => 'configuration#getGitHubRepositories', 'url' => '/api/configurations/github/repositories', 'verb' => 'GET'],
        ['name' => 'configuration#getGitHubConfigurations', 'url' => '/api/configurations/github/files', 'verb' => 'GET'],
        ['name' => 'configuration#getGitLabBranches', 'url' => '/api/configurations/gitlab/branches', 'verb' => 'GET'],
        ['name' => 'configuration#getGitLabConfigurations', 'url' => '/api/configurations/gitlab/files', 'verb' => 'GET'],

        // Configuration import endpoints.
        ['name' => 'configurations#import', 'url' => '/api/configurations/import', 'verb' => 'POST'],
        ['name' => 'configuration#importFromGitHub', 'url' => '/api/configurations/import/github', 'verb' => 'POST'],
        ['name' => 'configuration#importFromGitLab', 'url' => '/api/configurations/import/gitlab', 'verb' => 'POST'],
        ['name' => 'configuration#importFromUrl', 'url' => '/api/configurations/import/url', 'verb' => 'POST'],

        // Configuration publish endpoints.
        ['name' => 'configuration#publishToGitHub', 'url' => '/api/configurations/{id}/publish/github', 'verb' => 'POST'],
        ['name' => 'configuration#publishToGitLab', 'url' => '/api/configurations/{id}/publish/gitlab', 'verb' => 'POST'],

        // User Settings - GitHub Integration.
        ['name' => 'userSettings#getGitHubTokenStatus', 'url' => '/api/user-settings/github/status', 'verb' => 'GET'],
        ['name' => 'userSettings#setGitHubToken', 'url' => '/api/user-settings/github/token', 'verb' => 'POST'],
        ['name' => 'userSettings#removeGitHubToken', 'url' => '/api/user-settings/github/token', 'verb' => 'DELETE'],
        // Applications.
        // SPA page, served by UiController so it carries the shell's boot reads.
        ['name' => 'ui#applications', 'url' => '/applications', 'verb' => 'GET'],
        // SPA detail route — see ConductionNL/openregister#1962.
        ['name' => 'ui#applicationDetails', 'url' => '/applications/{id}', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
        // Agents. The SPA page moved to hermiq (or-chat-engine-decommission);
        // only the API surface remains, answered via the compat proxy.
        ['name' => 'agents#stats', 'url' => '/api/agents/stats', 'verb' => 'GET'],
        ['name' => 'agents#tools', 'url' => '/api/agents/tools', 'verb' => 'GET'],
        // Search.
        ['name' => 'search#search', 'url' => '/api/search', 'verb' => 'GET'],
        // Organisations - Multi-tenancy management.
        ['name' => 'organisation#index', 'url' => '/api/organisations', 'verb' => 'GET'],
        ['name' => 'organisation#create', 'url' => '/api/organisations', 'verb' => 'POST'],
        ['name' => 'organisation#search', 'url' => '/api/organisations/search', 'verb' => 'GET'],
        ['name' => 'organisation#stats', 'url' => '/api/organisations/stats', 'verb' => 'GET'],
        ['name' => 'organisation#stats', 'url' => '/api/organisations/statistics', 'verb' => 'GET', 'postfix' => 'statistics'],
        ['name' => 'organisation#clearCache', 'url' => '/api/organisations/clear-cache', 'verb' => 'POST'],
        ['name' => 'organisation#getActive', 'url' => '/api/organisations/active', 'verb' => 'GET'],
        // Per-organisation halts, scoped by app and node-type prefix (admin; organisation-capability-halt).
        ['name' => 'organisationHalt#index', 'url' => '/api/organisations/{uuid}/halts', 'verb' => 'GET'],
        ['name' => 'organisationHalt#create', 'url' => '/api/organisations/{uuid}/halts', 'verb' => 'POST'],
        ['name' => 'organisationHalt#destroy', 'url' => '/api/organisation-halts/{id}', 'verb' => 'DELETE'],
        ['name' => 'organisation#show', 'url' => '/api/organisations/{uuid}', 'verb' => 'GET'],
        ['name' => 'organisation#update', 'url' => '/api/organisations/{uuid}', 'verb' => 'PUT'],
        ['name' => 'organisation#patch', 'url' => '/api/organisations/{uuid}', 'verb' => 'PATCH'],
        ['name' => 'organisation#setActive', 'url' => '/api/organisations/{uuid}/set-active', 'verb' => 'POST'],
        ['name' => 'organisation#join', 'url' => '/api/organisations/{uuid}/join', 'verb' => 'POST'],
        ['name' => 'organisation#leave', 'url' => '/api/organisations/{uuid}/leave', 'verb' => 'POST'],

        // Organisations - Tenant lifecycle management.
        ['name' => 'organisation#suspend', 'url' => '/api/organisations/{uuid}/suspend', 'verb' => 'PUT'],
        ['name' => 'organisation#activate', 'url' => '/api/organisations/{uuid}/activate', 'verb' => 'PUT'],
        ['name' => 'organisation#deprovision', 'url' => '/api/organisations/{uuid}/deprovision', 'verb' => 'PUT'],
        ['name' => 'organisation#retain', 'url' => '/api/organisations/{uuid}/retain', 'verb' => 'PUT'],
        ['name' => 'organisation#usage', 'url' => '/api/organisations/{uuid}/usage', 'verb' => 'GET'],
        ['name' => 'organisation#promote', 'url' => '/api/organisations/{uuid}/promote', 'verb' => 'POST'],

        // Admin - Tenant isolation verification and metrics.
        ['name' => 'organisation#isolationVerify', 'url' => '/api/admin/isolation-verify', 'verb' => 'POST'],
        ['name' => 'organisation#isolationMetrics', 'url' => '/api/admin/isolation-metrics', 'verb' => 'GET'],
		// Tags.
		['name' => 'tags#getAllTags', 'url' => '/api/tags', 'verb' => 'GET'],
		['name' => 'tags#index',     'url' => '/api/objects/{register}/{schema}/{id}/tags',         'verb' => 'GET',    'requirements' => ['id' => '[^/]+']],
		['name' => 'tags#add',       'url' => '/api/objects/{register}/{schema}/{id}/tags',         'verb' => 'POST',   'requirements' => ['id' => '[^/]+']],
		['name' => 'tags#remove',    'url' => '/api/objects/{register}/{schema}/{id}/tags/{tag}',   'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+', 'tag' => '[^/]+']],

		// Views - Saved search configurations.
		['name' => 'views#index', 'url' => '/api/views', 'verb' => 'GET'],
		['name' => 'views#show', 'url' => '/api/views/{id}', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
		['name' => 'views#create', 'url' => '/api/views', 'verb' => 'POST'],
		['name' => 'views#update', 'url' => '/api/views/{id}', 'verb' => 'PUT', 'requirements' => ['id' => '[^/]+']],
		['name' => 'views#patch', 'url' => '/api/views/{id}', 'verb' => 'PATCH', 'requirements' => ['id' => '[^/]+']],
		['name' => 'views#destroy', 'url' => '/api/views/{id}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+']],
		// Record templates (records-saved-templates D-4): named values for a new record, shared like a view.
		['name' => 'recordTemplates#index', 'url' => '/api/record-templates', 'verb' => 'GET'],
		['name' => 'recordTemplates#show', 'url' => '/api/record-templates/{id}', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
		['name' => 'recordTemplates#create', 'url' => '/api/record-templates', 'verb' => 'POST'],
		['name' => 'recordTemplates#update', 'url' => '/api/record-templates/{id}', 'verb' => 'PUT', 'requirements' => ['id' => '[^/]+']],
		['name' => 'recordTemplates#patch', 'url' => '/api/record-templates/{id}', 'verb' => 'PATCH', 'requirements' => ['id' => '[^/]+']],
		['name' => 'recordTemplates#destroy', 'url' => '/api/record-templates/{id}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+']],
		// Read-only presentation data — drag-to-move goes through the existing
		// guarded object PATCH/PUT (/api/objects/{register}/{schema}/{id}), never
		// a bespoke endpoint here (REQ-VIEW-KANBAN-03).
		['name' => 'views#kanban', 'url' => '/api/views/{id}/kanban', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
		['name' => 'views#calendar', 'url' => '/api/views/{id}/calendar', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],

		// Chat - AI Assistant endpoints.
		['name' => 'chat#sendMessage', 'url' => '/api/chat/send', 'verb' => 'POST'],
		['name' => 'chat#getHistory', 'url' => '/api/chat/history', 'verb' => 'GET'],
		['name' => 'chat#clearHistory', 'url' => '/api/chat/history', 'verb' => 'DELETE'],
		['name' => 'chat#getChatStats', 'url' => '/api/chat/stats', 'verb' => 'GET'],
		['name' => 'chat#sendFeedback', 'url' => '/api/conversations/{conversationUuid}/messages/{messageId}/feedback', 'verb' => 'POST', 'requirements' => ['conversationUuid' => '[^/]+', 'messageId' => '\\d+']],

		// Chat - Health probe (PublicPage — no auth required).
		['name' => 'chatHealth#health', 'url' => '/api/chat/health', 'verb' => 'GET'],

		// Chat - SSE streaming endpoint (authenticated).
		['name' => 'chatStream#stream', 'url' => '/api/chat/stream', 'verb' => 'POST'],

		// Conversations - AI Conversation management.
		['name' => 'conversation#index', 'url' => '/api/conversations', 'verb' => 'GET'],
		['name' => 'conversation#show', 'url' => '/api/conversations/{uuid}', 'verb' => 'GET', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'conversation#messages', 'url' => '/api/conversations/{uuid}/messages', 'verb' => 'GET', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'conversation#create', 'url' => '/api/conversations', 'verb' => 'POST'],
		['name' => 'conversation#update', 'url' => '/api/conversations/{uuid}', 'verb' => 'PATCH', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'conversation#destroy', 'url' => '/api/conversations/{uuid}', 'verb' => 'DELETE', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'conversation#restore', 'url' => '/api/conversations/{uuid}/restore', 'verb' => 'POST', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'conversation#destroyPermanent', 'url' => '/api/conversations/{uuid}/permanent', 'verb' => 'DELETE', 'requirements' => ['uuid' => '[^/]+']],

		// File Text Management - Extract and manage text from files.
		['name' => 'fileText#getFileText', 'url' => '/api/files/{fileId}/text', 'verb' => 'GET', 'requirements' => ['fileId' => '\\d+']],
		['name' => 'fileText#provideFileText', 'url' => '/api/files/{fileId}/text', 'verb' => 'PUT', 'requirements' => ['fileId' => '\\d+']],
		['name' => 'fileText#bulkExtract', 'url' => '/api/files/extract/bulk', 'verb' => 'POST'],
		['name' => 'fileText#getStats', 'url' => '/api/files/extraction/stats', 'verb' => 'GET'],
		['name' => 'fileText#deleteFileText', 'url' => '/api/files/{fileId}/text', 'verb' => 'DELETE', 'requirements' => ['fileId' => '\\d+']],

		// File Anonymization - Replace detected entities with placeholders.
		['name' => 'fileText#anonymizeFile', 'url' => '/api/files/{fileId}/anonymize', 'verb' => 'POST', 'requirements' => ['fileId' => '\\d+']],
		['name' => 'redactionReviewMark#create', 'url' => '/api/files/{fileId}/anonymisation/review-mark', 'verb' => 'POST', 'requirements' => ['fileId' => '\\d+']],
		['name' => 'redactionPolicyLayers#index', 'url' => '/api/redaction-policy/layers', 'verb' => 'GET'],
		['name' => 'redactionCustody#show', 'url' => '/api/files/{fileId}/anonymisation/custody', 'verb' => 'GET', 'requirements' => ['fileId' => '\\d+']],

		// Manual entity addition - operator-supplied value, chunk-aware string matching, persists catalogue + relations.
		['name' => 'fileText#addManualEntity', 'url' => '/api/files/{fileId}/manual-entities', 'verb' => 'POST', 'requirements' => ['fileId' => '\\d+']],

		// Text disclosures - every external service a file's text was sent to (REQ-ADI-005).
		['name' => 'fileDisclosures#index', 'url' => '/api/files/{fileId}/anonymisation/disclosures', 'verb' => 'GET', 'requirements' => ['fileId' => '\\d+']],

		// Entity Relations - Decision-metadata PATCH (bases + skipAnonymization). See `entity-relation-grondslagen`.
		['name' => 'entityRelations#update', 'url' => '/api/entity-relations/{id}', 'verb' => 'PATCH', 'requirements' => ['id' => '\\d+']],
		// Entity Relations - the findings of one file, as the caller may see them (woo-document-assessment-screen).
		['name' => 'fileEntityRelations#index', 'url' => '/api/entity-relations', 'verb' => 'GET'],

		// GDPR Entities - Manage detected PII entities.
		['name' => 'gdprEntities#index', 'url' => '/api/entities', 'verb' => 'GET'],
		['name' => 'gdprEntities#show', 'url' => '/api/entities/{id}', 'verb' => 'GET', 'requirements' => ['id' => '\\d+']],
		['name' => 'gdprEntities#destroy', 'url' => '/api/entities/{id}', 'verb' => 'DELETE', 'requirements' => ['id' => '\\d+']],
		['name' => 'gdprEntities#getTypes', 'url' => '/api/entities/types', 'verb' => 'GET'],
		['name' => 'gdprEntities#getCategories', 'url' => '/api/entities/categories', 'verb' => 'GET'],
		['name' => 'gdprEntities#getStats', 'url' => '/api/entities/stats', 'verb' => 'GET'],

		// File Search - Semantic and hybrid search over file contents.
		['name' => 'fileSearch#semanticSearch', 'url' => '/api/search/files/semantic', 'verb' => 'POST'],
		['name' => 'fileSearch#hybridSearch', 'url' => '/api/search/files/hybrid', 'verb' => 'POST'],

		// Page routes.
		['name' => 'dashboard#page', 'url' => '/', 'verb' => 'GET'], // you cannot remove `dashboard#page` as the dashboard expects this.
		['name' => 'ui#registers', 'url' => '/registers', 'verb' => 'GET'],
		['name' => 'ui#registersDetails', 'url' => '/registers/{id}', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
		['name' => 'ui#schemas', 'url' => '/schemas', 'verb' => 'GET'],
		['name' => 'ui#schemasDetails', 'url' => '/schemas/{id}', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
		['name' => 'ui#sources', 'url' => '/sources', 'verb' => 'GET'],
		['name' => 'ui#organisation', 'url' => '/organisation', 'verb' => 'GET'],
		['name' => 'ui#objects', 'url' => '/objects', 'verb' => 'GET'],
		// Deep-link to a specific object — same SPA shell, Vue Router
		// parses the {register, schema, id} params and ObjectsIndex
		// fetches the object so its detail tabs (including the registry-
		// driven Integrations tab) render directly.
		//
		// Distinct action name (`ui#objectDetail`) so OC's `OC\Route\Router`
		// duplicate-route-name guard does not drop one of the two `/objects*`
		// declarations — same pattern as `ui#integrationsView` below. See
		// ConductionNL/openregister#1962.
		['name' => 'ui#objectDetail', 'url' => '/objects/{register}/{schema}/{id}', 'verb' => 'GET', 'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'id' => '[^/]+']],
		// Standalone integrations view (per-leaf screenshot harness target).
		// Bypasses ObjectDetails; Vue Router resolves to IntegrationsView.vue.
		// Has its own action `ui#integrationsView` so the duplicate-route-name
		// guard in OC's Router doesn't reject it.
		['name' => 'ui#integrationsView', 'url' => '/integrations/{register}/{schema}/{objectId}', 'verb' => 'GET', 'requirements' => ['register' => '[^/]+', 'schema' => '[^/]+', 'objectId' => '[^/]+']],
		['name' => 'ui#tables', 'url' => '/tables', 'verb' => 'GET'],
		['name' => 'ui#configurations', 'url' => '/configurations', 'verb' => 'GET'],
		['name' => 'ui#deleted', 'url' => '/deleted', 'verb' => 'GET'],
		['name' => 'ui#auditTrail', 'url' => '/audit-trails', 'verb' => 'GET'],
		['name' => 'ui#searchTrail', 'url' => '/search-trails', 'verb' => 'GET'],
		['name' => 'ui#webhooks', 'url' => '/webhooks', 'verb' => 'GET'],
		['name' => 'ui#webhooksLogs', 'url' => '/webhooks/logs', 'verb' => 'GET'],
		['name' => 'ui#endpoints', 'url' => '/endpoints', 'verb' => 'GET'],
		['name' => 'ui#endpointLogs', 'url' => '/endpoints/logs', 'verb' => 'GET'],
		['name' => 'ui#entities', 'url' => '/entities', 'verb' => 'GET'],
		['name' => 'ui#entitiesDetails', 'url' => '/entities/{id}', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],
		['name' => 'ui#avg', 'url' => '/avg', 'verb' => 'GET'],
		['name' => 'ui#reports', 'url' => '/reports', 'verb' => 'GET'],
		['name' => 'ui#reportView', 'url' => '/reports/{id}', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
		// Rapportage on-demand render endpoints (Phase 2).
		// rapportage-bi-export: render a report template over a period. Literal, so before reports/{id}/render.
		['name' => 'reportTemplate#generate', 'url' => '/api/reports/generate', 'verb' => 'POST'],
		// rapportage-bi-export: the audit report of a register, an actor and a period, administrators only.
		['name' => 'auditReport#audit', 'url' => '/api/reports/audit', 'verb' => 'GET'],
		// rapportage-bi-export: Woo publication timeliness, annual report and publication package. Literal, so before reports/{id}.
		['name' => 'transparencyReport#compliance', 'url' => '/api/reports/woo-compliance', 'verb' => 'GET'],
		['name' => 'reports#render',  'url' => '/api/reports/{id}/render',  'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
		['name' => 'reports#preview', 'url' => '/api/reports/{id}/preview', 'verb' => 'GET',  'requirements' => ['id' => '[^/]+']],
		['name' => 'ui#templates', 'url' => '/templates', 'verb' => 'GET'],
		['name' => 'ui#featuresRoadmap', 'url' => '/features-roadmap', 'verb' => 'GET'],
		// SPA my-account route — see ConductionNL/openregister#1962.
		['name' => 'ui#myAccount', 'url' => '/mijn-account', 'verb' => 'GET'],
		// SPA page, served by UiController so it carries the shell's boot reads.
		['name' => 'ui#files', 'url' => '/files', 'verb' => 'GET'],

		// Scoped API tokens: the calling principal and the grant its token carries.
		['name' => 'whoami#show', 'url' => '/api/whoami', 'verb' => 'GET'],
		// Machine credentials: service accounts an administrator provisions, lists and revokes (REQ-SAT-007).
		['name' => 'machineCredentials#index', 'url' => '/api/admin/machine-credentials', 'verb' => 'GET'],
		['name' => 'machineCredentials#create', 'url' => '/api/admin/machine-credentials', 'verb' => 'POST'],
		['name' => 'machineCredentials#destroy', 'url' => '/api/admin/machine-credentials/{id}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+']],
		// Scoped API tokens: the grant on the caller's own personal tokens (app passwords).
		// The grant editor on the account page: the caller's granted tokens, naming an app password, and the preview on one object.
		['name' => 'personalTokenGrants#index', 'url' => '/api/tokens/grants', 'verb' => 'GET'],
		['name' => 'personalTokenGrants#resolve', 'url' => '/api/tokens/grants/resolve', 'verb' => 'POST'],
		['name' => 'personalTokenGrants#preview', 'url' => '/api/tokens/grants/preview', 'verb' => 'POST'],
		['name' => 'personalTokenGrants#show', 'url' => '/api/tokens/{tokenId}/grant', 'verb' => 'GET', 'requirements' => ['tokenId' => '\\d+']],
		['name' => 'personalTokenGrants#update', 'url' => '/api/tokens/{tokenId}/grant', 'verb' => 'PUT', 'requirements' => ['tokenId' => '\\d+']],
		['name' => 'personalTokenGrants#destroy', 'url' => '/api/tokens/{tokenId}/grant', 'verb' => 'DELETE', 'requirements' => ['tokenId' => '\\d+']],

		// Webhooks.
		['name' => 'webhooks#index', 'url' => '/api/webhooks', 'verb' => 'GET'],
		['name' => 'webhooks#show', 'url' => '/api/webhooks/{id}', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],
		['name' => 'webhooks#create', 'url' => '/api/webhooks', 'verb' => 'POST'],
		['name' => 'webhooks#update', 'url' => '/api/webhooks/{id}', 'verb' => 'PUT', 'requirements' => ['id' => '\d+']],
		['name' => 'webhooks#destroy', 'url' => '/api/webhooks/{id}', 'verb' => 'DELETE', 'requirements' => ['id' => '\d+']],
		['name' => 'webhooks#test', 'url' => '/api/webhooks/{id}/test', 'verb' => 'POST', 'requirements' => ['id' => '\d+']],
		['name' => 'webhooks#events', 'url' => '/api/webhooks/events', 'verb' => 'GET'],
		['name' => 'webhooks#preview', 'url' => '/api/webhooks/preview', 'verb' => 'POST'],
		['name' => 'webhooks#logs', 'url' => '/api/webhooks/{id}/logs', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],
		['name' => 'webhooks#logStats', 'url' => '/api/webhooks/{id}/logs/stats', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],
		['name' => 'webhooks#allLogs', 'url' => '/api/webhooks/logs', 'verb' => 'GET'],
		['name' => 'webhooks#retry', 'url' => '/api/webhooks/logs/{logId}/retry', 'verb' => 'POST', 'requirements' => ['logId' => '\d+']],

		// Export profiles (export-as-its-own-right): a named, ordered field set
		// with a value mode and a format, owned by a user and independent of
		// any saved view's columns. `run` produces the file and checks the
		// export verb in the service, so an integration meets the same refusal
		// a browser does. `contract` publishes what a consumer needs to read a
		// produced file without guessing.
		// The exports area: which copies of the register have left the
		// building, who made them, when their file stops existing and how
		// often the register served it. No catch-all sibling sits on
		// /api/exports, so nothing here can be swallowed by a {id} route.
		// A survey's results and its export (survey-object): the response count
		// always, the answers only for the survey's reader roles and, on an
		// anonymous survey, only once its minimum is reached.
		[
			'name' => 'surveyResults#results',
			'url' => '/api/surveys/{register}/{survey}/results',
			'verb' => 'GET',
			'requirements' => ['register' => '[^/]+', 'survey' => '[^/]+'],
		],
		[
			'name' => 'surveyResults#export',
			'url' => '/api/surveys/{register}/{survey}/export',
			'verb' => 'GET',
			'requirements' => ['register' => '[^/]+', 'survey' => '[^/]+'],
		],
		// Answering a survey from its invitation link, with no account
		// (survey-object REQ-SURV-002): read the form, submit the answers.
		[
			'name' => 'surveyAnswer#show',
			'url' => '/api/public/surveys/{anchor}',
			'verb' => 'GET',
			'requirements' => ['anchor' => '[A-Za-z0-9]+'],
		],
		[
			'name' => 'surveyAnswer#submit',
			'url' => '/api/public/surveys/{anchor}',
			'verb' => 'POST',
			'requirements' => ['anchor' => '[A-Za-z0-9]+'],
		],
		['name' => 'exportRuns#index', 'url' => '/api/exports', 'verb' => 'GET'],
		['name' => 'exportRuns#download', 'url' => '/api/exports/{uuid}/download', 'verb' => 'GET', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'exportProfiles#index', 'url' => '/api/export-profiles', 'verb' => 'GET'],
		['name' => 'exportProfiles#contract', 'url' => '/api/export-profiles/contract', 'verb' => 'GET'],
		['name' => 'exportProfiles#create', 'url' => '/api/export-profiles', 'verb' => 'POST'],
		['name' => 'exportProfiles#show', 'url' => '/api/export-profiles/{id}', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],
		['name' => 'exportProfiles#update', 'url' => '/api/export-profiles/{id}', 'verb' => 'PUT', 'requirements' => ['id' => '\d+']],
		['name' => 'exportProfiles#destroy', 'url' => '/api/export-profiles/{id}', 'verb' => 'DELETE', 'requirements' => ['id' => '\d+']],
		['name' => 'exportProfiles#run', 'url' => '/api/export-profiles/{id}/run', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],

		// Scheduled reports (scheduled-report-jobs): owner-scoped recurring
		// ExportService exports, delivered to Files + notification. Admin may
		// list all via ?all=true. run-now queues ScheduledReportRunNowJob and
		// never runs the export inline in the request.
		['name' => 'scheduledReports#index', 'url' => '/api/scheduled-reports', 'verb' => 'GET'],
		['name' => 'scheduledReports#show', 'url' => '/api/scheduled-reports/{id}', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],
		['name' => 'scheduledReports#create', 'url' => '/api/scheduled-reports', 'verb' => 'POST'],
		['name' => 'scheduledReports#update', 'url' => '/api/scheduled-reports/{id}', 'verb' => 'PUT', 'requirements' => ['id' => '\d+']],
		['name' => 'scheduledReports#destroy', 'url' => '/api/scheduled-reports/{id}', 'verb' => 'DELETE', 'requirements' => ['id' => '\d+']],
		['name' => 'scheduledReports#runNow', 'url' => '/api/scheduled-reports/{id}/run-now', 'verb' => 'POST', 'requirements' => ['id' => '\d+']],

		// Migration mapping packs (migration-mapping-packs): declarative
		// source-format-to-schema import mappings. Reads (index/show/export)
		// are available to any authenticated user so the import flow can
		// browse packs; create/update/destroy/import and the preview dry run
		// are admin-gated and CSRF-protected. The
		// `packId` request param on registers#import (below) resolves a
		// pack by its `packSlug` and runs each row through it before save.
		['name' => 'migrationPacks#index', 'url' => '/api/migration-packs', 'verb' => 'GET'],
		['name' => 'migrationPacks#create', 'url' => '/api/migration-packs', 'verb' => 'POST'],
		['name' => 'migrationPacks#import', 'url' => '/api/migration-packs/import', 'verb' => 'POST'],
		['name' => 'migrationPacks#preview', 'url' => '/api/migration-packs/preview', 'verb' => 'POST'],
		['name' => 'migrationPacks#show', 'url' => '/api/migration-packs/{id}', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],
		['name' => 'migrationPacks#update', 'url' => '/api/migration-packs/{id}', 'verb' => 'PUT', 'requirements' => ['id' => '\d+']],
		['name' => 'migrationPacks#destroy', 'url' => '/api/migration-packs/{id}', 'verb' => 'DELETE', 'requirements' => ['id' => '\d+']],
		['name' => 'migrationPacks#export', 'url' => '/api/migration-packs/{id}/export', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],

		// Workflow Engines - CRUD and health check.

		// Workflow Execution History - read/admin-delete persisted hook executions.

		// Scheduled Workflows - CRUD for TimedJob-driven workflow triggers.


		// MCP Discovery - Tiered API discovery for AI agents.
		// CORS preflight (OPTIONS) is handled automatically by the @CORS annotation.
		['name' => 'mcp#discover', 'url' => '/api/mcp/v1/discover', 'verb' => 'GET'],
		// The menu of rights that may be OFFERED to an agent. Reading it confers
		// nothing — whether a given agent HOLDS a right is resolved by Hermiq.
		['name' => 'mcp#grantableRights', 'url' => '/api/mcp/v1/grantable-rights', 'verb' => 'GET'],
		['name' => 'mcp#discoverCapability', 'url' => '/api/mcp/v1/discover/{capability}', 'verb' => 'GET', 'requirements' => ['capability' => '[a-z-]+']],

		// MCP Standard Protocol — JSON-RPC 2.0 Streamable HTTP endpoint.
		['name' => 'mcpServer#handle', 'url' => '/api/mcp', 'verb' => 'POST'],
		// RFC 9728 protected-resource metadata: where an OAuth 2.1 MCP client gets a token (#4374).
		['name' => 'mcpServer#protectedResource', 'url' => '/api/mcp/oauth-protected-resource', 'verb' => 'GET'],

		// GraphQL API.
		['name' => 'graphQL#execute', 'url' => '/api/graphql', 'verb' => 'POST'],
		['name' => 'graphQL#explorer', 'url' => '/api/graphql/explorer', 'verb' => 'GET'],

		// GraphQL Subscriptions (SSE).
		['name' => 'graphQLSubscription#subscribe', 'url' => '/api/graphql/subscribe', 'verb' => 'GET'],

		// Retention management: archival settings.
		['name' => 'Settings\ConfigurationSettings#getArchivalSettings', 'url' => '/api/settings/archival', 'verb' => 'GET'],
		['name' => 'Settings\ConfigurationSettings#updateArchivalSettings', 'url' => '/api/settings/archival', 'verb' => 'PUT'],
		['name' => 'Settings\ConfigurationSettings#updateArchivalSettings', 'url' => '/api/settings/archival', 'verb' => 'PATCH', 'postfix' => 'patch'],

		// Export keys of the encrypted instance set (exchange-encrypted-instance-export 4.1), admin only.
		['name' => 'exportKeys#index', 'url' => '/api/export-keys', 'verb' => 'GET'],
		['name' => 'exportKeys#create', 'url' => '/api/export-keys', 'verb' => 'POST'],
		['name' => 'exportKeys#rotate', 'url' => '/api/export-keys/{id}/rotate', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
		['name' => 'exportKeys#destroy', 'url' => '/api/export-keys/{id}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+']],

		// Retention management: destruction list approval workflow.
		['name' => 'retention#approveDestructionList', 'url' => '/api/retention/destruction-lists/{id}/approve', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
		['name' => 'retention#rejectDestructionList', 'url' => '/api/retention/destruction-lists/{id}/reject', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],

		// Retention management: legal holds.
		['name' => 'retention#placeLegalHold', 'url' => '/api/retention/legal-holds', 'verb' => 'POST'],
		['name' => 'retention#releaseLegalHold', 'url' => '/api/retention/legal-holds/{id}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+']],
		['name' => 'retention#placeBulkLegalHold', 'url' => '/api/retention/legal-holds/bulk', 'verb' => 'POST'],

		// Archival destruction workflow endpoints (spec-compliant /api/archival/ prefix).
		['name' => 'archival#listDestructionLists', 'url' => '/api/archival/destruction-lists', 'verb' => 'GET'],
		['name' => 'archival#createDestructionList', 'url' => '/api/archival/destruction-lists', 'verb' => 'POST'],
		['name' => 'archival#getDestructionList', 'url' => '/api/archival/destruction-lists/{id}', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
		['name' => 'archival#approveDestructionList', 'url' => '/api/archival/destruction-lists/{id}/approve', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
		['name' => 'archival#rejectDestructionList', 'url' => '/api/archival/destruction-lists/{id}/reject', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
		['name' => 'archival#createLegalHold', 'url' => '/api/archival/legal-holds', 'verb' => 'POST'],
		['name' => 'archival#releaseLegalHold', 'url' => '/api/archival/legal-holds/{id}', 'verb' => 'DELETE', 'requirements' => ['id' => '[^/]+']],
		['name' => 'archival#listLegalHolds', 'url' => '/api/archival/legal-holds', 'verb' => 'GET'],
		['name' => 'archival#listCertificates', 'url' => '/api/archival/certificates', 'verb' => 'GET'],

		// The archiving process: a named reviewer per entry, their worklist, and
		// the three answers they may give. `{entryId}` is the uuid of the RECORD
		// the entry is about, which is how a destruction list names its entries.
		['name' => 'archival#assignReviewer', 'url' => '/api/archival/destruction-lists/{id}/entries/{entryId}/reviewer', 'verb' => 'PUT', 'requirements' => ['id' => '[^/]+', 'entryId' => '[^/]+']],
		['name' => 'archival#decideEntry', 'url' => '/api/archival/destruction-lists/{id}/entries/{entryId}/decision', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+', 'entryId' => '[^/]+']],
		['name' => 'archival#myPendingReviews', 'url' => '/api/archival/reviews/pending', 'verb' => 'GET'],
		// Per-record-category-write (#2030): an archivist sets one record's selectielijst category.
		[
			'name' => 'archivalClassification#update',
			'url' => '/api/archival/objects/{id}/classification',
			'verb' => 'PUT',
			'requirements' => ['id' => '[^/]+'],
		],
		['name' => 'archival#recomputeNomination', 'url' => '/api/archival/objects/{id}/nomination/recompute', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
		['name' => 'archivalOverview#overview', 'url' => '/api/archival/overview', 'verb' => 'GET'],
		// appraisal-inherited-from-a-parent (REQ-AIP-003): what the next destruction run holds back.
		['name' => 'archivalHeldBack#index', 'url' => '/api/archival/held-back', 'verb' => 'GET'],
		['name' => 'archivalOverview#drawUp', 'url' => '/api/archival/destruction-lists/draw-up', 'verb' => 'POST'],

		// The classification plan arrives as a file, versioned, and a new
		// version is diffed against the one in use before it is switched to.
		['name' => 'selectielijst#import', 'url' => '/api/archival/selectielijst/import', 'verb' => 'POST'],
		['name' => 'selectielijst#versions', 'url' => '/api/archival/selectielijst/versions', 'verb' => 'GET'],
		['name' => 'selectielijst#diff', 'url' => '/api/archival/selectielijst/diff', 'verb' => 'GET'],
		['name' => 'selectielijstReference#resolve', 'url' => '/api/archival/selectielijst/resolve', 'verb' => 'GET'],
		// external-register-view-leaf: one record of a sourced schema by key, with its degrade state.
		['name' => 'externalRegister#show', 'url' => '/api/external-register/{register}/{schema}/{key}', 'verb' => 'GET', 'requirements' => ['key' => '[^/]+']],

		// e-Depot transfer settings.
		['name' => 'Settings\EdepotSettings#getEdepotSettings', 'url' => '/api/settings/edepot', 'verb' => 'GET'],
		['name' => 'Settings\EdepotSettings#updateEdepotSettings', 'url' => '/api/settings/edepot', 'verb' => 'PUT'],
		['name' => 'Settings\EdepotSettings#updateEdepotSettings', 'url' => '/api/settings/edepot', 'verb' => 'PATCH', 'postfix' => 'patch'],
		['name' => 'Settings\EdepotSettings#testEdepotConnection', 'url' => '/api/settings/edepot/test', 'verb' => 'POST'],

		// e-Depot transfer management.
		['name' => 'transfer#index', 'url' => '/api/transfers', 'verb' => 'GET'],
		// Before transfer#show, so `{id}` cannot swallow the literal segment.
		['name' => 'transfer#eligible', 'url' => '/api/transfers/eligible', 'verb' => 'GET'],
		['name' => 'transfer#show', 'url' => '/api/transfers/{id}', 'verb' => 'GET', 'requirements' => ['id' => '[^/]+']],
		['name' => 'transfer#create', 'url' => '/api/transfers', 'verb' => 'POST'],
		// The archivist's decision. A literal trailing segment, so `{id}` — which
		// matches [^/]+ — can never swallow them. Without these two the whole
		// e-Depot flow was unreachable: `transfer#create` refuses to dispatch
		// anything that is not `approved`, and nothing could set that status.
		['name' => 'transfer#approve', 'url' => '/api/transfers/{id}/approve', 'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],
		['name' => 'transfer#reject',  'url' => '/api/transfers/{id}/reject',  'verb' => 'POST', 'requirements' => ['id' => '[^/]+']],

		// Features & Roadmap menu — GitHub issues proxy (add-features-roadmap-menu).
		// GET is a cached read (NoCSRFRequired set via controller attribute, pure read).
		// POST creates a GitHub issue on behalf of the user; CSRF MUST apply, so no
		// NoCSRFRequired attribute is declared in the controller for the create method.
		['name' => 'gitHubIssues#index', 'url' => '/api/github/issues', 'verb' => 'GET'],
		['name' => 'gitHubIssues#create', 'url' => '/api/github/issues', 'verb' => 'POST'],

		// Report-a-bug dialog (support-diagnostics): environment summary for any user,
		// redacted log lines for admins (SupportLogController checks isAdmin itself).
		['name' => 'supportDiagnostics#diagnostics', 'url' => '/api/support/diagnostics', 'verb' => 'GET'],
		['name' => 'supportLog#log', 'url' => '/api/support/log', 'verb' => 'GET'],

		// Flow-run tooling (or-flow-tooling): history, inspection, retry.
		['name' => 'flowRun#index', 'url' => '/api/flow-runs', 'verb' => 'GET'],
		// Live runs for the caller's organisation (or-flow-active-runs) — the read
		// behind the shared "running flows" widget. MUST stay above the `{uuid}`
		// route: that pattern also matches the literal `active`, and Nextcloud
		// resolves routes in declaration order, so a later registration would be
		// answered by `show('active')` → 404 for every request.
		['name' => 'flowRun#active', 'url' => '/api/flow-runs/active', 'verb' => 'GET'],
		// Finished runs on ONE subject object (flow-runs-subject-scope): the case
		// page's run history. `subject` is REQUIRED (400 without it) and the read is
		// organisation-scoped like `active`. Same ordering rule: it MUST stay above
		// the `{uuid}` route or `show('completed')` answers it with a 404.
		['name' => 'flowRun#completedForSubject', 'url' => '/api/flow-runs/completed', 'verb' => 'GET'],
		// Per flow: newest run and runs since a moment (flow-run-summary). Same
		// ordering rule: above `{uuid}`, or `show('summary')` answers with a 404.
		['name' => 'flowRun#summary', 'url' => '/api/flow-runs/summary', 'verb' => 'GET'],
		['name' => 'flowRun#show', 'url' => '/api/flow-runs/{uuid}', 'verb' => 'GET', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'flowRun#objects', 'url' => '/api/flow-runs/{uuid}/objects', 'verb' => 'GET', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'flowRun#retry', 'url' => '/api/flow-runs/{uuid}/retry', 'verb' => 'POST', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'flowRun#resume', 'url' => '/api/flow-runs/{uuid}/resume', 'verb' => 'POST', 'requirements' => ['uuid' => '[^/]+']],
		// Cancel a queued or suspended run, a backfill paused between its slices among them (flow-iteration-slices).
		['name' => 'flowRunCancel#cancel', 'url' => '/api/flow-runs/{uuid}/cancel', 'verb' => 'POST', 'requirements' => ['uuid' => '[^/]+']],
			// Moving a run in flight onto another version of its flow
			// (migrate-run-between-versions). Never automatic: publishing a
			// version still moves nothing, and this needs a reason, a named
			// actor and a marking that fits the target. `dryRun: true` on the
			// same endpoint answers the verdict without writing, so a preview
			// and the write cannot disagree about what would happen.
		['name' => 'flowRunMigration#migrate', 'url' => '/api/flow-runs/{uuid}/migrate', 'verb' => 'POST', 'requirements' => ['uuid' => '[^/]+']],
			// The same act for every run pinned to one version, reporting per
			// run rather than as a count: the ones that could not move are
			// exactly the ones somebody has to go and look at.
		['name' => 'flowRunMigration#migrateRuns', 'url' => '/api/flows/{flow}/migrate-runs', 'verb' => 'POST', 'requirements' => ['flow' => '[^/]+']],
		// Correlation-addressed signal delivery (flow-approval-consolidation):
		// same authority as resume, addressed by business key instead of run
		// uuid, fail-closed on zero and on more than one match. Registered on
		// a literal segment so it can never shadow, or be shadowed by, the
		// uuid-addressed routes.
		['name' => 'flowRun#signalByKey', 'url' => '/api/flow-run-signals/{key}', 'verb' => 'POST', 'requirements' => ['key' => '[^/]+']],
		// Interactive test run (or-flow-partial-run): run synchronously with optional startAt + pins + seed.
		['name' => 'flowTestRun#test', 'url' => '/api/flow-runs/test', 'verb' => 'POST'],
		// Try a code step on sample items, outside any flow (flow-code-step-in-a-sidecar): needs flow.code.
		['name' => 'flowCodeTest#test', 'url' => '/api/flow-code/test', 'verb' => 'POST'],
		// The fleet-generic task (flow-task-entity): the inbox and the
		// lifecycle verbs. Named for the `flow-tasks` CAPABILITY, not for a
		// flow requirement — a standalone task with run_uuid null is served
		// here identically. `/api/tasks` itself belongs to the older CalDAV
		// VTODO leaf (tasks#allUserTasks above), which is a different thing.
		// Every verb's real authorization is TaskAuthorizationService inside
		// the service; the route attribute is never the whole check.
		// The one stable "open this task" address (flow-task-inbox-projections):
		// the VTODO URL, the notification buttons and the rule actions all
		// resolve here. It serves the SPA SHELL (history-mode router), and the
		// SPA's `flow-task-detail` route (src/main.js) renders the task; the bare
		// `/flow-tasks` inbox list needs no entry of its own because
		// `dashboard#catchAll` below already shells every non-api sub-path.
		['name' => 'task#open', 'url' => '/flow-tasks/{uuid}', 'verb' => 'GET', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'task#index', 'url' => '/api/flow-tasks', 'verb' => 'GET'],
		['name' => 'task#create', 'url' => '/api/flow-tasks', 'verb' => 'POST'],
		// Several inbox totals in one request (a quick-filter bar's tab counts).
		['name' => 'task#counts', 'url' => '/api/flow-tasks/counts', 'verb' => 'POST'],
		['name' => 'task#show', 'url' => '/api/flow-tasks/{uuid}', 'verb' => 'GET', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'task#edit', 'url' => '/api/flow-tasks/{uuid}', 'verb' => 'PATCH', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'task#audit', 'url' => '/api/flow-tasks/{uuid}/audit', 'verb' => 'GET', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'task#offer', 'url' => '/api/flow-tasks/{uuid}/offer', 'verb' => 'POST', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'task#claim', 'url' => '/api/flow-tasks/{uuid}/claim', 'verb' => 'POST', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'task#unclaim', 'url' => '/api/flow-tasks/{uuid}/unclaim', 'verb' => 'POST', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'task#assign', 'url' => '/api/flow-tasks/{uuid}/assign', 'verb' => 'POST', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'task#reassign', 'url' => '/api/flow-tasks/{uuid}/reassign', 'verb' => 'POST', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'task#delegate', 'url' => '/api/flow-tasks/{uuid}/delegate', 'verb' => 'POST', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'task#resolve', 'url' => '/api/flow-tasks/{uuid}/resolve', 'verb' => 'POST', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'task#complete', 'url' => '/api/flow-tasks/{uuid}/complete', 'verb' => 'POST', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'task#cancel', 'url' => '/api/flow-tasks/{uuid}/cancel', 'verb' => 'POST', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'task#checkItem', 'url' => '/api/flow-tasks/{uuid}/checklist/{itemId}', 'verb' => 'PATCH', 'requirements' => ['uuid' => '[^/]+', 'itemId' => '[^/]+']],
		// THERE IS NO `DELETE /api/flow-tasks/{uuid}`, AND THAT IS A DECISION,
		// not an omission. `cancel` is how a task stops: it writes the
		// terminal state, an outcome and a reason, and the audit entry that
		// records who ended it. A hard delete would remove the row that the
		// audit entries, the candidate index, the typed relations and the
		// calendar projection all hang off, and with it the only evidence
		// that the task ever existed. That evidence is most needed in exactly
		// the case that made us ask: a task somebody else put on your list.
		// The removal path is therefore cancel, by the requester or by an
		// administrator, which is stricter than create and leaves a record.
		// Notes and events DO carry a delete because they are leaves: a note
		// is somebody's own text, and removing one leaves the task and its
		// history standing.

		// The notes and calendar leaves, anchored on the TASK. Both leaves
		// were reachable only under /api/objects/{register}/{schema}/{id},
		// and a task is not an object: it has no register and no schema, so
		// a task page had nowhere to hang either one. The STORAGE never
		// needed them — NoteService and CalendarLinkService are both
		// addressed by a bare uuid — so these routes carry the same services
		// behind a different GUARD: the task's own visibility, answering 404
		// for the unreadable exactly as task#show above does, so the leaf
		// cannot become the existence oracle the task surface refused to be.
		// The calendar block mirrors calendarEvents#* verb for verb, `link`
		// and `unlink` included and with no `update`, because no event
		// update exists behind the object leaf either.
		['name' => 'taskNotes#index', 'url' => '/api/flow-tasks/{uuid}/notes', 'verb' => 'GET', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'taskNotes#create', 'url' => '/api/flow-tasks/{uuid}/notes', 'verb' => 'POST', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'taskNotes#update', 'url' => '/api/flow-tasks/{uuid}/notes/{noteId}', 'verb' => 'PUT', 'requirements' => ['uuid' => '[^/]+', 'noteId' => '[^/]+']],
		['name' => 'taskNotes#destroy', 'url' => '/api/flow-tasks/{uuid}/notes/{noteId}', 'verb' => 'DELETE', 'requirements' => ['uuid' => '[^/]+', 'noteId' => '[^/]+']],
		// `link` is registered before `{eventId}` so the literal segment wins.
		['name' => 'taskEvents#index', 'url' => '/api/flow-tasks/{uuid}/events', 'verb' => 'GET', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'taskEvents#create', 'url' => '/api/flow-tasks/{uuid}/events', 'verb' => 'POST', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'taskEvents#link', 'url' => '/api/flow-tasks/{uuid}/events/link', 'verb' => 'POST', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'taskEvents#unlink', 'url' => '/api/flow-tasks/{uuid}/events/{eventUid}/link', 'verb' => 'DELETE', 'requirements' => ['uuid' => '[^/]+', 'eventUid' => '[^/]+']],
		['name' => 'taskEvents#destroy', 'url' => '/api/flow-tasks/{uuid}/events/{eventId}', 'verb' => 'DELETE', 'requirements' => ['uuid' => '[^/]+', 'eventId' => '[^/]+']],

		// The portal seam (flow-portal-task): a party OUTSIDE the instance,
		// authenticated at portaliq's edge, acts here under a signed
		// X-Portal-Subject assertion, never a Nextcloud session. The subject
		// routes are PublicPage by design and authorized inside the service
		// against the task's STORED party reference. The delivery routes are
		// the operator's (administrator): portaliq settles what it sent.
		// `deliveries` is registered before `{uuid}` so the literal wins.
		['name' => 'portalTask#index', 'url' => '/api/portal-tasks', 'verb' => 'GET'],
		['name' => 'portalTask#deliveries', 'url' => '/api/portal-tasks/deliveries', 'verb' => 'GET'],
		['name' => 'portalTask#deliveryDelivered', 'url' => '/api/portal-tasks/deliveries/{uuid}/delivered', 'verb' => 'POST', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'portalTask#deliveryFailed', 'url' => '/api/portal-tasks/deliveries/{uuid}/failed', 'verb' => 'POST', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'portalTask#show', 'url' => '/api/portal-tasks/{uuid}', 'verb' => 'GET', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'portalTask#complete', 'url' => '/api/portal-tasks/{uuid}/complete', 'verb' => 'POST', 'requirements' => ['uuid' => '[^/]+']],

		// The case layer (flow-cmmn-case-semantics): a plan of stages, human
		// items and milestones anchored to an OpenRegister OBJECT. There is no
		// case id: every plan route is keyed by the anchoring object's uuid, and
		// the item verbs by the plan item's uuid. No CMMN XML route exists; the
		// zaaktype import takes a document that is already in a register.
		// Every verb's real authorization is CasePlanAuthorizationService
		// inside the service; the route attribute is never the whole check.
		// The two literal routes stay ABOVE `{objectUuid}` or they are swallowed.
		['name' => 'case#items', 'url' => '/api/cases/items', 'verb' => 'GET'],
		['name' => 'case#skeletonFromZaaktype', 'url' => '/api/cases/skeleton-from-zaaktype', 'verb' => 'POST'],
		['name' => 'case#transition', 'url' => '/api/cases/items/{uuid}/transition', 'verb' => 'POST', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'case#enable', 'url' => '/api/cases/items/{uuid}/enable', 'verb' => 'POST', 'requirements' => ['uuid' => '[^/]+']],
		// CMMN 1.1 export of a plan (decision-table-dmn-interchange REQ-DMNX-003): out only, never read back.
		['name' => 'caseCmmn#exportCmmn', 'url' => '/api/cases/{objectUuid}/cmmn', 'verb' => 'GET', 'requirements' => ['objectUuid' => '[^/]+']],
		['name' => 'case#show', 'url' => '/api/cases/{objectUuid}', 'verb' => 'GET', 'requirements' => ['objectUuid' => '[^/]+']],
		['name' => 'case#create', 'url' => '/api/cases/{objectUuid}', 'verb' => 'POST', 'requirements' => ['objectUuid' => '[^/]+']],
		['name' => 'case#destroy', 'url' => '/api/cases/{objectUuid}', 'verb' => 'DELETE', 'requirements' => ['objectUuid' => '[^/]+']],
		['name' => 'case#evaluate', 'url' => '/api/cases/{objectUuid}/evaluate', 'verb' => 'POST', 'requirements' => ['objectUuid' => '[^/]+']],
		['name' => 'case#enableable', 'url' => '/api/cases/{objectUuid}/enableable', 'verb' => 'GET', 'requirements' => ['objectUuid' => '[^/]+']],
		['name' => 'case#attach', 'url' => '/api/cases/{objectUuid}/items', 'verb' => 'POST', 'requirements' => ['objectUuid' => '[^/]+']],
		['name' => 'case#complete', 'url' => '/api/cases/{objectUuid}/complete', 'verb' => 'POST', 'requirements' => ['objectUuid' => '[^/]+']],
		// Delegation grants (or-delegation-grants): the consent surface. A grant
		// store with no way to answer is a store that only ever says no, so these
		// are what make every delegation refusal recoverable.
		//
		// `principal` is NEVER read from a body on any of these — it is the
		// session user. An endpoint that accepted it would let anyone raise a
		// request in somebody else's name, and the prompt a real person then saw
		// would read as that other party asking.
		['name' => 'delegation#index', 'url' => '/api/delegations', 'verb' => 'GET'],
		['name' => 'delegation#request', 'url' => '/api/delegations', 'verb' => 'POST'],
		['name' => 'delegation#answer', 'url' => '/api/delegations/{uuid}/answer', 'verb' => 'POST', 'requirements' => ['uuid' => '[^/]+']],
		['name' => 'delegation#revoke', 'url' => '/api/delegations/{uuid}/revoke', 'verb' => 'POST', 'requirements' => ['uuid' => '[^/]+']],
		// Federated configuration sharing (federated-config-sharing): declare types, bundle a selection, install/publish/discover a bundle.
		['name' => 'federatedConfig#types', 'url' => '/api/federated-config/types', 'verb' => 'GET'],
		['name' => 'federatedConfig#bundle', 'url' => '/api/federated-config/bundle', 'verb' => 'POST'],
		['name' => 'federatedConfig#install', 'url' => '/api/federated-config/install', 'verb' => 'POST'],
		['name' => 'federatedConfig#publish', 'url' => '/api/federated-config/publish', 'verb' => 'POST'],
		['name' => 'federatedConfig#discover', 'url' => '/api/federated-config/discover', 'verb' => 'GET'],
		['name' => 'federatedConfig#fetch', 'url' => '/api/federated-config/fetch', 'verb' => 'GET'],
		['name' => 'federatedConfig#publicKey', 'url' => '/api/federated-config/public-key', 'verb' => 'GET'],
		['name' => 'federatedConfig#trust', 'url' => '/api/federated-config/trust', 'verb' => 'GET'],
		['name' => 'federatedConfig#setTrust', 'url' => '/api/federated-config/trust', 'verb' => 'PUT'],

		// SPA catch-all — MUST stay last so every explicit route above keeps
		// priority over the /{path} fallback. Without it only `/` served the
		// shell, so any deep link (/registers, /schemas, a detail route) never
		// reached the SPA at all — the #133 regression that forced this app back
		// onto hash routing. Spelled inline rather than via
		// \OCA\OpenRegister\AppHost\Routes::standard() because this file also
		// declares a `resources` block the builder does not carry, and because
		// this IS openregister — guarding a call to its own class would be odd.
		// ⚠️ `(?!api/)` is load-bearing. Nextcloud's RouteParser processes the
		// `routes` array BEFORE the `resources` array
		// (RouteParser::parseDefaultRoutes), and Symfony matches in insertion
		// order — so even as the LAST entry here this route still registers
		// ahead of all nine `api/...` resource routes below. Without the
		// lookahead `.+` (which matches slashes) would swallow
		// GET /api/registers, /api/schemas and the rest, answering the SPA
		// shell instead of JSON. The SPA never needs an `api/` path.
		['name' => 'dashboard#catchAll', 'url' => '/{path}', 'verb' => 'GET',
			'requirements' => ['path' => '(?!api/).+'], 'defaults' => ['path' => '']],
    ],
]);
