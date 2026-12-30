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
