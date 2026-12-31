# Schema import fixtures

The upstream a test run fetches from instead of the network. Point the environment variable
`OPENREGISTER_SCHEMA_IMPORT_FIXTURES` at this directory and the schema import binds
`FixtureFetchTransport` in place of the HTTP transport. No socket is opened.

`manifest.json` has two maps:

- `responses`: an exact URL and the response it gets: `status` (default 200), `headers`, and
  either `file` (a path inside this directory) or `body`. A URL without an entry fails as a
  transport failure (`provider_unreachable`).
- `hosts`: a host name and the addresses its lookup answers. A host that is not listed does not
  resolve, so it is refused as `host_unresolved`.

Every URL, redirect targets included, still passes the real outbound guard (`SafeFetchUrl`), so a
listed private address is refused with `unsafe_url` exactly as on the network.

## What is here

- `cases/`: the guard and error cases (private host, redirect to a private host or the metadata
  address, a host with one private address, an unlisted host, 404, 304, a GitHub rate limit).
- `don/`: the DON schema register as the `don` preset reads it: the GitHub tree and commit of
  `developer-overheid-nl/don-static` and seven schemas under `static.developer.overheid.nl`.
  These are written for the tests in the shape DON publishes, not copied from it, so a test that
  depends on DON's exact wording belongs elsewhere.

Still to add: a GGM release subset, schema.org (Person, Thing, Organization and their
ancestors), an Objecttypen API, an OpenAPI document and a Turtle vocabulary with SHACL shapes.
