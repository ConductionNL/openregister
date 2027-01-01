# graphql-explorer-upload-spec-sync

The graphql-api spec described a GraphiQL page loaded from unpkg.com, with an allow-list for that domain, inline scripts and eval, and an `UploadType` scalar for file fields. The code bundles the explorer with the app, answers it under Nextcloud's default policy plus `worker-src 'self'`, and has no `UploadType`: a file field is a `String`.

This change rewrites the "Access GraphQL IDE", "Content Security Policy for explorer" and file-field scenarios to the code as it is, names the test of each, and corrects the explorer's access rule (administrator) and the scalar directory.

Refs ConductionNL/openregister#20282
